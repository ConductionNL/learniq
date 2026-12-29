<?php

/**
 * Tests for ConferenceBookingMode: how a round is booked and how many slots a child may take.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ConferenceBookingMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ConferenceBookingMode.
 */
#[CoversClass(ConferenceBookingMode::class)]
class ConferenceBookingModeTest extends TestCase {

	/**
	 * Only an explicit direct round is direct; anything else collects preferences.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function modeProvider(): array {
		return [
			'direct'            => [['bookingMode' => 'direct'], 'direct'],
			'preference'        => [['bookingMode' => 'preference'], 'preference'],
			'missing'           => [[], 'preference'],
			'unknown value'     => [['bookingMode' => 'lottery'], 'preference'],
			'null'              => [['bookingMode' => null], 'preference'],
			'wrong letter case' => [['bookingMode' => 'Direct'], 'preference'],
		];
	}//end modeProvider()

	/**
	 * The mode follows the round's bookingMode and defaults to preference.
	 *
	 * @param array<string, mixed> $round    The round.
	 * @param string               $expected The mode.
	 *
	 * @return void
	 */
	#[DataProvider('modeProvider')]
	public function testModeFollowsTheRoundAndDefaultsToPreference(array $round, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new ConferenceBookingMode())->modeOf(round: $round));
		$this->assertSame(expected: $expected === 'direct', actual: (new ConferenceBookingMode())->isDirect(round: $round));
	}//end testModeFollowsTheRoundAndDefaultsToPreference()

	/**
	 * A child takes one slot unless the round names a larger whole number.
	 *
	 * @return void
	 */
	public function testMaxBookingsPerChildIsAtLeastOne(): void {
		$mode = new ConferenceBookingMode();

		$this->assertSame(expected: 3, actual: $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => 3]));
		$this->assertSame(expected: 1, actual: $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => 1]));
		$this->assertSame(expected: 1, actual: $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => 0]));
		$this->assertSame(expected: 1, actual: $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => -2]));
		$this->assertSame(expected: 1, actual: $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => '4']));
		$this->assertSame(expected: 1, actual: $mode->maxBookingsPerChild(round: ['maxBookingsPerChild' => 2.5]));
		$this->assertSame(expected: 1, actual: $mode->maxBookingsPerChild(round: []));
	}//end testMaxBookingsPerChildIsAtLeastOne()
}//end class
