<?php

/**
 * Which lesson hour a session is, and whether an absence report's hours cover it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-absence-reports-seen-and-ended/tasks.md#T3
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\LessonHours;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Attendance\LessonHours::class)]
class LessonHoursTest extends TestCase {

	/**
	 * A group's sessions: two on 1 December (listed out of order) and one on 2 December.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function sessions(): array {
		return [
			['id' => 'late', 'startsAt' => '2026-12-01T10:00:00+01:00'],
			['id' => 'early', 'startsAt' => '2026-12-01T08:30:00+01:00'],
			['id' => 'next-day', 'startsAt' => '2026-12-02T08:30:00+01:00'],
		];
	}//end sessions()

	/**
	 * A report with neither hour names the whole day.
	 *
	 * @return void
	 */
	public function testAReportWithoutHoursHasNoRange(): void {
		$hours = new LessonHours();

		$this->assertNull($hours->rangeOf([]));
		$this->assertNull($hours->rangeOf(['fromLessonHour' => 0, 'toLessonHour' => 13]));
		$this->assertNull($hours->rangeOf(['fromLessonHour' => 'x', 'toLessonHour' => null]));
	}//end testAReportWithoutHoursHasNoRange()

	/**
	 * Only `from` runs to the end of the day, only `to` starts at the first hour.
	 *
	 * @return void
	 */
	public function testAnOpenEndedReportRunsToTheEdgeOfTheDay(): void {
		$hours = new LessonHours();

		$this->assertSame([3, LessonHours::LAST_HOUR], $hours->rangeOf(['fromLessonHour' => 3]));
		$this->assertSame([1, 4], $hours->rangeOf(['toLessonHour' => '4']));
		$this->assertSame([2, 5], $hours->rangeOf(['fromLessonHour' => '2', 'toLessonHour' => 5]));
	}//end testAnOpenEndedReportRunsToTheEdgeOfTheDay()

	/**
	 * A session's hour is its place among the group's sessions of that day, by start time.
	 *
	 * @return void
	 */
	public function testTheHourIsThePlaceInTheDay(): void {
		$hours = new LessonHours();

		$this->assertSame(1, $hours->hourOf('early', $this->sessions()));
		$this->assertSame(2, $hours->hourOf('late', $this->sessions()));
		$this->assertSame(1, $hours->hourOf('next-day', $this->sessions()));
	}//end testTheHourIsThePlaceInTheDay()

	/**
	 * A session that is unknown, has no usable start, or is not an array is in no hour.
	 *
	 * @return void
	 */
	public function testASessionThatCannotBePlacedIsInNoHour(): void {
		$hours = new LessonHours();
		$sessions = array_merge($this->sessions(), ['skipped', ['id' => 'no-start'], ['id' => 'bad-start', 'startsAt' => 'tomorrow']]);

		$this->assertNull($hours->hourOf('unknown', $sessions));
		$this->assertNull($hours->hourOf('no-start', $sessions));
		$this->assertNull($hours->hourOf('bad-start', $sessions));
		$this->assertSame(2, $hours->hourOf('late', $sessions), 'Sessions that are not arrays are skipped.');
	}//end testASessionThatCannotBePlacedIsInNoHour()

	/**
	 * A session is found by `uuid` or by `@self.id` when it has no `id`.
	 *
	 * @return void
	 */
	public function testASessionIsFoundByUuidOrSelfId(): void {
		$sessions = [
			['uuid' => 'by-uuid', 'startsAt' => '2026-12-01T09:00:00+01:00'],
			['@self' => ['id' => 'by-self'], 'startsAt' => '2026-12-01T10:00:00+01:00'],
		];
		$hours = new LessonHours();

		$this->assertSame(1, $hours->hourOf('by-uuid', $sessions));
		$this->assertSame(2, $hours->hourOf('by-self', $sessions));
	}//end testASessionIsFoundByUuidOrSelfId()

	/**
	 * An hour is covered when it lies in the range, ends included; an unplaced session is never covered.
	 *
	 * @return void
	 */
	public function testAnHourIsCoveredInsideTheRange(): void {
		$hours = new LessonHours();

		$this->assertTrue($hours->covers(2, [2, 4]));
		$this->assertTrue($hours->covers(4, [2, 4]));
		$this->assertFalse($hours->covers(1, [2, 4]));
		$this->assertFalse($hours->covers(5, [2, 4]));
		$this->assertFalse($hours->covers(null, [1, LessonHours::LAST_HOUR]));
	}//end testAnHourIsCoveredInsideTheRange()
}//end class
