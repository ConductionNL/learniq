<?php

/**
 * Learniq PortalTrainerReceiver unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bpv/spec.md#requirement-an-invited-trainer-may-sign-a-praktijkovereenkomst
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\PortalTrainerReceiver;
use OCA\Learniq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A trainer request passes the gate, carries only the posted fields, and
 * never leaks a downstream failure.
 */
class PortalTrainerReceiverTest extends TestCase {

	/**
	 * A receiver over a request with the given params and verifier answer.
	 *
	 * @param array|null      $claims The verifier's answer.
	 * @param array           $params The request params.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return object
	 */
	private function receiver(?array $claims, array $params, LoggerInterface $logger): object {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('signed.jwt');
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$verifier = $this->createMock(PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn($claims);

		return new class($request, $verifier, $logger) {
			use PortalTrainerReceiver;

			private const AUDIENCE = 'praktijkopleider';

			/**
			 * @param IRequest                         $request  The request.
			 * @param PortalAssertionVerifierInterface $verifier The forward verifier.
			 * @param LoggerInterface                  $logger   The logger.
			 */
			public function __construct(
				private IRequest $request,
				private PortalAssertionVerifierInterface $verifier,
				private LoggerInterface $logger,
			) {
			}

			/**
			 * @param array    $fields The form fields.
			 * @param callable $step   The step.
			 *
			 * @return JSONResponse
			 */
			public function receive(array $fields, callable $step): JSONResponse {
				return $this->receiveFromTrainer(fields: $fields, step: $step);
			}
		};
	}//end receiver()

	/**
	 * A refused forward answers the gate's refusal and never runs the step.
	 *
	 * @return void
	 */
	public function testARefusedForwardNeverRunsTheStep(): void {
		$ran = false;
		$step = function () use (&$ran): PortalOutcome {
			$ran = true;
			return new PortalOutcome(status: 200, body: []);
		};

		$logger = $this->createMock(LoggerInterface::class);
		$this->assertSame(expected: 401, actual: $this->receiver(null, ['practicalTrainerId' => 't1'], $logger)->receive(['x'], $step)->getStatus());
		$this->assertSame(expected: 403, actual: $this->receiver(['audience' => 'learner'], ['practicalTrainerId' => 't1'], $logger)->receive(['x'], $step)->getStatus());
		$this->assertFalse(condition: $ran);
	}//end testARefusedForwardNeverRunsTheStep()

	/**
	 * The step gets the gate's subject, the trust claim and only the posted fields; its outcome is the answer.
	 *
	 * @return void
	 */
	public function testTheStepGetsTheSubjectTrustAndPostedFields(): void {
		$seen = [];
		$step = function (string $subject, string $trust, array $form) use (&$seen): PortalOutcome {
			$seen = [$subject, $trust, $form];
			return new PortalOutcome(status: 201, body: ['signed' => true]);
		};
		$params = ['practicalTrainerId' => ' t1 ', 'agreementId' => 'a1', 'note' => 'ok', 'extra' => 'ignored'];

		$answer = $this->receiver(['audience' => 'praktijkopleider', 'trust' => 'substantial'], $params, $this->createMock(LoggerInterface::class))
			->receive(['agreementId', 'note', 'missing'], $step);

		$this->assertSame(expected: ['t1', 'substantial', ['agreementId' => 'a1', 'note' => 'ok']], actual: $seen);
		$this->assertSame(expected: 201, actual: $answer->getStatus());
		$this->assertSame(expected: ['signed' => true], actual: $answer->getData());

		$this->receiver(['audience' => 'praktijkopleider'], $params, $this->createMock(LoggerInterface::class))->receive([], $step);
		$this->assertSame(expected: ['t1', '', []], actual: $seen);
	}//end testTheStepGetsTheSubjectTrustAndPostedFields()

	/**
	 * A failing step is logged and answered as a bare 502, without its message.
	 *
	 * @return void
	 */
	public function testAFailingStepIsLoggedAndHidden(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('A portal trainer request failed'),
			$this->callback(static fn (array $context): bool => $context['msg'] === 'db down' && $context['exception'] instanceof RuntimeException)
		);

		$answer = $this->receiver(['audience' => 'praktijkopleider'], ['practicalTrainerId' => 't1'], $logger)->receive(
			[],
			static function (): PortalOutcome {
				throw new RuntimeException('db down');
			}
		);

		$this->assertSame(expected: 502, actual: $answer->getStatus());
		$this->assertSame(expected: ['error' => 'downstream_error'], actual: $answer->getData());
	}//end testAFailingStepIsLoggedAndHidden()
}//end class
