<?php

/**
 * Learniq EmployerBookingRefusals unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\EmployerBookingProjection;
use OCA\Learniq\Service\Portal\EmployerBookingRefusals;
use OCA\Learniq\Service\Portal\PortalOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Why a booking cannot take, swap or lose a participant: the answers an employer gets back.
 */
#[CoversClass(EmployerBookingRefusals::class)]
#[UsesClass(PortalOutcome::class)]
class EmployerBookingRefusalsTest extends TestCase {

	/**
	 * The projection double.
	 *
	 * @var EmployerBookingProjection&MockObject
	 */
	private EmployerBookingProjection&MockObject $projection;

	/**
	 * Build the double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->projection = $this->createMock(originalClassName: EmployerBookingProjection::class);
	}//end setUp()

	/**
	 * The refusals under test.
	 *
	 * @return EmployerBookingRefusals
	 */
	private function refusals(): EmployerBookingRefusals {
		return new EmployerBookingRefusals(projection: $this->projection);
	}//end refusals()

	/**
	 * Both refs given in the request are used as they are, with no row read.
	 *
	 * @return void
	 */
	public function testGivenRefsAreUsedWithoutReadingARow(): void {
		$this->projection->expects($this->never())->method('one');

		$refs = $this->refusals()->substitutionRefs(
			organisationRef: 'org-1',
			body: ['bookingRef' => ' b-1 ', 'learnerRef' => 'l-1']
		);

		$this->assertSame(expected: ['b-1', 'l-1'], actual: $refs);
	}//end testGivenRefsAreUsedWithoutReadingARow()

	/**
	 * An enrolment of her own company supplies the refs.
	 *
	 * @return void
	 */
	public function testAnEnrolmentOfHerCompanySuppliesTheRefs(): void {
		$this->projection->method('one')->willReturn(
			['organisationRef' => 'org-1', 'bookingRef' => 'b-2', 'learnerRef' => 'l-2']
		);

		$refs = $this->refusals()->substitutionRefs(organisationRef: 'org-1', body: ['enrolmentId' => 'e-1']);

		$this->assertSame(expected: ['b-2', 'l-2'], actual: $refs);
	}//end testAnEnrolmentOfHerCompanySuppliesTheRefs()

	/**
	 * An enrolment that is missing, or belongs to another company, is not found.
	 *
	 * @return void
	 */
	public function testAnEnrolmentOfAnotherCompanyIsNotFound(): void {
		$this->projection->method('one')->willReturnOnConsecutiveCalls(
			null,
			['organisationRef' => 'org-2', 'bookingRef' => 'b-2', 'learnerRef' => 'l-2']
		);

		foreach ([1, 2] as $attempt) {
			$outcome = $this->refusals()->substitutionRefs(organisationRef: 'org-1', body: ['enrolmentId' => 'e-1']);

			$this->assertInstanceOf(expected: PortalOutcome::class, actual: $outcome);
			$this->assertSame(expected: 404, actual: $outcome->status);
			$this->assertSame(expected: 'not-yours', actual: $outcome->reason);
		}
	}//end testAnEnrolmentOfAnotherCompanyIsNotFound()

	/**
	 * Her own enrolment that names no booking or participant is not on a booking.
	 *
	 * @return void
	 */
	public function testAnEnrolmentWithoutABookingIsNotOnABooking(): void {
		$this->projection->method('one')->willReturn(['organisationRef' => 'org-1', 'bookingRef' => '', 'learnerRef' => 'l-2']);

		$outcome = $this->refusals()->substitutionRefs(organisationRef: 'org-1', body: ['enrolmentId' => 'e-1']);

		$this->assertInstanceOf(expected: PortalOutcome::class, actual: $outcome);
		$this->assertSame(expected: 'not-on-booking', actual: $outcome->reason);
	}//end testAnEnrolmentWithoutABookingIsNotOnABooking()

	/**
	 * A booking that is no longer open refuses both a substitution and a place.
	 *
	 * @return void
	 */
	public function testAClosedBookingRefusesBoth(): void {
		$booking = ['id' => 'b-1', 'lifecycle' => 'cancelled', 'participantCount' => 5];
		$now     = new DateTimeImmutable('2026-12-01 09:00:00');

		$swap  = $this->refusals()->substitutionRefusal(booking: $booking, refs: ['learner' => 'l-1', 'substitute' => 'l-2'], now: $now);
		$place = $this->refusals()->placeRefusal(booking: $booking, learnerRef: 'l-2');

		$this->assertSame(expected: 'booking-closed', actual: $swap->reason);
		$this->assertSame(expected: 409, actual: $swap->status);
		$this->assertSame(expected: 'booking-closed', actual: $place->reason);
	}//end testAClosedBookingRefusesBoth()

	/**
	 * A colleague who already has a place, or a replaced person who has none, stops the swap.
	 *
	 * @return void
	 */
	public function testASubstituteAlreadyOnTheBookingOrAnAbsentLearnerStopsTheSwap(): void {
		$this->projection->method('many')->willReturn(
			[
				['learnerRef' => 'l-1', 'lifecycle' => 'confirmed'],
				['learnerRef' => 'l-3', 'lifecycle' => 'confirmed'],
				['learnerRef' => 'l-9', 'lifecycle' => 'withdrawn'],
			]
		);
		$booking = ['id' => 'b-1', 'lifecycle' => 'confirmed'];
		$now     = new DateTimeImmutable('2026-12-01 09:00:00');

		$taken = $this->refusals()->substitutionRefusal(booking: $booking, refs: ['learner' => 'l-1', 'substitute' => 'l-3'], now: $now);
		$gone  = $this->refusals()->substitutionRefusal(booking: $booking, refs: ['learner' => 'l-8', 'substitute' => 'l-4'], now: $now);
		$left  = $this->refusals()->substitutionRefusal(booking: $booking, refs: ['learner' => 'l-9', 'substitute' => 'l-4'], now: $now);

		$this->assertSame(expected: 'already-on-booking', actual: $taken->reason);
		$this->assertSame(expected: 'not-on-booking', actual: $gone->reason);
		$this->assertSame(expected: 'not-on-booking', actual: $left->reason, message: 'a withdrawn enrolment is not a place');
	}//end testASubstituteAlreadyOnTheBookingOrAnAbsentLearnerStopsTheSwap()

	/**
	 * After the cohort's deadline a swap is refused as too late; before it, the replaced enrolment comes back.
	 *
	 * @return void
	 */
	public function testTheDeadlineDecidesBetweenTooLateAndTheReplacedEnrolment(): void {
		$replaced = ['learnerRef' => 'l-1', 'lifecycle' => 'confirmed'];
		$this->projection->method('many')->willReturn([$replaced]);
		$this->projection->method('one')->willReturn(['substituteUntil' => '2026-12-01T12:00:00+01:00']);
		$booking = ['id' => 'b-1', 'lifecycle' => 'received', 'cohortId' => 'c-1'];
		$refs    = ['learner' => 'l-1', 'substitute' => 'l-2'];

		$late   = $this->refusals()->substitutionRefusal(booking: $booking, refs: $refs, now: new DateTimeImmutable('2026-12-01T13:00:00+01:00'));
		$inTime = $this->refusals()->substitutionRefusal(booking: $booking, refs: $refs, now: new DateTimeImmutable('2026-12-01T11:00:00+01:00'));

		$this->assertInstanceOf(expected: PortalOutcome::class, actual: $late);
		$this->assertSame(expected: 'too-late', actual: $late->reason);
		$this->assertSame(expected: 409, actual: $late->status);
		$this->assertSame(expected: $replaced, actual: $inTime);
	}//end testTheDeadlineDecidesBetweenTooLateAndTheReplacedEnrolment()

	/**
	 * A place is refused when the person already has one, and when every place is taken.
	 *
	 * @return void
	 */
	public function testAPlaceIsRefusedForAnExistingParticipantAndWhenFull(): void {
		$this->projection->method('many')->willReturn(
			[
				['learnerRef' => 'l-1', 'lifecycle' => 'confirmed'],
				['learnerRef' => 'l-2', 'lifecycle' => 'received'],
				['learnerRef' => 'l-3', 'lifecycle' => 'withdrawn'],
			]
		);

		$already = $this->refusals()->placeRefusal(booking: ['id' => 'b-1', 'participantCount' => 5], learnerRef: 'l-2');
		$full    = $this->refusals()->placeRefusal(booking: ['id' => 'b-1', 'participantCount' => 2], learnerRef: 'l-9');
		$open    = $this->refusals()->placeRefusal(booking: ['id' => 'b-1', 'participantCount' => 3], learnerRef: 'l-9');

		$this->assertSame(expected: 'already-on-booking', actual: $already->reason);
		$this->assertSame(expected: 'no-place-left', actual: $full->reason);
		$this->assertNull(actual: $open, message: 'the withdrawn enrolment frees its place');
	}//end testAPlaceIsRefusedForAnExistingParticipantAndWhenFull()
}//end class
