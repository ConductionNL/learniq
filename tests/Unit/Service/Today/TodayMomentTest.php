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
 * @spec exclude Test of a shared time helper, not a behavioural requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\TodayMoment;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * The moment reader returns null for empty or unreadable text, and otherwise the
 * same instant expressed in the time zone of now.
 */
#[CoversTrait(TodayMoment::class)]
final class TodayMomentTest extends TestCase {

	/**
	 * Reads a moment through a class that uses the trait.
	 *
	 * @param string            $value The ISO 8601 text.
	 * @param DateTimeImmutable $now   Now.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function read(string $value, DateTimeImmutable $now): ?DateTimeImmutable {
		$reader = new class {
			use TodayMoment;

			/**
			 * Public door onto the private reader.
			 *
			 * @param string            $value The ISO 8601 text.
			 * @param DateTimeImmutable $now   Now.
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
	 * Empty and blank text is no moment.
	 *
	 * @return void
	 */
	public function testEmptyAndBlankTextIsNoMoment(): void {
		$now = new DateTimeImmutable('2026-12-31 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertNull(actual: $this->read(value: '', now: $now));
		self::assertNull(actual: $this->read(value: "  \t ", now: $now));
	}//end testEmptyAndBlankTextIsNoMoment()

	/**
	 * Text that is not a date is no moment.
	 *
	 * @return void
	 */
	public function testUnreadableTextIsNoMoment(): void {
		$now = new DateTimeImmutable('2026-12-31 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertNull(actual: $this->read(value: 'not a date at all', now: $now));
	}//end testUnreadableTextIsNoMoment()

	/**
	 * A moment with an offset keeps its instant and is shown in the time zone of now.
	 *
	 * @return void
	 */
	public function testAMomentIsShownInTheTimeZoneOfNow(): void {
		$now    = new DateTimeImmutable('2026-12-31 10:00:00', new DateTimeZone('Europe/Amsterdam'));
		$moment = $this->read(value: '2026-12-31T09:00:00+00:00', now: $now);

		self::assertNotNull(actual: $moment);
		self::assertSame(expected: 'Europe/Amsterdam', actual: $moment->getTimezone()->getName());
		self::assertSame(expected: '2026-12-31 10:00:00', actual: $moment->format('Y-m-d H:i:s'));
		self::assertSame(expected: (new DateTimeImmutable('2026-12-31T09:00:00+00:00'))->getTimestamp(), actual: $moment->getTimestamp());
	}//end testAMomentIsShownInTheTimeZoneOfNow()

	/**
	 * A moment without an offset is read in the time zone of now.
	 *
	 * @return void
	 */
	public function testAMomentWithoutAnOffsetIsReadInTheTimeZoneOfNow(): void {
		$now    = new DateTimeImmutable('2026-07-01 10:00:00', new DateTimeZone('Europe/Amsterdam'));
		$moment = $this->read(value: '2026-07-01T08:30:00', now: $now);

		self::assertNotNull(actual: $moment);
		self::assertSame(expected: '2026-07-01 08:30:00', actual: $moment->format('Y-m-d H:i:s'));
		self::assertSame(expected: 7200, actual: $moment->getOffset());
	}//end testAMomentWithoutAnOffsetIsReadInTheTimeZoneOfNow()
}//end class
