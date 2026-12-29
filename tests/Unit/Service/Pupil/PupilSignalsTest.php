<?php

/**
 * Unit tests for PupilSignals
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilList;
use OCA\Learniq\Service\Pupil\PupilSignals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The care and attendance signals of a pupil row: which state wins and what stays empty.
 */
#[CoversClass(PupilSignals::class)]
class PupilSignalsTest extends TestCase {

	/**
	 * Care cases: plans, requests and the care the row shows.
	 *
	 * @return array<string, array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: string}>
	 */
	public static function careCases(): array {
		return [
			'running plan wins over a request' => [[['lifecycle' => 'active']], [['lifecycle' => 'submitted']], PupilList::CARE_PLAN],
			'plan under evaluation counts as running' => [[['lifecycle' => 'under-evaluation']], [], PupilList::CARE_PLAN],
			'concluded plan does not count' => [[['lifecycle' => 'concluded']], [], ''],
			'submitted request lies with the coordinator' => [[], [['lifecycle' => 'routed-to-swv'], ['lifecycle' => 'submitted']], PupilList::CARE_WITH_COORDINATOR],
			'routed request is another open request' => [[], [['lifecycle' => 'routed-to-swv']], PupilList::CARE_SUPPORT_REQUEST],
			'request in deliberation is open' => [[], [['lifecycle' => 'in-deliberation']], PupilList::CARE_SUPPORT_REQUEST],
			'closed requests give no care' => [[], [['lifecycle' => 'granted'], ['lifecycle' => 'withdrawn'], []], ''],
			'nothing at all' => [[], [], ''],
		];
	}//end careCases()

	/**
	 * The care of a pupil follows the plan, then the coordinator, then another open request.
	 *
	 * @param list<array<string, mixed>> $plans    The plans.
	 * @param list<array<string, mixed>> $requests The requests.
	 * @param string                     $expected The care.
	 *
	 * @return void
	 */
	#[DataProvider('careCases')]
	public function testCare(array $plans, array $requests, string $expected): void {
		self::assertSame($expected, (new PupilSignals())->care(plans: $plans, requests: $requests));
	}//end testCare()

	/**
	 * Attendance cases: flags, summary and the signal the row shows.
	 *
	 * @return array<string, array{0: list<array<string, mixed>>, 1: array<string, mixed>|null, 2: string}>
	 */
	public static function attendanceCases(): array {
		return [
			'open flag wins over a nearing threshold' => [[['lifecycle' => 'open']], ['thresholdNearing' => true], PupilList::SIGNAL_ATTENDANCE_FLAG],
			'flag in handling is still open' => [[['lifecycle' => 'in-handling']], null, PupilList::SIGNAL_ATTENDANCE_FLAG],
			'resolved flag with nearing threshold' => [[['lifecycle' => 'resolved']], ['thresholdNearing' => true], PupilList::SIGNAL_NEARING_THRESHOLD],
			'threshold flag must be strictly true' => [[], ['thresholdNearing' => 'yes'], ''],
			'no flags and no summary' => [[], null, ''],
		];
	}//end attendanceCases()

	/**
	 * The attendance signal is an open flag, else a nearing threshold, else empty.
	 *
	 * @param list<array<string, mixed>> $flags    The flags.
	 * @param array<string, mixed>|null  $summary  The summary.
	 * @param string                     $expected The signal.
	 *
	 * @return void
	 */
	#[DataProvider('attendanceCases')]
	public function testAttendanceSignal(array $flags, ?array $summary, string $expected): void {
		self::assertSame($expected, (new PupilSignals())->attendanceSignal(flags: $flags, summary: $summary));
	}//end testAttendanceSignal()

	/**
	 * The grade signal fills in only when there is no attendance signal and enough insufficient grades.
	 *
	 * @return void
	 */
	public function testOrGradeSignal(): void {
		$signals = new PupilSignals();
		$count = PupilList::INSUFFICIENT_SIGNAL_COUNT;

		self::assertSame(PupilList::SIGNAL_INSUFFICIENT_GRADES, $signals->orGradeSignal(signal: '', insufficient: $count));
		self::assertSame('', $signals->orGradeSignal(signal: '', insufficient: ($count - 1)));
		self::assertSame(PupilList::SIGNAL_ATTENDANCE_FLAG, $signals->orGradeSignal(signal: PupilList::SIGNAL_ATTENDANCE_FLAG, insufficient: ($count + 5)));
	}//end testOrGradeSignal()
}//end class
