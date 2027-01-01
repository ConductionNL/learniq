<?php

/**
 * Unit tests for the TodayMoment and TodayDayText traits.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use PHPUnit\Framework\Attributes\CoversTrait;
use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\TodayDayText;
use OCA\Learniq\Service\Today\TodayMoment;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * TodayMoment and TodayDayText.
 */
#[CoversTrait(TodayMoment::class)]
#[CoversTrait(TodayDayText::class)]
class TodayMomentAndDayTextTest extends TestCase {

	/**
	 * A moment is read in the time zone of now, whatever zone the text names.
	 *
	 * @return void
	 */
	public function testAMomentIsInTheTimeZoneOfNow(): void {
		$now    = new DateTimeImmutable(datetime: '2026-10-12 09:00', timezone: new DateTimeZone(timezone: 'Europe/Amsterdam'));
		$moment = self::momentHost()::read(value: '2026-10-13T08:30:00Z', now: $now);

		$this->assertNotNull(actual: $moment);
		$this->assertSame(expected: 'Europe/Amsterdam', actual: $moment->getTimezone()->getName());
		$this->assertSame(expected: '2026-10-13 10:30', actual: $moment->format(format: 'Y-m-d H:i'));
	}//end testAMomentIsInTheTimeZoneOfNow()

	/**
	 * An empty or unreadable text is no moment.
	 *
	 * @return void
	 */
	public function testAnEmptyOrUnreadableTextIsNull(): void {
		$now  = new DateTimeImmutable(datetime: '2026-10-12 09:00');
		$host = self::momentHost();

		$this->assertNull(actual: $host::read(value: '  ', now: $now));
		$this->assertNull(actual: $host::read(value: 'not a date', now: $now));
	}//end testAnEmptyOrUnreadableTextIsNull()

	/**
	 * A day reads as weekday, day and month in the reader's language.
	 *
	 * @return void
	 */
	public function testADayReadsInTheReadersLanguage(): void {
		$day = new DateTimeImmutable(datetime: '2026-10-13 10:00', timezone: new DateTimeZone(timezone: 'Europe/Amsterdam'));

		$this->assertSame(expected: 'dinsdag 13 oktober', actual: $this->dayHost(language: 'nl')->text(day: $day));
		$this->assertSame(expected: 'Tuesday 13 October', actual: $this->dayHost(language: 'en')->text(day: $day));
	}//end testADayReadsInTheReadersLanguage()

	/**
	 * A host exposing the moment trait's private step.
	 *
	 * @return object
	 */
	private static function momentHost(): object {
		return new class {
			use TodayMoment;

			public static function read(string $value, DateTimeImmutable $now): ?DateTimeImmutable {
				return self::moment(value: $value, now: $now);
			}
		};
	}//end momentHost()

	/**
	 * A host in the given language, exposing the day-text trait's private step.
	 *
	 * @param string $language The language code.
	 *
	 * @return object
	 */
	private function dayHost(string $language): object {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);

		return new class ($l10n) {
			use TodayDayText;

			public function __construct(private readonly IL10N $l10n) {
			}

			public function text(DateTimeImmutable $day): string {
				return $this->dayText(day: $day);
			}
		};
	}//end dayHost()
}//end class
