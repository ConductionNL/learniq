<?php

/**
 * TodayDayTextTest
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Today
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
 * @spec exclude Test of a date helper, not a behavioural requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\TodayDayText;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * A day is written out in the language of the reader, in the time zone of the day.
 */
#[CoversTrait(TodayDayText::class)]
final class TodayDayTextTest extends TestCase {

	/**
	 * Writes a day through the trait, for a reader of the given language.
	 *
	 * @param string            $language The reader's language code.
	 * @param DateTimeImmutable $day      The day.
	 * @param string|null       $pattern  A pattern for the pattern helper, or null for the day text.
	 *
	 * @return string
	 */
	private function write(string $language, DateTimeImmutable $day, ?string $pattern=null): string {
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);

		$writer = new class ($l10n) {
			use TodayDayText;

			/**
			 * Builds the writer on the reader's translator.
			 *
			 * @param IL10N $l10n The translator.
			 */
			public function __construct(private readonly IL10N $l10n) {
			}//end __construct()

			/**
			 * Calls the trait's helpers.
			 *
			 * @param DateTimeImmutable $day     The day.
			 * @param string|null       $pattern A pattern, or null for the day text.
			 *
			 * @return string
			 */
			public function run(DateTimeImmutable $day, ?string $pattern): string {
				if ($pattern === null) {
					return $this->dayText(day: $day);
				}

				return $this->dayInPattern(day: $day, pattern: $pattern);
			}//end run()
		};

		return $writer->run(day: $day, pattern: $pattern);
	}//end write()

	/**
	 * The day text is the weekday, the day of the month and the month, in English for an English reader.
	 *
	 * @return void
	 */
	public function testTheDayIsWrittenInEnglishForAnEnglishReader(): void {
		$day = new DateTimeImmutable('2026-12-30 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertSame(expected: 'Wednesday 30 December', actual: $this->write(language: 'en', day: $day));
	}//end testTheDayIsWrittenInEnglishForAnEnglishReader()

	/**
	 * The same day is written in Dutch for a Dutch reader.
	 *
	 * @return void
	 */
	public function testTheDayIsWrittenInDutchForADutchReader(): void {
		$day = new DateTimeImmutable('2026-12-30 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertSame(expected: 'woensdag 30 december', actual: $this->write(language: 'nl', day: $day));
	}//end testTheDayIsWrittenInDutchForADutchReader()

	/**
	 * The day is read in its own time zone, so half past midnight in Amsterdam is already the next day.
	 *
	 * @return void
	 */
	public function testTheDayKeepsItsOwnTimeZone(): void {
		$day = new DateTimeImmutable('2026-12-31 00:30:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertSame(expected: 'Thursday 31 December', actual: $this->write(language: 'en', day: $day));
	}//end testTheDayKeepsItsOwnTimeZone()

	/**
	 * A given pattern decides what is written.
	 *
	 * @return void
	 */
	public function testAGivenPatternDecidesWhatIsWritten(): void {
		$day = new DateTimeImmutable('2026-12-30 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertSame(expected: '30 Dec', actual: $this->write(language: 'en', day: $day, pattern: 'd MMM'));
	}//end testAGivenPatternDecidesWhatIsWritten()
}//end class
