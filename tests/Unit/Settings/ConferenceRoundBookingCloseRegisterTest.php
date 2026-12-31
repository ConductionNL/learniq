<?php

/**
 * A conference round closes its booking window by itself, as the register declares it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/parent-conferences/spec.md#scenario-booking-closes-automatically-at-the-declared-close-time
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The ConferenceRound schema: close-booking fires at bookingClosesAt and notifies the coordinators.
 */
class ConferenceRoundBookingCloseRegisterTest extends TestCase {

	/**
	 * The ConferenceRound schema.
	 *
	 * @var array<string, mixed>
	 */
	private array $round;

	/**
	 * Load the schema once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$decoded = json_decode($raw, true);
		$this->assertIsArray($decoded);
		$this->round = $decoded['components']['schemas']['ConferenceRound'];
	}//end setUp()

	/**
	 * Close-booking leaves booking-open for booking-closed when bookingClosesAt passes.
	 *
	 * @return void
	 */
	public function testCloseBookingFiresAtTheCloseTime(): void {
		$transition = $this->round['x-openregister-lifecycle']['transitions']['close-booking'];

		$this->assertSame('booking-open', $transition['from']);
		$this->assertSame('booking-closed', $transition['to']);
		$this->assertSame('bookingClosesAt', $transition['firesAt']);
	}//end testCloseBookingFiresAtTheCloseTime()

	/**
	 * The date the transition fires at is a date-time property of the round.
	 *
	 * @return void
	 */
	public function testTheCloseTimeIsADateTimeProperty(): void {
		$property = $this->round['properties']['bookingClosesAt'];

		$this->assertSame('string', $property['type']);
		$this->assertContains($property['format'] ?? '', ['date-time', 'date']);
	}//end testTheCloseTimeIsADateTimeProperty()

	/**
	 * The coordinators are told on the transition, not on a manual-close reminder.
	 *
	 * @return void
	 */
	public function testCoordinatorsAreNotifiedOnTheCloseTransition(): void {
		$rule = $this->round['x-openregister-notifications']['bookingAutoClosed'];

		$this->assertSame('transition', $rule['trigger']['type']);
		$this->assertSame('close-booking', $rule['trigger']['action']);
		$this->assertSame(['coordinators'], $rule['recipients'][0]['groups']);
		$this->assertStringNotContainsString('manually', $rule['subject']['en']);
	}//end testCoordinatorsAreNotifiedOnTheCloseTransition()
}//end class
