<?php

/**
 * Tests for CourseDayLines: the time line of a course's first day.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\CourseDayLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CourseDayLines::timeLabel() and dayLabel().
 */
#[CoversClass(\OCA\Learniq\Service\Portal\CourseDayLines::class)]
class CourseDayLinesTest extends TestCase {

	/**
	 * The first day runs from its earliest start to its latest end; without
	 * a first day, or without a whole session on it, there is no line.
	 *
	 * @return void
	 */
	public function testTheTimeLineOfTheFirstDay(): void {
		$lines    = new CourseDayLines();
		$firstDay = new DateTimeImmutable('2026-11-16');
		$sessions = [
			['startsAt' => '2026-11-16T13:00:00', 'endsAt' => '2026-11-16T16:30:00'],
			['startsAt' => '2026-11-16T08:30:00', 'endsAt' => '2026-11-16T12:00:00'],
			['startsAt' => '2026-11-17T08:00:00', 'endsAt' => '2026-11-17T18:00:00'],
		];

		self::assertSame('08.30 tot 16.30 uur', $lines->timeLabel($sessions, $firstDay));
		self::assertNull($lines->timeLabel($sessions, null));
		self::assertNull($lines->timeLabel([['startsAt' => '2026-11-16T08:30:00'], $sessions[2]], $firstDay));
	}//end testTheTimeLineOfTheFirstDay()

	/**
	 * The day line names one day in full, two days of one month with the month once, and more days by month.
	 *
	 * @return void
	 */
	public function testTheDayLineReadsAsTheEmployerWouldSayIt(): void {
		$lines = new CourseDayLines();
		$day   = static fn (string $date): DateTimeImmutable => new DateTimeImmutable($date);

		self::assertNull($lines->dayLabel([]));
		self::assertSame('donderdag 8 oktober', $lines->dayLabel([$day('2026-10-08')]));
		self::assertSame('dinsdag 20 en woensdag 21 oktober', $lines->dayLabel([$day('2026-10-20'), $day('2026-10-21')]));
		self::assertSame('woensdag 28 oktober en maandag 2 november', $lines->dayLabel([$day('2026-10-28'), $day('2026-11-02')]));
		self::assertSame('3, 4 en 10 november', $lines->dayLabel([$day('2026-11-03'), $day('2026-11-04'), $day('2026-11-10')]));
		self::assertSame('29 en 30 oktober en 2 november', $lines->dayLabel([$day('2026-10-29'), $day('2026-10-30'), $day('2026-11-02')]));
	}//end testTheDayLineReadsAsTheEmployerWouldSayIt()
}//end class
