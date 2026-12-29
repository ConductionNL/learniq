<?php

/**
 * Tests for the ForwardsToPortalLearner receiver helper.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ForwardsToPortalLearner;
use OCA\Learniq\Portal\PortalAssertionVerifier;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Portal\PortalLearnerResolver;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The helper verifies the forward, resolves the pupil, runs the step for them and answers.
 */
class ForwardsToPortalLearnerTest extends TestCase {

	/**
	 * A receiver that uses the helper, with the five collaborators it expects.
	 *
	 * @param array|null           $claims      What the verifier returns for the forward.
	 * @param PortalLearner|null   $learner     The pupil the resolver finds.
	 * @param LoggerInterface|null $logger      The logger, or a mock that ignores everything.
	 *
	 * @return object The receiver, with a public `forward(callable, string)`.
	 */
	private function receiver(?array $claims, ?PortalLearner $learner, ?LoggerInterface $logger=null): object {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('token');
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($key === 'learnerRef' ? 'lp-1' : $default));

		$verifier = $this->createMock(PortalAssertionVerifier::class);
		$verifier->method('verify')->willReturn($claims);

		$learners = $this->createMock(PortalLearnerResolver::class);
		$learners->method('resolve')->willReturn($learner);

		$messages = new class {
			public function message(string $reason, ?IUser $user): string {
				return 'msg:' . $reason;
			}
		};

		return new class($request, $verifier, $learners, $messages, $logger ?? $this->createMock(LoggerInterface::class)) {
			use ForwardsToPortalLearner;

			public function __construct(
				private IRequest $request,
				private PortalAssertionVerifier $verifier,
				private PortalLearnerResolver $learners,
				private object $messages,
				private LoggerInterface $logger,
			) {
			}

			public function forward(callable $step, string $failureMessage): JSONResponse {
				return $this->forwardStep(step: $step, failureMessage: $failureMessage);
			}
		};
	}//end receiver()

	/**
	 * The pupil the forward names.
	 *
	 * @return PortalLearner The pupil.
	 */
	private function pupil(): PortalLearner {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pupil-1');
		return new PortalLearner(profileRef: 'lp-1', ncUserId: 'pupil-1', tenantId: '', user: $user);
	}//end pupil()

	/**
	 * A verified forward runs the step for the resolved pupil and answers with its outcome and message.
	 *
	 * @return void
	 */
	public function testAVerifiedForwardRunsTheStepForThePupil(): void {
		$seen = [];
		$response = $this->receiver(claims: ['audience' => 'student'], learner: $this->pupil())->forward(
			function (PortalLearner $learner) use (&$seen): PortalOutcome {
				$seen[] = $learner->ncUserId;
				return new PortalOutcome(status: 409, body: ['error' => 'already_recorded'], reason: 'already-recorded');
			},
			'step failed: {msg}'
		);

		self::assertSame(['pupil-1'], $seen);
		self::assertSame(409, $response->getStatus());
		self::assertSame('msg:already-recorded', $response->getData()['message']);
	}//end testAVerifiedForwardRunsTheStepForThePupil()

	/**
	 * An unverified forward, a non-pupil audience or an unknown pupil never reaches the step.
	 *
	 * @return void
	 */
	public function testARefusedForwardNeverRunsTheStep(): void {
		$step = function (): PortalOutcome {
			self::fail('the step must not run');
		};

		$unverified = $this->receiver(claims: null, learner: $this->pupil())->forward($step, 'x {msg}');
		self::assertSame(401, $unverified->getStatus());
		self::assertSame(403, $this->receiver(claims: ['audience' => 'parent'], learner: $this->pupil())->forward($step, 'x {msg}')->getStatus());
		self::assertSame(403, $this->receiver(claims: ['audience' => 'student'], learner: null)->forward($step, 'x {msg}')->getStatus());
	}//end testARefusedForwardNeverRunsTheStep()

	/**
	 * A failing step answers a generic downstream error and logs the given line, never the raw error to the caller.
	 *
	 * @return void
	 */
	public function testAFailingStepIsLoggedAndAnswersADownstreamError(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::atLeastOnce())->method(self::anything());

		$response = $this->receiver(claims: ['audience' => 'student'], learner: $this->pupil(), logger: $logger)->forward(
			static function (): PortalOutcome {
				throw new RuntimeException('SQLSTATE secret');
			},
			'step failed: {msg}'
		);

		self::assertSame(502, $response->getStatus());
		self::assertSame(['error' => 'downstream_error'], $response->getData());
	}//end testAFailingStepIsLoggedAndAnswersADownstreamError()
}//end class
