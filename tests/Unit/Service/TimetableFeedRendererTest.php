<?php

/**
 * Unit tests for TimetableFeedRenderer.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/timetable-calendar-feed/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\TimetableFeedEventBuilder;
use OCA\Learniq\Service\TimetableFeedRenderer;
use OCA\Learniq\Service\TimetableIcsWriter;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;

/**
 * Tests for the feed renderer: events come from the builder, the calendar name
 * is in the owner's language, and the result is a parseable iCalendar.
 */
class TimetableFeedRendererTest extends TestCase {
	/**
	 * The feed carries the owner's translated name and the built events.
	 *
	 * @return void
	 */
	public function testRendersTheOwnersLanguageAndEvents(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('teacher-1');

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text === 'My timetable' ? 'Mijn rooster' : $text);

		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->once())->method('getUserLanguage')->with($owner)->willReturn('nl');
		$factory->expects($this->once())->method('get')->with('learniq', 'nl')->willReturn($l10n);

		$sessions = [['id' => 's-1']];
		$builder  = $this->createMock(TimetableFeedEventBuilder::class);
		$builder->expects($this->once())
			->method('events')
			->with('teacher-1', $sessions, $l10n)
			->willReturn(
				[
					['uid' => 's-1@learniq', 'start' => '2026-03-02T08:30:00+01:00', 'end' => '2026-03-02T09:20:00+01:00', 'summary' => 'Wiskunde', 'location' => 'Lokaal 2', 'description' => '', 'cancelled' => false],
				]
			);

		$ics = (new TimetableFeedRenderer($builder, new TimetableIcsWriter(), $factory))->render($owner, $sessions, 1767772800);

		$calendar = Reader::read($ics);
		$this->assertSame('Mijn rooster', (string) $calendar->{'X-WR-CALNAME'});
		$this->assertCount(1, $calendar->VEVENT);
		$this->assertSame('Wiskunde', (string) $calendar->VEVENT[0]->SUMMARY);
	}//end testRendersTheOwnersLanguageAndEvents()

	/**
	 * An owner without sessions gets a valid calendar with no events.
	 *
	 * @return void
	 */
	public function testNoSessionsGivesAnEmptyCalendar(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('teacher-2');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('getUserLanguage')->willReturn('en');
		$factory->method('get')->willReturn($l10n);
		$builder = $this->createMock(TimetableFeedEventBuilder::class);
		$builder->method('events')->willReturn([]);

		$ics = (new TimetableFeedRenderer($builder, new TimetableIcsWriter(), $factory))->render($owner, [], 1767772800);

		$calendar = Reader::read($ics);
		$this->assertSame('My timetable', (string) $calendar->{'X-WR-CALNAME'});
		$this->assertCount(0, $calendar->select('VEVENT'));
	}//end testNoSessionsGivesAnEmptyCalendar()
}//end class
