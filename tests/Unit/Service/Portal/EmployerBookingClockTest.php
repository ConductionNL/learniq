<?php

/**
 * Unit tests for EmployerBookingClock.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\EmployerBookingClock;
use OCA\Learniq\Service\Portal\EmployerBookingFacts;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * The clock reads Nextcloud's time when given and answers in the course-day zone.
 */
class EmployerBookingClockTest extends TestCase {

	/**
	 * A given clock's moment comes back in the course-day zone.
	 *
	 * @return void
	 */
	public function testNowReadsTheGivenClockInTheCourseDayZone(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable('2026-10-02T13:20:00+00:00'))->getTimestamp());

		$now = (new EmployerBookingClock(time: $time))->now();

		$this->assertSame(EmployerBookingFacts::ZONE, $now->getTimezone()->getName());
		$this->assertSame('2026-10-02T13:20:00+00:00', $now->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
	}//end testNowReadsTheGivenClockInTheCourseDayZone()

	/**
	 * The stamp is the given clock's moment as an ATOM string with the zone's offset.
	 *
	 * @return void
	 */
	public function testStampFormatsTheMomentAsAtom(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable('2026-10-02T13:20:00+00:00'))->getTimestamp());

		$stamp = (new EmployerBookingClock(time: $time))->stamp();

		$expected = (new DateTimeImmutable('2026-10-02T13:20:00+00:00'))
			->setTimezone(new \DateTimeZone(EmployerBookingFacts::ZONE))
			->format(DATE_ATOM);
		$this->assertSame($expected, $stamp);
	}//end testStampFormatsTheMomentAsAtom()

	/**
	 * Without a given clock the system clock answers, in the course-day zone.
	 *
	 * @return void
	 */
	public function testNowFallsBackToTheSystemClock(): void {
		$before = time();
		$now = (new EmployerBookingClock())->now();
		$after = time();

		$this->assertSame(EmployerBookingFacts::ZONE, $now->getTimezone()->getName());
		$this->assertGreaterThanOrEqual($before, $now->getTimestamp());
		$this->assertLessThanOrEqual($after, $now->getTimestamp());
	}//end testNowFallsBackToTheSystemClock()
}//end class
