<?php

/**
 * A round's booking mode and booking allowance.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ConferenceBookingMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\ConferenceBookingMode::class)]
class ConferenceBookingModeTest extends TestCase {

	/**
	 * Only an explicit `direct` makes a round direct; everything else is preference.
	 *
	 * @return void
	 */
	public function testOnlyDirectIsDirect(): void {
		$mode = new ConferenceBookingMode();

		$this->assertSame('direct', $mode->modeOf(['bookingMode' => 'direct']));
		$this->assertSame('preference', $mode->modeOf(['bookingMode' => 'preference']));
		$this->assertSame('preference', $mode->modeOf([]));
		$this->assertSame('preference', $mode->modeOf(['bookingMode' => 'Direct']));
		$this->assertSame('preference', $mode->modeOf(['bookingMode' => true]));
		$this->assertSame('preference', $mode->modeOf(['bookingMode' => null]));
		$this->assertSame('preference', $mode->modeOf(['bookingMode' => 'lottery']));
	}//end testOnlyDirectIsDirect()

	/**
	 * The direct check follows the mode.
	 *
	 * @return void
	 */
	public function testIsDirectFollowsTheMode(): void {
		$mode = new ConferenceBookingMode();

		$this->assertTrue($mode->isDirect(['bookingMode' => 'direct']));
		$this->assertFalse($mode->isDirect(['bookingMode' => 'preference']));
		$this->assertFalse($mode->isDirect([]));
		$this->assertFalse($mode->isDirect(['bookingMode' => 'lottery']));
	}//end testIsDirectFollowsTheMode()

	/**
	 * The allowance is the stored integer above one; anything else is one booking.
	 *
	 * @return void
	 */
	public function testTheAllowanceIsAtLeastOne(): void {
		$mode = new ConferenceBookingMode();

		$this->assertSame(3, $mode->maxBookingsPerChild(['maxBookingsPerChild' => 3]));
		$this->assertSame(1, $mode->maxBookingsPerChild(['maxBookingsPerChild' => 1]));
		$this->assertSame(1, $mode->maxBookingsPerChild(['maxBookingsPerChild' => 0]));
		$this->assertSame(1, $mode->maxBookingsPerChild(['maxBookingsPerChild' => -2]));
		$this->assertSame(1, $mode->maxBookingsPerChild(['maxBookingsPerChild' => '4']));
		$this->assertSame(1, $mode->maxBookingsPerChild(['maxBookingsPerChild' => 2.5]));
		$this->assertSame(1, $mode->maxBookingsPerChild([]));
	}//end testTheAllowanceIsAtLeastOne()
}//end class
