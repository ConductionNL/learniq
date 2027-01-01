<?php

/**
 * Tests for HourReturnSubject.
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
 * @spec openspec/specs/bpv/spec.md#requirement-a-returned-week-names-the-day-and-the-question
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\HourReturnSubject;
use PHPUnit\Framework\TestCase;

/**
 * The message line of a returned week names the day, else the week.
 */
class HourReturnSubjectTest extends TestCase {

	/**
	 * A returned day reads as its weekday, day and month, the way the board writes it.
	 *
	 * @return void
	 * @spec   openspec/specs/bpv/spec.md#scenario-the-dentist-on-tuesday
	 */
	public function testAReturnedDayIsNamedInFull(): void {
		self::assertSame('Vraag over je uren van dinsdag 29 september', (new HourReturnSubject())->forWeek(date: '2026-09-29', isoWeek: '2026-W40'));
		self::assertSame('Vraag over je uren van maandag 5 oktober', (new HourReturnSubject())->forWeek(date: '2026-10-05', isoWeek: '2026-W41'));
		self::assertSame('Vraag over je uren van zondag 1 maart', (new HourReturnSubject())->forWeek(date: '2026-03-01', isoWeek: '2026-W09'));
	}//end testAReturnedDayIsNamedInFull()

	/**
	 * Without a readable day the line names the week, and without a readable week "deze week".
	 *
	 * @return void
	 */
	public function testWithoutADayTheWeekIsNamed(): void {
		self::assertSame('Vraag over je uren van week 40', (new HourReturnSubject())->forWeek(date: '', isoWeek: '2026-W40'));
		self::assertSame('Vraag over je uren van week 9', (new HourReturnSubject())->forWeek(date: '2026-02-30', isoWeek: '2026-W09'));
		self::assertSame('Vraag over je uren van deze week', (new HourReturnSubject())->forWeek(date: '', isoWeek: 'week 40'));
	}//end testWithoutADayTheWeekIsNamed()

	/**
	 * A returned week links to the hours page with the week chosen.
	 *
	 * @return void
	 */
	public function testAReturnedWeekLinksToItsHoursPage(): void {
		self::assertSame(
			expected: ['label' => 'Uren aanpassen', 'href' => '/mijn/learniq/studentHourWeeks/ee030040-0000-4000-8000-000000000001'],
			actual: (new HourReturnSubject())->linkFor(weekId: 'ee030040-0000-4000-8000-000000000001')
		);
	}//end testAReturnedWeekLinksToItsHoursPage()

	/**
	 * A week without an id, or with one that is not a plain id, gets no link
	 * rather than an address that could leave the page.
	 *
	 * @return void
	 */
	public function testAWeekWithoutAPlainIdGetsNoLink(): void {
		foreach (['', '../../settings', 'a/b', '//evil.example', "ee03\n"] as $id) {
			self::assertNull(actual: (new HourReturnSubject())->linkFor(weekId: $id), message: $id);
		}
	}//end testAWeekWithoutAPlainIdGetsNoLink()
}//end class
