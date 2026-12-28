<?php

/**
 * A conference round carries its scope and its slot timing (parent-conferences spec).
 *
 * A round names the cohorts and teachers it covers, how long each
 * conversation lasts and the walking gap between two of them. These tests read
 * the shipped register, so a lost field, a changed default or a scope that is
 * no longer a list of cohorts fails them.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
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
 * @spec openspec/specs/parent-conferences/spec.md#requirement-a-conference-round-declares-its-scope-slot-duration-and-buffer-time
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The scope and timing fields of a ConferenceRound.
 */
class ConferenceRoundTimingFieldsTest extends TestCase {

	/**
	 * The properties of the ConferenceRound schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function properties(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas']['ConferenceRound']['properties'];

	}//end properties()

	/**
	 * A round holds a slot length of ten minutes unless set, and a buffer that can be set per round.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-a-coordinator-configures-a-round-with-a-10-minute-slot-and-a-2-minute-buffer
	 */
	public function testARoundHoldsASlotLengthAndABufferInWholeMinutes(): void {
		$properties = $this->properties();

		self::assertSame('integer', $properties['slotDurationMinutes']['type']);
		self::assertSame(10, $properties['slotDurationMinutes']['default'], 'a conversation lasts ten minutes unless the round says otherwise');
		self::assertSame('integer', $properties['bufferMinutes']['type']);
		self::assertSame(0, $properties['bufferMinutes']['default'], 'no gap unless the round asks for one');
		self::assertArrayNotHasKey('readOnly', $properties['bufferMinutes'], 'the coordinator can set it per round');

	}//end testARoundHoldsASlotLengthAndABufferInWholeMinutes()

	/**
	 * A round names the cohorts it covers, the eligible teachers and the booking window.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-a-coordinator-configures-a-round-with-a-10-minute-slot-and-a-2-minute-buffer
	 */
	public function testARoundNamesItsCohortsTeachersAndBookingWindow(): void {
		$properties = $this->properties();

		self::assertSame('array', $properties['cohortIds']['type']);
		self::assertSame('uuid', $properties['cohortIds']['items']['format'], 'the scope is a list of cohort ids');
		self::assertSame('array', $properties['teacherIds']['type']);
		self::assertArrayHasKey('bookingOpensAt', $properties);
		self::assertArrayHasKey('bookingClosesAt', $properties);

	}//end testARoundNamesItsCohortsTeachersAndBookingWindow()

}//end class
