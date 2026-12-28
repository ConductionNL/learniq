<?php

/**
 * Learniq ScheduleDateText unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-public-index-carries-a-schools-published-test-schedule
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ScheduleDateText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Period labels and sitting lines of the public test schedule.
 */
#[CoversClass(\OCA\Learniq\Portal\ScheduleDateText::class)]
class ScheduleDateTextTest extends TestCase {

	/**
	 * A period names its days: one day, a range in one month, a range across months, or only its name.
	 *
	 * @return void
	 */
	public function testPeriodLabels(): void {
		$text = new ScheduleDateText();

		self::assertSame('Toetsweek 1, 9 - 13 november', $text->periodLabel(['name' => ' Toetsweek 1 ', 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-13T00:00:00Z']));
		self::assertSame('30 november - 4 december', $text->periodLabel(['startsOn' => '2026-11-30', 'endsOn' => '2026-12-04']));
		self::assertSame('Herkansing, 2 februari', $text->periodLabel(['name' => 'Herkansing', 'startsOn' => '2027-02-02']));
		self::assertSame('3 maart', $text->periodLabel(['startsOn' => '2027-03-03', 'endsOn' => '2027-03-03']));
		self::assertSame('Toetsweek 2', $text->periodLabel(['name' => 'Toetsweek 2', 'endsOn' => '2027-03-03']));
		self::assertSame('', $text->periodLabel([]));
	}//end testPeriodLabels()

	/**
	 * A sitting line carries weekday, day, short month, clock times and subject, each when known.
	 *
	 * @return void
	 */
	public function testLines(): void {
		$text = new ScheduleDateText();

		self::assertSame('Di 10 nov, 08.30 - 10.10, Wiskunde A', $text->line('2026-11-10T08:30:00+01:00', '2026-11-10T10:10:00+01:00', 'Wiskunde A'));
		self::assertSame('Di 10 nov, 08.30', $text->line('2026-11-10T08:30:00+01:00', '2026-11-10', ''));
		self::assertSame('Di 10 nov, Engels', $text->line('2026-11-10', '', 'Engels'));
		self::assertSame(' 0 , Engels', $text->line('garbage', '', 'Engels'));
	}//end testLines()

	/**
	 * A clock time needs a date-time; a bare date has none.
	 *
	 * @return void
	 */
	public function testClock(): void {
		$text = new ScheduleDateText();

		self::assertSame('13.45', $text->clock('2026-11-10T13:45:00Z'));
		self::assertSame('', $text->clock('2026-11-10'));
		self::assertSame('', $text->clock('2026-11-10 13:45:00'));
	}//end testClock()
}//end class
