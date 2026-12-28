<?php

/**
 * Learniq TestWeekNotice unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\TestWeekNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The words of a published test week's pupil message.
 */
#[CoversClass(\OCA\Learniq\Service\TestWeekNotice::class)]
class TestWeekNoticeTest extends TestCase {

	/**
	 * The line names the test week, as board vaartveld/Berichten draws it.
	 *
	 * @return void
	 */
	public function testTheLineNamesTheTestWeek(): void {
		self::assertSame('Toetsweek 1: je rooster staat klaar', (new TestWeekNotice())->subject(name: 'Toetsweek 1'));
		self::assertSame('Je toetsrooster staat klaar', (new TestWeekNotice())->subject(name: '  '));
	}//end testTheLineNamesTheTestWeek()

	/**
	 * The text names the days, then the planner's note.
	 *
	 * @return void
	 */
	public function testTheTextNamesTheDaysAndTheNote(): void {
		self::assertSame(
			'De toetsweek is van 9 tot en met 13 november. Kijk goed welke toetsen meetellen voor je schoolexamen.',
			(new TestWeekNotice())->text(startsOn: '2026-11-09', endsOn: '2026-11-13', pupilNote: 'Kijk goed welke toetsen meetellen voor je schoolexamen.')
		);
	}//end testTheTextNamesTheDaysAndTheNote()

	/**
	 * A week across two months names both months; a single day reads "op".
	 *
	 * @return void
	 */
	public function testMonthsAndSingleDays(): void {
		self::assertSame('De toetsweek is van 30 november tot en met 4 december.', (new TestWeekNotice())->text(startsOn: '2026-11-30', endsOn: '2026-12-04', pupilNote: ''));
		self::assertSame('De toetsweek is op 9 november.', (new TestWeekNotice())->text(startsOn: '2026-11-09', endsOn: '2026-11-09', pupilNote: ''));
		self::assertSame('De toetsweek is op 9 november.', (new TestWeekNotice())->text(startsOn: '2026-11-09', endsOn: '', pupilNote: ''));
	}//end testMonthsAndSingleDays()

	/**
	 * A date that cannot be read is left out, the note still stands.
	 *
	 * @return void
	 */
	public function testAnUnreadableDateIsLeftOut(): void {
		self::assertSame('Neem je schoolpas mee.', (new TestWeekNotice())->text(startsOn: 'binnenkort', endsOn: '2026-11-13', pupilNote: ' Neem je schoolpas mee. '));
		self::assertSame('', (new TestWeekNotice())->text(startsOn: '', endsOn: '', pupilNote: ''));
	}//end testAnUnreadableDateIsLeftOut()
}//end class
