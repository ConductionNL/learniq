<?php

/**
 * Learniq course day lines test: the Dutch day labels and working-day dates.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\CourseDayLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Day names, day lists and the working-day arithmetic of a course day.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\CourseDayLines::class)]
class CourseDayLinesDatesTest extends TestCase {

	/**
	 * A day in the course zone.
	 *
	 * @param string $date The day, as Y-m-d.
	 *
	 * @return DateTimeImmutable
	 */
	private static function day(string $date): DateTimeImmutable {
		return (new CourseDayLines())->date(value: $date . 'T09:00:00+02:00');
	}//end day()

	/**
	 * The weekday and the dates read in Dutch.
	 *
	 * @return void
	 */
	public function testWeekdayAndDatesReadInDutch(): void {
		$lines = new CourseDayLines();
		$day   = self::day('2026-10-16');

		$this->assertSame('vrijdag', $lines->weekday($day));
		$this->assertSame('vrijdag 16 oktober', $lines->dayAndDate($day));
		$this->assertSame('16 oktober', $lines->dayMonth($day));
		$this->assertSame('16 oktober 2026', $lines->longDate($day));
		$this->assertSame('zondag', $lines->weekday(self::day('2026-10-18')));
	}//end testWeekdayAndDatesReadInDutch()

	/**
	 * Unreadable values give no date; a readable one is moved to the course zone.
	 *
	 * @return void
	 */
	public function testDateRejectsNonTextAndGarbageAndUsesTheCourseZone(): void {
		$lines = new CourseDayLines();

		$this->assertNull($lines->date(null));
		$this->assertNull($lines->date(12));
		$this->assertNull($lines->date('   '));
		$this->assertNull($lines->date('not a date'));
		$this->assertSame('11:00', $lines->date('2026-10-16T09:00:00+00:00')->format('H:i'));
	}//end testDateRejectsNonTextAndGarbageAndUsesTheCourseZone()

	/**
	 * Days come out once each, in date order, at midnight; sessions without a start are left out.
	 *
	 * @return void
	 */
	public function testDaysAreDistinctSortedAndAtMidnight(): void {
		$days = (new CourseDayLines())->days(
			[
				['startsAt' => '2026-10-17T13:00:00+02:00'],
				['startsAt' => '2026-10-16T09:00:00+02:00'],
				['startsAt' => '2026-10-16T14:00:00+02:00'],
				['startsAt' => null],
				[],
			]
		);

		$this->assertCount(2, $days);
		$this->assertSame('2026-10-16 00:00', $days[0]->format('Y-m-d H:i'));
		$this->assertSame('2026-10-17 00:00', $days[1]->format('Y-m-d H:i'));
	}//end testDaysAreDistinctSortedAndAtMidnight()

	/**
	 * No days give no label; one day gives its weekday and date.
	 *
	 * @return void
	 */
	public function testDayLabelForNoDayAndForOneDay(): void {
		$lines = new CourseDayLines();

		$this->assertNull($lines->dayLabel([]));
		$this->assertSame('vrijdag 16 oktober', $lines->dayLabel([self::day('2026-10-16')]));
	}//end testDayLabelForNoDayAndForOneDay()

	/**
	 * Two days of one month share the month; two months each keep their own.
	 *
	 * @return void
	 */
	public function testDayLabelForTwoDays(): void {
		$lines = new CourseDayLines();

		$this->assertSame(
			'vrijdag 16 en zaterdag 17 oktober',
			$lines->dayLabel([self::day('2026-10-16'), self::day('2026-10-17')])
		);
		$this->assertSame(
			'vrijdag 30 oktober en maandag 2 november',
			$lines->dayLabel([self::day('2026-10-30'), self::day('2026-11-02')])
		);
	}//end testDayLabelForTwoDays()

	/**
	 * Three or more days are grouped by month with a spoken list.
	 *
	 * @return void
	 */
	public function testDayLabelForMoreThanTwoDaysGroupsByMonth(): void {
		$lines = new CourseDayLines();

		$this->assertSame(
			'16, 17 en 18 oktober',
			$lines->dayLabel([self::day('2026-10-16'), self::day('2026-10-17'), self::day('2026-10-18')])
		);
		$this->assertSame(
			'30 en 31 oktober en 1 november',
			$lines->dayLabel([self::day('2026-10-30'), self::day('2026-10-31'), self::day('2026-11-01')])
		);
	}//end testDayLabelForMoreThanTwoDaysGroupsByMonth()

	/**
	 * The details are due at noon on the last working day before the first day.
	 *
	 * @return void
	 */
	public function testDetailsAreDueAtNoonOnTheLastWorkingDayBefore(): void {
		$lines = new CourseDayLines();

		$this->assertNull($lines->detailsDueAt(null));
		$this->assertSame('2026-10-15T12:00:00+02:00', $lines->detailsDueAt(self::day('2026-10-16')));
		$this->assertSame('2026-10-16T12:00:00+02:00', $lines->detailsDueAt(self::day('2026-10-19')));
		$this->assertSame('2026-10-16T12:00:00+02:00', $lines->detailsDueAt(self::day('2026-10-18')));
	}//end testDetailsAreDueAtNoonOnTheLastWorkingDayBefore()

	/**
	 * Working days are counted over the weekend.
	 *
	 * @return void
	 */
	public function testWorkingDaysAfterSkipTheWeekend(): void {
		$lines = new CourseDayLines();

		$this->assertSame('2026-10-16', $lines->workingDaysAfter(self::day('2026-10-15'), 1)->format('Y-m-d'));
		$this->assertSame('2026-10-19', $lines->workingDaysAfter(self::day('2026-10-16'), 1)->format('Y-m-d'));
		$this->assertSame('2026-10-23', $lines->workingDaysAfter(self::day('2026-10-16'), 5)->format('Y-m-d'));
		$this->assertSame('2026-10-16', $lines->workingDaysAfter(self::day('2026-10-16'), 0)->format('Y-m-d'));
	}//end testWorkingDaysAfterSkipTheWeekend()
}//end class
