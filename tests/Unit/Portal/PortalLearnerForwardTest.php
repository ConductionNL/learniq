<?php

/**
 * Tests for PortalLearnerForward.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Learniq\Kernel\Contracts\PortalLearnerResolverInterface;
use OCA\Learniq\Portal\PortalAdmission;
use OCA\Learniq\Portal\PortalForwardFailure;
use OCA\Learniq\Portal\PortalForwardGate;
use OCA\Learniq\Portal\PortalLearnerForward;
use OCA\Learniq\Portal\PortalLearnerStep;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A portaliq forward for one pupil: the gate admits the student assertion and
 * its learnerRef, the pupil is resolved, the step runs, and its outcome is
 * relayed with the pupil's message. A failure past the gate is a bare 502.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-portal-test-requests-are-accepted-only-from-portaliqs-signed-forward
 */
#[CoversClass(PortalLearnerForward::class)]
#[UsesClass(PortalForwardGate::class)]
#[UsesClass(PortalForwardFailure::class)]
#[UsesClass(PortalLearnerStep::class)]
#[UsesClass(PortalAdmission::class)]
#[UsesClass(PortalLearner::class)]
#[UsesClass(PortalOutcome::class)]
class PortalLearnerForwardTest extends TestCase {

	/**
	 * The user the resolved pupil belongs to.
	 *
	 * @var IUser
	 */
	private IUser $user;

	/**
	 * Build the user double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->user = $this->createStub(type: IUser::class);
	}//end setUp()

	/**
	 * The forward over a verifier answer, a request parameter and a resolver answer.
	 *
	 * @param array<string, mixed>|null $claims  What the verifier answers for the header.
	 * @param mixed                     $param   The `learnerRef` request parameter.
	 * @param PortalLearner|null        $learner What the resolver answers; a Throwable is thrown instead.
	 * @param RuntimeException|null     $failure What the resolver throws, when set.
	 *
	 * @return PortalLearnerForward
	 */
	private function forward(?array $claims, mixed $param, ?PortalLearner $learner=null, ?RuntimeException $failure=null): PortalLearnerForward {
		$verifier = $this->createStub(type: PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn($claims);
		$request = $this->createStub(type: IRequest::class);
		$request->method('getHeader')->willReturn('jwt');
		$request->method('getParam')->willReturn($param);
		$learners = $this->createStub(type: PortalLearnerResolverInterface::class);
		if ($failure !== null) {
			$learners->method('resolve')->willThrowException($failure);
		} else {
			$learners->method('resolve')->willReturn($learner);
		}

		return new PortalLearnerForward(gate: new PortalForwardGate(verifier: $verifier, request: $request), learners: $learners);
	}//end forward()

	/**
	 * A resolved pupil.
	 *
	 * @return PortalLearner
	 */
	private function learner(): PortalLearner {
		return new PortalLearner(profileRef: 'p-1', ncUserId: 'u-1', tenantId: 't-1', user: $this->user);
	}//end learner()

	/**
	 * A step that records whether it ran and what it was asked to say.
	 *
	 * @param PortalOutcome        $outcome The outcome it answers.
	 * @param array<string, mixed> $log     Receives `ran` and the `asked` reason and user.
	 *
	 * @return PortalLearnerStep
	 */
	private function step(PortalOutcome $outcome, array &$log): PortalLearnerStep {
		$log = ['ran' => 0, 'asked' => []];

		return new PortalLearnerStep(
			run: static function (PortalLearner $learner) use (&$log, $outcome): PortalOutcome {
				$log['ran']++;
				return $outcome;
			},
			messages: static function (string $reason, ?IUser $user) use (&$log): string {
				$log['asked'][] = [$reason, $user];
				return 'text for ' . $reason;
			}
		);
	}//end step()

	/**
	 * A failure handler that logs to a stub.
	 *
	 * @return PortalForwardFailure
	 */
	private function failure(): PortalForwardFailure {
		return new PortalForwardFailure(logger: $this->createStub(type: LoggerInterface::class), message: 'forward failed');
	}//end failure()

	/**
	 * A forward without a valid assertion is a 401 and the step never runs.
	 *
	 * @return void
	 */
	public function testAnUnverifiedForwardIsRefusedAndTheStepDoesNotRun(): void {
		$log      = [];
		$response = $this->forward(claims: null, param: 'ref-1')
			->respond(step: $this->step(outcome: new PortalOutcome(status: 200, body: []), log: $log), failure: $this->failure());

		$this->assertSame(expected: 401, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'unauthorized'], actual: $response->getData());
		$this->assertSame(expected: 0, actual: $log['ran']);
	}//end testAnUnverifiedForwardIsRefusedAndTheStepDoesNotRun()

	/**
	 * An assertion for another audience, or without a learnerRef, is a 403 and the step never runs.
	 *
	 * @return void
	 */
	public function testAForwardForAnotherAudienceOrWithoutALearnerRefIsForbidden(): void {
		$log      = [];
		$step     = $this->step(outcome: new PortalOutcome(status: 200, body: []), log: $log);
		$employer = $this->forward(claims: ['audience' => 'employer'], param: 'ref-1')->respond(step: $step, failure: $this->failure());
		$blank    = $this->forward(claims: ['audience' => 'student'], param: '  ')->respond(step: $step, failure: $this->failure());
		$notText  = $this->forward(claims: ['audience' => 'student'], param: ['ref-1'])->respond(step: $step, failure: $this->failure());

		foreach ([$employer, $blank, $notText] as $response) {
			$this->assertSame(expected: 403, actual: $response->getStatus());
			$this->assertSame(expected: ['error' => 'forbidden'], actual: $response->getData());
		}

		$this->assertSame(expected: 0, actual: $log['ran']);
	}//end testAForwardForAnotherAudienceOrWithoutALearnerRefIsForbidden()

	/**
	 * A pupil without an account is not available, said in the step's own words, and the step never runs.
	 *
	 * @return void
	 */
	public function testAPupilWithoutAnAccountIsNotAvailable(): void {
		$log      = [];
		$response = $this->forward(claims: ['audience' => 'student'], param: 'ref-1', learner: null)
			->respond(step: $this->step(outcome: new PortalOutcome(status: 200, body: []), log: $log), failure: $this->failure());

		$this->assertSame(expected: 403, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_available', 'message' => 'text for no-account'], actual: $response->getData());
		$this->assertSame(expected: 0, actual: $log['ran']);
		$this->assertSame(expected: [['no-account', null]], actual: $log['asked']);
	}//end testAPupilWithoutAnAccountIsNotAvailable()

	/**
	 * An outcome without a reason is relayed as it is, with no message asked for.
	 *
	 * @return void
	 */
	public function testAnOutcomeWithoutAReasonIsRelayedAsItIs(): void {
		$log      = [];
		$outcome  = new PortalOutcome(status: 201, body: ['id' => 'x-1']);
		$response = $this->forward(claims: ['audience' => 'student'], param: ' ref-1 ', learner: $this->learner())
			->respond(step: $this->step(outcome: $outcome, log: $log), failure: $this->failure());

		$this->assertSame(expected: 201, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'x-1'], actual: $response->getData());
		$this->assertSame(expected: 1, actual: $log['ran']);
		$this->assertSame(expected: [], actual: $log['asked']);
	}//end testAnOutcomeWithoutAReasonIsRelayedAsItIs()

	/**
	 * An outcome with a reason gets the step's message for that reason and the pupil's user.
	 *
	 * @return void
	 */
	public function testAnOutcomeWithAReasonCarriesTheStepsMessage(): void {
		$log      = [];
		$outcome  = new PortalOutcome(status: 409, body: ['error' => 'closed'], reason: 'window-closed');
		$response = $this->forward(claims: ['audience' => 'student'], param: 'ref-1', learner: $this->learner())
			->respond(step: $this->step(outcome: $outcome, log: $log), failure: $this->failure());

		$this->assertSame(expected: 409, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'closed', 'message' => 'text for window-closed'], actual: $response->getData());
		$this->assertSame(expected: [['window-closed', $this->user]], actual: $log['asked']);
	}//end testAnOutcomeWithAReasonCarriesTheStepsMessage()

	/**
	 * A resolver or a step that throws gives a bare 502 and nothing of the exception leaks into the body.
	 *
	 * @return void
	 */
	public function testAFailurePastTheGateIsABare502(): void {
		$step    = new PortalLearnerStep(
			run: static function (PortalLearner $learner): PortalOutcome {
				throw new RuntimeException('step broke');
			},
			messages: static fn (string $reason, ?IUser $user): string => 'unused'
		);
		$stepped = $this->forward(claims: ['audience' => 'student'], param: 'ref-1', learner: $this->learner())
			->respond(step: $step, failure: $this->failure());
		$log      = [];
		$resolved = $this->forward(claims: ['audience' => 'student'], param: 'ref-1', failure: new RuntimeException('db down'))
			->respond(step: $this->step(outcome: new PortalOutcome(status: 200, body: []), log: $log), failure: $this->failure());

		foreach ([$stepped, $resolved] as $response) {
			$this->assertSame(expected: 502, actual: $response->getStatus());
			$this->assertSame(expected: ['error' => 'downstream_error'], actual: $response->getData());
		}

		$this->assertSame(expected: 0, actual: $log['ran']);
	}//end testAFailurePastTheGateIsABare502()
}//end class
