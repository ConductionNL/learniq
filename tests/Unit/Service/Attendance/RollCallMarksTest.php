<?php

/**
 * Tests for RollCallMarks: a mark's note and the minutes a mark attends.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\RollCallMarks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RollCallMarks.
 */
#[CoversClass(\OCA\Learniq\Service\Attendance\RollCallMarks::class)]
class RollCallMarksTest extends TestCase {

	/**
	 * A note that is not text, or longer than allowed, is refused; a short note is fine.
	 *
	 * @return void
	 */
	public function testANoteMustBeShortText(): void {
		$marks = new RollCallMarks();
		$mark  = ['learnerId' => 'p-1', 'status' => 'present'];

		self::assertSame('reason', $marks->problemWith($mark + ['reason' => 42], ['p-1']));
		self::assertSame('reason', $marks->problemWith($mark + ['reason' => str_repeat('a', RollCallMarks::MAX_REASON_LENGTH + 1)], ['p-1']));
		self::assertNull($marks->problemWith($mark + ['reason' => str_repeat('a', RollCallMarks::MAX_REASON_LENGTH)], ['p-1']));
	}//end testANoteMustBeShortText()

	/**
	 * Leaving early keeps the minutes saved on the record; an absence
	 * attends nothing; without a lesson length a present mark has no minutes;
	 * a late mark loses its late minutes, never below zero.
	 *
	 * @return void
	 */
	public function testMinutesAttendedPerMark(): void {
		$marks = new RollCallMarks();

		self::assertSame(25, $marks->minutesAttended(['status' => 'left-early', 'lateMinutes' => null], 50, ['minutesAttended' => 25]));
		self::assertNull($marks->minutesAttended(['status' => 'left-early', 'lateMinutes' => null], 50, null));
		self::assertNull($marks->minutesAttended(['status' => 'absent-excused', 'lateMinutes' => null], 50, null));
		self::assertNull($marks->minutesAttended(['status' => 'present', 'lateMinutes' => null], null, null));
		self::assertSame(40, $marks->minutesAttended(['status' => 'late', 'lateMinutes' => 10], 50, null));
		self::assertSame(0, $marks->minutesAttended(['status' => 'late', 'lateMinutes' => 90], 50, null));
	}//end testMinutesAttendedPerMark()

	/**
	 * An approved absence note makes the lesson read as an excused absence
	 * with the note's reason; a note still waiting for approval does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-an-excused-absence
	 * @spec openspec/specs/attendance/spec.md#scenario-a-parents-approved-sick-report-shows-up
	 */
	public function testAnApprovedNoteReadsAsAnExcusedAbsence(): void {
		$marks = new RollCallMarks();
		$pupil = ['learnerId' => 'learner-1', 'name' => 'Noor', 'profile' => ['id' => 'p-1']];
		$note  = ['id' => 'n-1', 'lifecycle' => 'approved', 'reasonKind' => 'illness', 'reason' => 'flu'];

		$row = $marks->pupilRow(pupil: $pupil, day: ['record' => null, 'report' => $note]);

		self::assertSame('absent-excused', $row['status']);
		self::assertSame('illness', $row['absenceReasonKind']);
		self::assertSame('flu', $row['reason']);

		$pending = $marks->pupilRow(pupil: $pupil, day: ['record' => null, 'report' => ['lifecycle' => 'submitted'] + $note]);
		self::assertSame('present', $pending['status']);
	}//end testAnApprovedNoteReadsAsAnExcusedAbsence()
}//end class
