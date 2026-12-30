<?php
/**
 * Learniq RollCallDayLessons tests
 *
 * The window a day's lessons are read in, and one group's lessons of that day
 * out of the rows read.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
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
 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use DateTimeZone;
use OCA\Learniq\Service\Attendance\RollCallDayLessons;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the roll call's day lessons.
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
 */
class RollCallDayLessonsTest extends TestCase {

	/**
	 * The window runs from a day before to two days after the day, in the caller's zone.
	 *
	 * @return void
	 */
	public function testWindowRunsFromADayBeforeToTwoDaysAfter(): void {
		$window = (new RollCallDayLessons())->window(date: '2026-10-13', zone: new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('2026-10-12T00:00:00+02:00', $window['gte']);
		$this->assertSame('2026-10-15T00:00:00+02:00', $window['lte']);
	}//end testWindowRunsFromADayBeforeToTwoDaysAfter()

	/**
	 * Only the group's lessons that start on the day in the caller's zone are kept, in start order.
	 *
	 * @return void
	 */
	public function testOfGroupKeepsTheGroupsLessonsOfTheDayByStart(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$rows = [
			['id' => 'late', 'cohortId' => 'c1', 'startsAt' => '2026-10-13T13:00:00+02:00'],
			['id' => 'other-group', 'cohortId' => 'c2', 'startsAt' => '2026-10-13T09:00:00+02:00'],
			['id' => 'next-day', 'cohortId' => 'c1', 'startsAt' => '2026-10-14T09:00:00+02:00'],
			['id' => 'early', 'cohortId' => 'c1', 'startsAt' => '2026-10-13T09:00:00+02:00', 'cancelled' => true],
		];

		$lessons = (new RollCallDayLessons())->ofGroup(rows: $rows, cohortId: 'c1', date: '2026-10-13', zone: $zone);

		$this->assertSame(['early', 'late'], array_column($lessons, 'id'));
	}//end testOfGroupKeepsTheGroupsLessonsOfTheDayByStart()

	/**
	 * A lesson late in the evening UTC belongs to the next local day.
	 *
	 * @return void
	 */
	public function testOfGroupReadsTheDayInTheCallersZone(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$rows = [['id' => 'night', 'cohortId' => 'c1', 'startsAt' => '2026-10-13T23:30:00+00:00']];

		$service = new RollCallDayLessons();

		$this->assertSame([], $service->ofGroup(rows: $rows, cohortId: 'c1', date: '2026-10-13', zone: $zone));
		$this->assertSame(['night'], array_column($service->ofGroup(rows: $rows, cohortId: 'c1', date: '2026-10-14', zone: $zone), 'id'));
	}//end testOfGroupReadsTheDayInTheCallersZone()

	/**
	 * Rows without a readable start are left out.
	 *
	 * @return void
	 */
	public function testOfGroupLeavesOutRowsWithoutAReadableStart(): void {
		$rows = [
			['id' => 'none', 'cohortId' => 'c1'],
			['id' => 'text', 'cohortId' => 'c1', 'startsAt' => 'tomorrow'],
		];

		$lessons = (new RollCallDayLessons())->ofGroup(rows: $rows, cohortId: 'c1', date: '2026-10-13', zone: new DateTimeZone('UTC'));

		$this->assertSame([], $lessons);
	}//end testOfGroupLeavesOutRowsWithoutAReadableStart()
}//end class
