<?php

/**
 * The care and attendance signals on a pupil's list row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilList;
use OCA\Learniq\Service\Pupil\PupilSignals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Pupil\PupilSignals::class)]
#[UsesClass(\OCA\Learniq\Service\Pupil\PupilList::class)]
class PupilSignalsTest extends TestCase {

	/**
	 * A running plan outranks any support request.
	 *
	 * @return void
	 */
	public function testARunningPlanIsTheCare(): void {
		$signals = new PupilSignals();

		$this->assertSame(PupilList::CARE_PLAN, $signals->care([['lifecycle' => 'active']], [['lifecycle' => 'submitted']]));
		$this->assertSame(PupilList::CARE_PLAN, $signals->care([['lifecycle' => 'closed'], ['lifecycle' => 'under-evaluation']], []));
	}//end testARunningPlanIsTheCare()

	/**
	 * Without a running plan, a submitted request is with the coordinator and other open ones are support requests.
	 *
	 * @return void
	 */
	public function testAnOpenRequestIsTheCareWhenThereIsNoPlan(): void {
		$signals = new PupilSignals();
		$closedPlan = [['lifecycle' => 'closed']];

		$this->assertSame(
			PupilList::CARE_WITH_COORDINATOR,
			$signals->care($closedPlan, [['lifecycle' => 'in-deliberation'], ['lifecycle' => 'submitted']])
		);
		$this->assertSame(PupilList::CARE_SUPPORT_REQUEST, $signals->care([], [['lifecycle' => 'routed-to-swv']]));
		$this->assertSame('', $signals->care([], [['lifecycle' => 'granted'], ['lifecycle' => 'withdrawn']]));
		$this->assertSame('', $signals->care([], []));
	}//end testAnOpenRequestIsTheCareWhenThereIsNoPlan()

	/**
	 * An open flag outranks a summary near the limit; neither gives no signal.
	 *
	 * @return void
	 */
	public function testAnOpenFlagOutranksNearingTheLimit(): void {
		$signals = new PupilSignals();
		$nearing = ['thresholdNearing' => true];

		$this->assertSame(PupilList::SIGNAL_ATTENDANCE_FLAG, $signals->attendanceSignal([['lifecycle' => 'in-handling']], $nearing));
		$this->assertSame(PupilList::SIGNAL_NEARING_THRESHOLD, $signals->attendanceSignal([['lifecycle' => 'reported']], $nearing));
		$this->assertSame('', $signals->attendanceSignal([['lifecycle' => 'reported']], ['thresholdNearing' => false]));
		$this->assertSame('', $signals->attendanceSignal([], null));
	}//end testAnOpenFlagOutranksNearingTheLimit()

	/**
	 * Insufficient grades only signal when no stronger signal exists and enough of them are insufficient.
	 *
	 * @return void
	 */
	public function testInsufficientGradesOnlyFillAnEmptySignal(): void {
		$signals = new PupilSignals();
		$enough = PupilList::INSUFFICIENT_SIGNAL_COUNT;

		$this->assertSame(PupilList::SIGNAL_INSUFFICIENT_GRADES, $signals->orGradeSignal('', $enough));
		$this->assertSame('', $signals->orGradeSignal('', ($enough - 1)));
		$this->assertSame(PupilList::SIGNAL_ATTENDANCE_FLAG, $signals->orGradeSignal(PupilList::SIGNAL_ATTENDANCE_FLAG, ($enough + 3)));
	}//end testInsufficientGradesOnlyFillAnEmptySignal()
}//end class
