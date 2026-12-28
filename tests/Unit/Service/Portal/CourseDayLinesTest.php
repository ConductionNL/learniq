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
 * Tests for CourseDayLines::timeLabel().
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
}//end class
