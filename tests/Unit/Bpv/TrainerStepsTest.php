<?php

/**
 * The steps a workplace trainer has on one placement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Bpv;

use OCA\Learniq\Bpv\TrainerStep;
use OCA\Learniq\Bpv\TrainerSteps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrainerSteps::class)]
#[UsesClass(TrainerStep::class)]
class TrainerStepsTest extends TestCase {

	/**
	 * The states of the steps, in order.
	 *
	 * @param array<int, TrainerStep> $steps The steps.
	 *
	 * @return array<int, string>
	 */
	private static function states(array $steps): array {
		return array_map(static fn (TrainerStep $step): string => $step->state, $steps);
	}//end states()

	/**
	 * An active placement without a written assessment waits for her.
	 *
	 * @return void
	 */
	public function testAnActivePlacementWithoutAnAssessmentIsOpen(): void {
		$steps = (new TrainerSteps(trainerId: 't1'))->forPlacement(placement: ['id' => 'p1', 'lifecycle' => 'active'], written: []);

		$this->assertCount(expectedCount: 1, haystack: $steps);
		$this->assertSame(expected: TrainerStep::ASSESSMENT, actual: $steps[0]->kind);
		$this->assertSame(expected: TrainerStep::OPEN, actual: $steps[0]->state);
		$this->assertSame(expected: 'p1', actual: $steps[0]->subject);
		$this->assertSame(expected: 'learniq:trainer-step:assessment:p1:t1', actual: $steps[0]->key);
	}//end testAnActivePlacementWithoutAnAssessmentIsOpen()

	/**
	 * A placement that is not active has a moot assessment step.
	 *
	 * @return void
	 */
	public function testAPlacementThatIsNotActiveIsMoot(): void {
		$steps = (new TrainerSteps(trainerId: 't1'))->forPlacement(placement: ['id' => 'p1', 'lifecycle' => 'completed'], written: []);

		$this->assertSame(expected: [TrainerStep::MOOT], actual: self::states(steps: $steps));
	}//end testAPlacementThatIsNotActiveIsMoot()

	/**
	 * Her own submitted or confirmed assessment makes the step done, also on a finished placement.
	 *
	 * @return void
	 */
	public function testHerWrittenAssessmentIsDone(): void {
		$trainer = new TrainerSteps(trainerId: 't1');

		foreach (['submitted', 'confirmed'] as $lifecycle) {
			$written = ['assessments' => [['assessorId' => 't1', 'lifecycle' => $lifecycle]]];
			$active  = $trainer->forPlacement(placement: ['id' => 'p1', 'lifecycle' => 'active'], written: $written);
			$ended   = $trainer->forPlacement(placement: ['id' => 'p1', 'lifecycle' => 'completed'], written: $written);

			$this->assertSame(expected: [TrainerStep::DONE], actual: self::states(steps: $active));
			$this->assertSame(expected: [TrainerStep::DONE], actual: self::states(steps: $ended));
		}
	}//end testHerWrittenAssessmentIsDone()

	/**
	 * A draft of hers, or an assessment by someone else, leaves the step open.
	 *
	 * @return void
	 */
	public function testADraftOrSomeoneElsesAssessmentLeavesItOpen(): void {
		$written = ['assessments' => [['assessorId' => 't1', 'lifecycle' => 'draft'], ['assessorId' => 't2', 'lifecycle' => 'submitted']]];
		$steps   = (new TrainerSteps(trainerId: 't1'))->forPlacement(placement: ['id' => 'p1', 'lifecycle' => 'active'], written: $written);

		$this->assertSame(expected: [TrainerStep::OPEN], actual: self::states(steps: $steps));
	}//end testADraftOrSomeoneElsesAssessmentLeavesItOpen()

	/**
	 * Each agreement adds a signing step: open while it waits for signatures, moot otherwise.
	 *
	 * @return void
	 */
	public function testEachAgreementAddsASigningStep(): void {
		$written = ['agreements' => [
			['id' => 'a1', 'version' => 2, 'lifecycle' => 'pending-signatures'],
			['id' => 'a2', 'version' => 1, 'lifecycle' => 'signed'],
		]];
		$steps   = (new TrainerSteps(trainerId: 't1'))->forPlacement(placement: ['id' => 'p1', 'lifecycle' => 'active'], written: $written);

		$this->assertSame(expected: [TrainerStep::OPEN, TrainerStep::OPEN, TrainerStep::MOOT], actual: self::states(steps: $steps));
		$this->assertSame(expected: TrainerStep::AGREEMENT, actual: $steps[1]->kind);
		$this->assertSame(expected: 'a1', actual: $steps[1]->subject);
		$this->assertSame(expected: 'learniq:trainer-step:agreement:a1:v2:t1', actual: $steps[1]->key);
	}//end testEachAgreementAddsASigningStep()

	/**
	 * Only her signature, as trainer, on this agreement version makes it done.
	 *
	 * @return void
	 */
	public function testOnlyHerSignatureOnThisVersionMakesItDone(): void {
		$agreement = ['id' => 'a1', 'version' => 2, 'lifecycle' => 'pending-signatures'];
		$trainer   = new TrainerSteps(trainerId: 't1');
		$placement = ['id' => 'p1', 'lifecycle' => 'active'];
		$sign      = static fn (string $subject, int $version, string $role): array => ['subjectId' => $subject, 'subjectVersion' => $version, 'signerRole' => $role];

		$done = $trainer->forPlacement(placement: $placement, written: ['agreements' => [$agreement], 'signatures' => [$sign('a1', 2, 'praktijkopleider')]]);
		$this->assertSame(expected: TrainerStep::DONE, actual: $done[1]->state);

		foreach ([$sign('a1', 1, 'praktijkopleider'), $sign('a9', 2, 'praktijkopleider'), $sign('a1', 2, 'student')] as $other) {
			$open = $trainer->forPlacement(placement: $placement, written: ['agreements' => [$agreement], 'signatures' => [$other]]);
			$this->assertSame(expected: TrainerStep::OPEN, actual: $open[1]->state);
		}
	}//end testOnlyHerSignatureOnThisVersionMakesItDone()

	/**
	 * A trainer who left the placement leaves every step moot, with the same keys.
	 *
	 * @return void
	 */
	public function testALeavingTrainerLeavesEveryStepMoot(): void {
		$trainer = new TrainerSteps(trainerId: 't1');
		$steps   = $trainer->mootFor(placement: ['id' => 'p1'], agreements: [['id' => 'a1', 'version' => 3], ['id' => 'a2']]);

		$this->assertSame(expected: [TrainerStep::MOOT, TrainerStep::MOOT, TrainerStep::MOOT], actual: self::states(steps: $steps));
		$this->assertSame(
			expected: ['learniq:trainer-step:assessment:p1:t1', 'learniq:trainer-step:agreement:a1:v3:t1', 'learniq:trainer-step:agreement:a2:v0:t1'],
			actual: array_map(static fn (TrainerStep $step): string => $step->key, $steps)
		);
		$this->assertSame(expected: ['p1', 'a1', 'a2'], actual: array_map(static fn (TrainerStep $step): string => $step->subject, $steps));
	}//end testALeavingTrainerLeavesEveryStepMoot()
}//end class
