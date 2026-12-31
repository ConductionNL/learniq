<?php

/**
 * Unit tests for SchoolYearClock: the school year and the server's clock, handed to a listener as one pair.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use Error;
use OCA\Learniq\Listener\SchoolYearClock;
use OCA\Learniq\Service\Calendar\SchoolYear;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Listener\SchoolYearClock::class)]
#[UsesClass(\OCA\Learniq\Service\Calendar\SchoolYear::class)]
class SchoolYearClockTest extends TestCase {

	/**
	 * The pair hands back the very school year and clock it was made with.
	 *
	 * @return void
	 */
	public function testTheSchoolYearAndClockAreTheOnesGiven(): void {
		$year  = new SchoolYear();
		$clock = $this->createMock(ITimeFactory::class);

		$pair = new SchoolYearClock(schoolYear: $year, timeFactory: $clock);

		self::assertSame($year, $pair->schoolYear);
		self::assertSame($clock, $pair->timeFactory);
		self::assertSame('08-01', $pair->schoolYear->start());
	}//end testTheSchoolYearAndClockAreTheOnesGiven()

	/**
	 * Once made, the pair cannot be given another clock.
	 *
	 * @return void
	 */
	public function testTheClockCannotBeReplaced(): void {
		$pair = new SchoolYearClock(schoolYear: new SchoolYear(), timeFactory: $this->createMock(ITimeFactory::class));

		$this->expectException(Error::class);
		// @phpstan-ignore-next-line property.readOnlyAssignOutOfClass -- the write is what the test proves is refused.
		$pair->timeFactory = $this->createMock(ITimeFactory::class);
	}//end testTheClockCannotBeReplaced()
}//end class
