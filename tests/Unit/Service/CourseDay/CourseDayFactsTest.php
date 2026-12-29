<?php

/**
 * Learniq CourseDayFacts unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CourseDay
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CourseDay;

use OCA\Learniq\Service\CourseDay\CourseDayFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CourseDayFacts.
 */
#[CoversClass(CourseDayFacts::class)]
class CourseDayFactsTest extends TestCase {

	/**
	 * Booked counts win over placed enrolments, cancelled bookings add nothing, and enrolments
	 * on a booking that is not on the day still hold their places.
	 *
	 * @return void
	 */
	public function testParticipantsCountsBookingsLooseAndUnbookedEnrolments(): void {
		$facts = new CourseDayFacts();

		$bookings = [
			['id' => 'b1', 'participantCount' => 5],
			['id' => 'b2', 'participantCount' => 7, 'lifecycle' => 'cancelled'],
			['id' => 'b3', 'participantCount' => 1],
		];

		$enrolments = [
			['bookingRef' => 'b1', 'lifecycle' => 'active'],
			['bookingRef' => 'b1', 'lifecycle' => 'pending'],
			['lifecycle' => 'completed'],
			['bookingRef' => 'b1', 'lifecycle' => 'cancelled'],
			['bookingRef' => 'b9', 'lifecycle' => 'active'],
		];

		$this->assertSame(8, $facts->participants(bookings: $bookings, enrolments: $enrolments));
	}//end testParticipantsCountsBookingsLooseAndUnbookedEnrolments()

	/**
	 * More placed enrolments than the booking announced win over the announced count.
	 *
	 * @return void
	 */
	public function testParticipantsTakesTheLargerOfAnnouncedAndEnrolled(): void {
		$facts = new CourseDayFacts();

		$enrolments = [
			['bookingRef' => 'b1', 'lifecycle' => 'active'],
			['bookingRef' => 'b1', 'lifecycle' => 'active'],
			['bookingRef' => 'b1', 'lifecycle' => 'completed'],
		];

		$this->assertSame(3, $facts->participants(bookings: [['id' => 'b1', 'participantCount' => 1]], enrolments: $enrolments));
		$this->assertSame(0, $facts->participants(bookings: [], enrolments: []));
	}//end testParticipantsTakesTheLargerOfAnnouncedAndEnrolled()

	/**
	 * Placed enrolments split into loose ones and a count per booking; a missing lifecycle counts as pending.
	 *
	 * @return void
	 */
	public function testPlacedEnrolmentsSplitsLooseFromBooked(): void {
		$facts = new CourseDayFacts();

		$result = $facts->placedEnrolments(
			enrolments: [
				['bookingRef' => 'b1'],
				['bookingRef' => 'b1', 'lifecycle' => 'withdrawn'],
				['bookingRef' => '', 'lifecycle' => 'active'],
				['lifecycle' => 'completed'],
				['bookingRef' => 'b2', 'lifecycle' => 'active'],
			]
		);

		$this->assertSame([2, ['b1' => 1, 'b2' => 1]], $result);
	}//end testPlacedEnrolmentsSplitsLooseFromBooked()

	/**
	 * Only pending, active and completed enrolments hold a place.
	 *
	 * @return void
	 */
	public function testIsPlacedOnlyForPendingActiveAndCompleted(): void {
		$facts = new CourseDayFacts();

		$this->assertTrue($facts->isPlaced(enrolment: []));
		$this->assertTrue($facts->isPlaced(enrolment: ['lifecycle' => 'pending']));
		$this->assertTrue($facts->isPlaced(enrolment: ['lifecycle' => 'active']));
		$this->assertTrue($facts->isPlaced(enrolment: ['lifecycle' => 'completed']));
		$this->assertFalse($facts->isPlaced(enrolment: ['lifecycle' => 'withdrawn']));
		$this->assertFalse($facts->isPlaced(enrolment: ['lifecycle' => 'cancelled']));
	}//end testIsPlacedOnlyForPendingActiveAndCompleted()

	/**
	 * A booking is cancelled only by the cancelled lifecycle; the default is received.
	 *
	 * @return void
	 */
	public function testIsCancelledOnlyForTheCancelledLifecycle(): void {
		$facts = new CourseDayFacts();

		$this->assertTrue($facts->isCancelled(booking: ['lifecycle' => 'cancelled']));
		$this->assertFalse($facts->isCancelled(booking: ['lifecycle' => 'confirmed']));
		$this->assertFalse($facts->isCancelled(booking: []));
	}//end testIsCancelledOnlyForTheCancelledLifecycle()

	/**
	 * The last day is the latest valid start date; sessions without one are ignored.
	 *
	 * @return void
	 */
	public function testLastDayIsTheLatestValidStartDate(): void {
		$facts = new CourseDayFacts();

		$sessions = [
			['startsAt' => '2026-03-02T09:00:00'],
			['startsAt' => 'tomorrow'],
			['startsAt' => '2026-05-11T13:30:00'],
			[],
			['startsAt' => '2026-04-30'],
		];

		$this->assertSame('2026-05-11', $facts->lastDay(sessions: $sessions));
		$this->assertNull($facts->lastDay(sessions: [['startsAt' => '']]));
		$this->assertNull($facts->lastDay(sessions: []));
	}//end testLastDayIsTheLatestValidStartDate()

	/**
	 * A date is the first ten characters of the start, and only when they form a calendar-shaped date.
	 *
	 * @return void
	 */
	public function testDateOfReadsOnlyAWellFormedDate(): void {
		$facts = new CourseDayFacts();

		$this->assertSame('2026-12-29', $facts->dateOf(session: ['startsAt' => '2026-12-29T08:00:00+01:00']));
		$this->assertNull($facts->dateOf(session: ['startsAt' => '29-12-2026']));
		$this->assertNull($facts->dateOf(session: ['startsAt' => '2026-12']));
		$this->assertNull($facts->dateOf(session: []));
	}//end testDateOfReadsOnlyAWellFormedDate()

	/**
	 * Results are open while any enrolment is pending or active, and a missing lifecycle counts as pending.
	 *
	 * @return void
	 */
	public function testHasOpenResultsWhileAnEnrolmentIsPendingOrActive(): void {
		$facts = new CourseDayFacts();

		$this->assertTrue($facts->hasOpenResults(enrolments: [['lifecycle' => 'completed'], ['lifecycle' => 'active']]));
		$this->assertTrue($facts->hasOpenResults(enrolments: [[]]));
		$this->assertFalse($facts->hasOpenResults(enrolments: [['lifecycle' => 'completed'], ['lifecycle' => 'withdrawn']]));
		$this->assertFalse($facts->hasOpenResults(enrolments: []));
	}//end testHasOpenResultsWhileAnEnrolmentIsPendingOrActive()

	/**
	 * A decision is go or no-go; anything else is no decision.
	 *
	 * @return void
	 */
	public function testDecisionAcceptsOnlyGoAndNoGo(): void {
		$facts = new CourseDayFacts();

		$this->assertSame('go', $facts->decision(value: 'go'));
		$this->assertSame('no-go', $facts->decision(value: 'no-go'));
		$this->assertNull($facts->decision(value: 'maybe'));
		$this->assertNull($facts->decision(value: true));
		$this->assertNull($facts->decision(value: null));
	}//end testDecisionAcceptsOnlyGoAndNoGo()

	/**
	 * Integers and digit strings become integers; everything else is null.
	 *
	 * @return void
	 */
	public function testIntOrNullAcceptsIntegersAndDigitStrings(): void {
		$facts = new CourseDayFacts();

		$this->assertSame(4, $facts->intOrNull(value: 4));
		$this->assertSame(0, $facts->intOrNull(value: 0));
		$this->assertSame(12, $facts->intOrNull(value: '12'));
		$this->assertNull($facts->intOrNull(value: '-3'));
		$this->assertNull($facts->intOrNull(value: '1.5'));
		$this->assertNull($facts->intOrNull(value: ''));
		$this->assertNull($facts->intOrNull(value: 2.0));
		$this->assertNull($facts->intOrNull(value: null));
	}//end testIntOrNullAcceptsIntegersAndDigitStrings()
}//end class
