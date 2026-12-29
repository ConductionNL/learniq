<?php

/**
 * Unit tests for CourseDayFacts.
 *
 * Pins the places taken, the placed and cancelled readings, the last session
 * date, the open results and the stored decision and count.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\CourseDay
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

namespace OCA\Learniq\Tests\Unit\Service\CourseDay;

use OCA\Learniq\Service\CourseDay\CourseDayFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a course day's bookings, enrolments and sessions say.
 */
#[CoversClass(CourseDayFacts::class)]
final class CourseDayFactsTest extends TestCase {
	/**
	 * The facts under test.
	 *
	 * @var CourseDayFacts
	 */
	private CourseDayFacts $facts;

	/**
	 * Build the facts.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->facts = new CourseDayFacts();
	}//end setUp()

	/**
	 * An enrolment holds a place while it is pending, active or completed; no lifecycle reads as pending.
	 *
	 * @param array<string, mixed> $enrolment The enrolment.
	 * @param bool                 $expected  Whether it holds a place.
	 *
	 * @return void
	 */
	#[DataProvider('placedCases')]
	public function testIsPlacedFollowsTheLifecycle(array $enrolment, bool $expected): void {
		$this->assertSame(expected: $expected, actual: $this->facts->isPlaced(enrolment: $enrolment));
	}//end testIsPlacedFollowsTheLifecycle()

	/**
	 * Enrolments and whether they hold a place.
	 *
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function placedCases(): array {
		return [
			'pending'      => [['lifecycle' => 'pending'], true],
			'active'       => [['lifecycle' => 'active'], true],
			'completed'    => [['lifecycle' => 'completed'], true],
			'no lifecycle' => [[], true],
			'cancelled'    => [['lifecycle' => 'cancelled'], false],
			'withdrawn'    => [['lifecycle' => 'withdrawn'], false],
		];
	}//end placedCases()

	/**
	 * Only a booking whose lifecycle is cancelled is cancelled; no lifecycle reads as received.
	 *
	 * @return void
	 */
	public function testIsCancelledOnlyForACancelledBooking(): void {
		$this->assertTrue(condition: $this->facts->isCancelled(booking: ['lifecycle' => 'cancelled']));
		$this->assertFalse(condition: $this->facts->isCancelled(booking: ['lifecycle' => 'confirmed']));
		$this->assertFalse(condition: $this->facts->isCancelled(booking: []));
	}//end testIsCancelledOnlyForACancelledBooking()

	/**
	 * Placed enrolments are counted loose or per booking; unplaced ones are left out.
	 *
	 * @return void
	 */
	public function testPlacedEnrolmentsCountsLooseAndPerBooking(): void {
		$enrolments = [
			['lifecycle' => 'active'],
			['lifecycle' => 'pending', 'bookingRef' => 'b1'],
			['lifecycle' => 'completed', 'bookingRef' => 'b1'],
			['lifecycle' => 'active', 'bookingRef' => 'b2'],
			['lifecycle' => 'cancelled', 'bookingRef' => 'b2'],
			['lifecycle' => 'withdrawn'],
		];

		$this->assertSame(expected: [1, ['b1' => 2, 'b2' => 1]], actual: $this->facts->placedEnrolments(enrolments: $enrolments));
		$this->assertSame(expected: [0, []], actual: $this->facts->placedEnrolments(enrolments: []));
	}//end testPlacedEnrolmentsCountsLooseAndPerBooking()

	/**
	 * A booking counts for its places or its enrolments, whichever is more, and a cancelled one counts for none.
	 *
	 * @return void
	 */
	public function testParticipantsTakesTheLargerOfBookingPlacesAndEnrolments(): void {
		$bookings = [
			['id' => 'b1', 'participantCount' => 5],
			['id' => 'b2', 'participantCount' => 1],
			['id' => 'b3', 'participantCount' => 9, 'lifecycle' => 'cancelled'],
		];
		$enrolments = [
			['lifecycle' => 'active', 'bookingRef' => 'b1'],
			['lifecycle' => 'active', 'bookingRef' => 'b2'],
			['lifecycle' => 'active', 'bookingRef' => 'b2'],
			['lifecycle' => 'active', 'bookingRef' => 'b2'],
			['lifecycle' => 'active'],
		];

		// Loose 1, b1 max(5, 1) = 5, b2 max(1, 3) = 3, b3 cancelled = 0.
		$this->assertSame(expected: 9, actual: $this->facts->participants(bookings: $bookings, enrolments: $enrolments));
	}//end testParticipantsTakesTheLargerOfBookingPlacesAndEnrolments()

	/**
	 * Enrolments on a booking that is not on this day still hold their places.
	 *
	 * @return void
	 */
	public function testParticipantsKeepsPlacesOfEnrolmentsOnAnotherDaysBooking(): void {
		$enrolments = [
			['lifecycle' => 'active', 'bookingRef' => 'elsewhere'],
			['lifecycle' => 'pending', 'bookingRef' => 'elsewhere'],
		];

		$this->assertSame(expected: 2, actual: $this->facts->participants(bookings: [], enrolments: $enrolments));
		$this->assertSame(expected: 0, actual: $this->facts->participants(bookings: [], enrolments: []));
	}//end testParticipantsKeepsPlacesOfEnrolmentsOnAnotherDaysBooking()

	/**
	 * A session date is the first ten characters of its start, or null when that is not a date.
	 *
	 * @return void
	 */
	public function testDateOfReadsTheStartOrNull(): void {
		$this->assertSame(expected: '2026-03-14', actual: $this->facts->dateOf(session: ['startsAt' => '2026-03-14T09:30:00+01:00']));
		$this->assertSame(expected: '2026-03-14', actual: $this->facts->dateOf(session: ['startsAt' => '2026-03-14']));
		$this->assertNull(actual: $this->facts->dateOf(session: ['startsAt' => '14-03-2026']));
		$this->assertNull(actual: $this->facts->dateOf(session: ['startsAt' => '']));
		$this->assertNull(actual: $this->facts->dateOf(session: []));
	}//end testDateOfReadsTheStartOrNull()

	/**
	 * The last day is the latest valid session date, whatever the order; none gives null.
	 *
	 * @return void
	 */
	public function testLastDayIsTheLatestValidDate(): void {
		$sessions = [
			['startsAt' => '2026-03-14T09:00:00+01:00'],
			['startsAt' => 'not a date'],
			['startsAt' => '2026-05-02T09:00:00+02:00'],
			['startsAt' => '2026-04-01T09:00:00+02:00'],
		];

		$this->assertSame(expected: '2026-05-02', actual: $this->facts->lastDay(sessions: $sessions));
		$this->assertNull(actual: $this->facts->lastDay(sessions: []));
		$this->assertNull(actual: $this->facts->lastDay(sessions: [['startsAt' => 'nope']]));
	}//end testLastDayIsTheLatestValidDate()

	/**
	 * A result is open while an enrolment is pending or active; no lifecycle reads as pending.
	 *
	 * @return void
	 */
	public function testHasOpenResultsWhileAnEnrolmentIsPendingOrActive(): void {
		$this->assertTrue(condition: $this->facts->hasOpenResults(enrolments: [['lifecycle' => 'completed'], ['lifecycle' => 'active']]));
		$this->assertTrue(condition: $this->facts->hasOpenResults(enrolments: [['lifecycle' => 'pending']]));
		$this->assertTrue(condition: $this->facts->hasOpenResults(enrolments: [[]]));
		$this->assertFalse(condition: $this->facts->hasOpenResults(enrolments: [['lifecycle' => 'completed'], ['lifecycle' => 'cancelled']]));
		$this->assertFalse(condition: $this->facts->hasOpenResults(enrolments: []));
	}//end testHasOpenResultsWhileAnEnrolmentIsPendingOrActive()

	/**
	 * Only go and no-go are decisions.
	 *
	 * @return void
	 */
	public function testDecisionIsGoOrNoGoOnly(): void {
		$this->assertSame(expected: 'go', actual: $this->facts->decision(value: 'go'));
		$this->assertSame(expected: 'no-go', actual: $this->facts->decision(value: 'no-go'));
		$this->assertNull(actual: $this->facts->decision(value: 'maybe'));
		$this->assertNull(actual: $this->facts->decision(value: null));
		$this->assertNull(actual: $this->facts->decision(value: true));
	}//end testDecisionIsGoOrNoGoOnly()

	/**
	 * A count is an int or a string of digits; anything else is null.
	 *
	 * @return void
	 */
	public function testIntOrNullAcceptsIntsAndDigitStrings(): void {
		$this->assertSame(expected: 7, actual: $this->facts->intOrNull(value: 7));
		$this->assertSame(expected: 0, actual: $this->facts->intOrNull(value: 0));
		$this->assertSame(expected: 12, actual: $this->facts->intOrNull(value: '12'));
		$this->assertNull(actual: $this->facts->intOrNull(value: '1.5'));
		$this->assertNull(actual: $this->facts->intOrNull(value: '-3'));
		$this->assertNull(actual: $this->facts->intOrNull(value: ''));
		$this->assertNull(actual: $this->facts->intOrNull(value: 2.0));
		$this->assertNull(actual: $this->facts->intOrNull(value: null));
	}//end testIntOrNullAcceptsIntsAndDigitStrings()
}//end class
