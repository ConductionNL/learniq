<?php

/**
 * Tests for the portal learner forward every portal controller shares.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude shared receiver helper: it carries the portal flow of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Learniq\Kernel\Contracts\PortalLearnerResolverInterface;
use OCA\Learniq\Portal\ForwardsToPortalLearner;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A controller-shaped host for the trait, with the five properties it reads.
 */
final class ForwardsToPortalLearnerHost {
	use ForwardsToPortalLearner;

	/**
	 * Build the host.
	 *
	 * @param PortalAssertionVerifierInterface $verifier The assertion verifier.
	 * @param IRequest $request The request.
	 * @param PortalLearnerResolverInterface $learners The learner resolver.
	 * @param object $messages The refusal messages, with message(reason, user).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly IRequest $request,
		private readonly PortalLearnerResolverInterface $learners,
		private readonly object $messages,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * Run the trait's forward.
	 *
	 * @param callable $step The step.
	 * @param string $failureMessage The log line for a failed step.
	 *
	 * @return JSONResponse
	 */
	public function forward(callable $step, string $failureMessage): JSONResponse {
		return $this->forwardStep(step: $step, failureMessage: $failureMessage);
	}
}

/**
 * The trait admits the forward, resolves the pupil, runs the step and relays the outcome.
 */
final class ForwardsToPortalLearnerTest extends TestCase {

	/**
	 * Build a host whose assertion carries the given claims and learnerRef.
	 *
	 * @param array<string, mixed>|null $claims The verified claims, or null for a refused assertion.
	 * @param mixed $ref The learnerRef parameter.
	 * @param PortalLearner|null $learner The pupil the reference resolves to.
	 * @param LoggerInterface|null $logger The logger, or a silent one.
	 *
	 * @return ForwardsToPortalLearnerHost
	 */
	private function host(?array $claims, mixed $ref, ?PortalLearner $learner, ?LoggerInterface $logger = null): ForwardsToPortalLearnerHost {
		$verifier = $this->createMock(PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn($claims);
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('jwt');
		$request->method('getParam')->with('learnerRef')->willReturn($ref);
		$learners = $this->createMock(PortalLearnerResolverInterface::class);
		$learners->method('resolve')->willReturnCallback(
			static fn (string $learnerRef): ?PortalLearner => $learnerRef === 'pupil-1' ? $learner : null
		);
		$messages = new class {
			/**
			 * The refusal text for a reason.
			 *
			 * @param string $reason The reason.
			 * @param IUser|null $user The pupil's account.
			 *
			 * @return string
			 */
			public function message(string $reason, ?IUser $user): string {
				return 'msg:' . $reason . ':' . ($user === null ? 'none' : $user->getUID());
			}
		};

		return new ForwardsToPortalLearnerHost(
			verifier: $verifier,
			request: $request,
			learners: $learners,
			messages: $messages,
			logger: $logger ?? $this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * A pupil with account uid u1.
	 *
	 * @return PortalLearner
	 */
	private function learner(): PortalLearner {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('u1');

		return new PortalLearner(profileRef: 'profile-1', ncUserId: 'u1', tenantId: 't1', user: $user);
	}

	/**
	 * The step's outcome is relayed with its status, and a reason becomes the message for the pupil.
	 *
	 * @return void
	 */
	public function testRelaysTheStepOutcomeForTheResolvedPupil(): void {
		$learner = $this->learner();
		$seen = null;
		$host = $this->host(claims: ['audience' => 'student'], ref: ' pupil-1 ', learner: $learner);

		$response = $host->forward(
			step: static function (PortalLearner $pupil) use (&$seen): PortalOutcome {
				$seen = $pupil;
				return new PortalOutcome(status: 409, body: ['error' => 'closed'], reason: 'window-closed');
			},
			failureMessage: 'failed: {msg}'
		);

		$this->assertSame(expected: $learner, actual: $seen);
		$this->assertSame(expected: 409, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'closed', 'message' => 'msg:window-closed:u1'], actual: $response->getData());
	}

	/**
	 * An outcome without a reason keeps its body as it is.
	 *
	 * @return void
	 */
	public function testAnOutcomeWithoutAReasonGetsNoMessage(): void {
		$host = $this->host(claims: ['audience' => 'student'], ref: 'pupil-1', learner: $this->learner());

		$response = $host->forward(
			step: static fn (PortalLearner $pupil): PortalOutcome => new PortalOutcome(status: 200, body: ['items' => [1, 2]]),
			failureMessage: 'failed: {msg}'
		);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['items' => [1, 2]], actual: $response->getData());
	}

	/**
	 * A refused assertion is a 401 and the step never runs.
	 *
	 * @return void
	 */
	public function testARefusedAssertionIsUnauthorisedAndRunsNoStep(): void {
		$ran = false;
		$host = $this->host(claims: null, ref: 'pupil-1', learner: $this->learner());

		$response = $host->forward(
			step: static function () use (&$ran): PortalOutcome {
				$ran = true;
				return new PortalOutcome(status: 200, body: []);
			},
			failureMessage: 'failed: {msg}'
		);

		$this->assertFalse($ran);
		$this->assertSame(expected: 401, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'unauthorized'], actual: $response->getData());
	}

	/**
	 * Another audience or an empty learnerRef is a 403.
	 *
	 * @return void
	 */
	public function testAnotherAudienceOrNoLearnerRefIsForbidden(): void {
		$step = static fn (): PortalOutcome => new PortalOutcome(status: 200, body: []);

		$employer = $this->host(claims: ['audience' => 'employer'], ref: 'pupil-1', learner: $this->learner())->forward(step: $step, failureMessage: 'x');
		$noRef = $this->host(claims: ['audience' => 'student'], ref: '  ', learner: $this->learner())->forward(step: $step, failureMessage: 'x');
		$notString = $this->host(claims: ['audience' => 'student'], ref: ['pupil-1'], learner: $this->learner())->forward(step: $step, failureMessage: 'x');

		foreach ([$employer, $noRef, $notString] as $response) {
			$this->assertSame(expected: 403, actual: $response->getStatus());
			$this->assertSame(expected: ['error' => 'forbidden'], actual: $response->getData());
		}
	}

	/**
	 * A reference without an account is a 403 with the no-account message.
	 *
	 * @return void
	 */
	public function testAPupilWithoutAnAccountIsNotAvailable(): void {
		$host = $this->host(claims: ['audience' => 'student'], ref: 'pupil-2', learner: $this->learner());

		$response = $host->forward(step: static fn (): PortalOutcome => new PortalOutcome(status: 200, body: []), failureMessage: 'x');

		$this->assertSame(expected: 403, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_available', 'message' => 'msg:no-account:none'], actual: $response->getData());
	}

	/**
	 * A step that throws is logged with the caller's message and answered with a 502.
	 *
	 * @return void
	 */
	public function testAFailingStepIsLoggedAndAnsweredWithBadGateway(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'check-in failed: {msg}',
			$this->callback(static fn (array $context): bool => $context['msg'] === 'register down' && $context['exception'] instanceof RuntimeException)
		);
		$host = $this->host(claims: ['audience' => 'student'], ref: 'pupil-1', learner: $this->learner(), logger: $logger);

		$response = $host->forward(
			step: static fn (): PortalOutcome => throw new RuntimeException('register down'),
			failureMessage: 'check-in failed: {msg}'
		);

		$this->assertSame(expected: 502, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'downstream_error'], actual: $response->getData());
	}
}
