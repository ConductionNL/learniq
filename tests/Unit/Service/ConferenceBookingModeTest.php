<?php

/**
 * Learniq ConferenceBookingMode unit tests.
 *
 * A conference round books either directly or by preference; an unknown or
 * missing mode is a preference round, and a child has at least one booking.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ConferenceBookingMode;
use PHPUnit\Framework\TestCase;

/**
 * The booking mode and the booking limit of one conference round.
 *
 * @covers \OCA\Learniq\Service\ConferenceBookingMode
 */
final class ConferenceBookingModeTest extends TestCase {

	/**
	 * Only the exact value `direct` makes a direct round.
	 *
	 * @return void
	 */
	public function testOnlyDirectIsDirect(): void {
		$mode = new ConferenceBookingMode();

		$this->assertSame('direct', $mode->modeOf(round: ['bookingMode' => 'direct']));
		$this->assertTrue($mode->isDirect(round: ['bookingMode' => 'direct']));
		$this->assertSame('preference', $mode->modeOf(round: ['bookingMode' => 'preference']));
		$this->assertFalse($mode->isDirect(round: ['bookingMode' => 'preference']));
	}//end testOnlyDirectIsDirect()

	/**
	 * A missing, unknown or differently-cased mode is a preference round.
	 *
	 * @return void
	 */
	public function testAnythingElseIsAPreferenceRound(): void {
		$mode = new ConferenceBookingMode();

		foreach ([[], ['bookingMode' => null], ['bookingMode' => 'first-come'], ['bookingMode' => 'DIRECT'], ['bookingMode' => true]] as $round) {
			$this->assertSame('preference', $mode->modeOf(round: $round));
			$this->assertFalse($mode->isDirect(round: $round));
		}
	}//end testAnythingElseIsAPreferenceRound()

	/**
	 * A whole number above one is the child's booking limit.
	 *
	 * @return void
	 */
	public function testAnIntegerAboveOneIsTheLimit(): void {
		$mode = new ConferenceBookingMode();

		$this->assertSame(2, $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => 2]));
		$this->assertSame(5, $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => 5]));
	}//end testAnIntegerAboveOneIsTheLimit()

	/**
	 * Nothing usable gives one booking per child.
	 *
	 * @return void
	 */
	public function testAnythingElseGivesOneBooking(): void {
		$mode = new ConferenceBookingMode();

		$values = [null, 1, 0, -3, '3', 2.5];
		$this->assertSame(1, $mode->maxBookingsPerChild(round: []));
		foreach ($values as $value) {
			$this->assertSame(1, $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => $value]));
		}
	}//end testAnythingElseGivesOneBooking()
}//end class
