<?php

/**
 * AbsenceReportsOnDay unit tests: allowed leave added to a day's absence reports.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\AbsenceReportsOnDay;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Leave fills in for a pupil unless an approved report is already there.
 *
 * @spec openspec/changes/archive/2026-11-24-leave-requests-decided-by-the-school/tasks.md
 */
#[CoversClass(AbsenceReportsOnDay::class)]
class AbsenceReportsOnDayTest extends TestCase {

	/**
	 * An approved report stays; a pending report or no report is replaced by the leave.
	 *
	 * @return void
	 */
	public function testWithLeaveKeepsAnApprovedReport(): void {
		$reports = [
			'anna' => ['id' => 'r1', 'lifecycle' => 'approved'],
			'bram' => ['id' => 'r2', 'lifecycle' => 'reported'],
		];
		$leave   = [
			'anna' => ['id' => 'l1', 'lifecycle' => 'approved'],
			'bram' => ['id' => 'l2', 'lifecycle' => 'approved'],
			'cas'  => ['id' => 'l3', 'lifecycle' => 'approved'],
		];

		$result = (new AbsenceReportsOnDay())->withLeave(reports: $reports, leave: $leave);

		self::assertSame('r1', $result['anna']['id']);
		self::assertSame('l2', $result['bram']['id']);
		self::assertSame('l3', $result['cas']['id']);
		self::assertCount(3, $result);
	}//end testWithLeaveKeepsAnApprovedReport()

	/**
	 * Without leave the reports come back unchanged.
	 *
	 * @return void
	 */
	public function testWithoutLeaveNothingChanges(): void {
		$reports = ['anna' => ['id' => 'r1', 'lifecycle' => 'reported']];

		self::assertSame($reports, (new AbsenceReportsOnDay())->withLeave(reports: $reports, leave: []));
	}//end testWithoutLeaveNothingChanges()

	/**
	 * A leave request becomes an approved report, its kind mapped to a reason kind.
	 *
	 * @return void
	 */
	public function testLeaveAsReportMapsTheKind(): void {
		$days = new AbsenceReportsOnDay();
		$row  = ['id' => 'l1', 'reason' => 'Bruiloft zus', 'dateFrom' => '2026-03-02T00:00:00Z', 'dateTo' => '2026-03-03T00:00:00Z'];

		self::assertSame(
			[
				'id' => 'l1',
				'learnerId' => 'anna',
				'lifecycle' => 'approved',
				'reasonKind' => 'family-circumstance',
				'reason' => 'Bruiloft zus',
				'dateFrom' => '2026-03-02',
				'dateTo' => '2026-03-03',
				'leaveRequestId' => 'l1',
			],
			$days->leaveAsReport(row: $row + ['kind' => 'wedding'], learnerId: 'anna')
		);
		self::assertSame('family-circumstance', $days->leaveAsReport(row: ['kind' => 'family-circumstance'], learnerId: 'a')['reasonKind']);
		self::assertSame('bereavement', $days->leaveAsReport(row: ['kind' => 'funeral'], learnerId: 'a')['reasonKind']);
		self::assertSame('religious-observance', $days->leaveAsReport(row: ['kind' => 'religious-observance'], learnerId: 'a')['reasonKind']);
		self::assertSame('other', $days->leaveAsReport(row: [], learnerId: 'a')['reasonKind']);
		self::assertSame('', $days->leaveAsReport(row: [], learnerId: 'a')['id']);
	}//end testLeaveAsReportMapsTheKind()
}//end class
