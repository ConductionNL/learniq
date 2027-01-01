<?php

/**
 * Unit tests for TodayDayText: a day written in the reader's language.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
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
 * Tests for TodayDayText.
 */
#[CoversTrait(TodayDayText::class)]
class TodayDayTextTest extends TestCase {

	/**
	 * A host that uses the trait with a reader of the given language.
	 *
	 * @param string $language The reader's language code.
	 *
	 * @return object The host; its dayText and dayInPattern are public wrappers.
	 */
	private function hostFor(string $language): object {
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);

		return new class($l10n) {
			use TodayDayText;

			/**
			 * @param IL10N $l10n The reader's strings.
			 */
			public function __construct(private IL10N $l10n) {
			}

			/**
			 * @param DateTimeImmutable $day The day.
			 *
			 * @return string
			 */
			public function text(DateTimeImmutable $day): string {
				return $this->dayText(day: $day);
			}

			/**
			 * @param DateTimeImmutable $day     The day.
			 * @param string            $pattern The ICU pattern.
			 *
			 * @return string
			 */
			public function inPattern(DateTimeImmutable $day, string $pattern): string {
				return $this->dayInPattern(day: $day, pattern: $pattern);
			}
		};
	}

	/**
	 * A day reads as weekday, day and month in the reader's language.
	 *
	 * @return void
	 */
	public function testADayReadsInTheReadersLanguage(): void {
		$day = new DateTimeImmutable('2026-10-13', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame(expected: 'dinsdag 13 oktober', actual: $this->hostFor(language: 'nl')->text(day: $day));
		$this->assertSame(expected: 'Tuesday 13 October', actual: $this->hostFor(language: 'en')->text(day: $day));
	}//end testADayReadsInTheReadersLanguage()

	/**
	 * A pattern the caller passes shapes the text.
	 *
	 * @return void
	 */
	public function testAPatternShapesTheText(): void {
		$day = new DateTimeImmutable('2026-10-13', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame(expected: '13 oktober', actual: $this->hostFor(language: 'nl')->inPattern(day: $day, pattern: 'd MMMM'));
	}//end testAPatternShapesTheText()
}//end class
