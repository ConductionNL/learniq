<?php

/**
 * TodayMomentTest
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
use OCA\Learniq\Service\Today\TodayMoment;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * A stored moment is read in the time zone of "now", and a blank or unreadable value is no moment at all.
 */
#[CoversTrait(TodayMoment::class)]
final class TodayMomentTest extends TestCase {

	/**
	 * Reads a value through the trait's private helper.
	 *
	 * @param string            $value The stored text.
	 * @param DateTimeImmutable $now   The reference moment, which carries the time zone.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function read(string $value, DateTimeImmutable $now): ?DateTimeImmutable {
		$reader = new class () {
			use TodayMoment;

			/**
			 * Calls the trait's helper.
			 *
			 * @param string            $value The stored text.
			 * @param DateTimeImmutable $now   The reference moment.
			 *
			 * @return DateTimeImmutable|null
			 */
			public function read(string $value, DateTimeImmutable $now): ?DateTimeImmutable {
				return self::moment(value: $value, now: $now);
			}//end read()
		};

		return $reader->read(value: $value, now: $now);
	}//end read()

	/**
	 * Blank text, however much whitespace, is no moment.
	 *
	 * @return void
	 */
	public function testBlankTextIsNoMoment(): void {
		$now = new DateTimeImmutable('2026-12-30 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertNull(actual: self::read(value: '', now: $now));
		self::assertNull(actual: self::read(value: "  \t ", now: $now));
	}//end testBlankTextIsNoMoment()

	/**
	 * Text that is not a date is no moment, and does not throw.
	 *
	 * @return void
	 */
	public function testUnreadableTextIsNoMoment(): void {
		$now = new DateTimeImmutable('2026-12-30 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertNull(actual: self::read(value: 'not a date at all', now: $now));
	}//end testUnreadableTextIsNoMoment()

	/**
	 * A value with an offset keeps the instant but is shown in the time zone of now.
	 *
	 * @return void
	 */
	public function testAValueWithAnOffsetIsShownInTheZoneOfNow(): void {
		$now    = new DateTimeImmutable('2026-12-30 10:00:00', new DateTimeZone('Europe/Amsterdam'));
		$moment = self::read(value: '2026-12-30T08:30:00+00:00', now: $now);

		self::assertNotNull(actual: $moment);
		self::assertSame(expected: 'Europe/Amsterdam', actual: $moment->getTimezone()->getName());
		self::assertSame(expected: '2026-12-30 09:30:00', actual: $moment->format(format: 'Y-m-d H:i:s'));
	}//end testAValueWithAnOffsetIsShownInTheZoneOfNow()

	/**
	 * A value without an offset is read as local time in the zone of now.
	 *
	 * @return void
	 */
	public function testAValueWithoutAnOffsetIsLocalTimeInTheZoneOfNow(): void {
		$now    = new DateTimeImmutable('2026-07-01 10:00:00', new DateTimeZone('Europe/Amsterdam'));
		$moment = self::read(value: '2026-07-01 14:00:00', now: $now);

		self::assertNotNull(actual: $moment);
		self::assertSame(expected: '2026-07-01T14:00:00+02:00', actual: $moment->format(format: DATE_ATOM));
	}//end testAValueWithoutAnOffsetIsLocalTimeInTheZoneOfNow()
}//end class
