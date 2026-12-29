<?php

/**
 * Why an employer's booking cannot take, swap or lose a participant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\EmployerBookingProjection;
use OCA\Learniq\Service\Portal\EmployerBookingRefusals;
use OCA\Learniq\Service\Portal\PortalOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Portal\EmployerBookingRefusals::class)]
class EmployerBookingRefusalsTest extends TestCase {

	/**
	 * Refusals over a projection that holds the given rows.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $one  Single rows by schema then id.
	 * @param array<int, array<string, mixed>>                   $many The enrolments of the booking.
	 *
	 * @return EmployerBookingRefusals
	 */
	private function refusals(array $one=[], array $many=[]): EmployerBookingRefusals {
		$projection = $this->createMock(originalClassName: EmployerBookingProjection::class);
		$projection->method('one')->willReturnCallback(
			static fn (string $schema, string $id): ?array => ($one[$schema][$id] ?? null)
		);
		$projection->method('many')->willReturn($many);

		return new EmployerBookingRefusals($projection);
	}//end refusals()

	/**
	 * The reason and status of a refusal.
	 *
	 * @param mixed $outcome The value returned.
	 *
	 * @return array{0: int, 1: ?string}
	 */
	private function reasonOf(mixed $outcome): array {
		$this->assertInstanceOf(PortalOutcome::class, $outcome);

		return [$outcome->status, $outcome->reason];
	}//end reasonOf()

	/**
	 * A substitution that names the booking and the participant needs no lookup.
	 *
	 * @return void
	 */
	public function testSubstitutionRefsCanBeGivenDirectly(): void {
		$refs = $this->refusals()->substitutionRefs('org', ['bookingRef' => ' b1 ', 'learnerRef' => 'l1']);

		$this->assertSame(['b1', 'l1'], $refs);
	}//end testSubstitutionRefsCanBeGivenDirectly()

	/**
	 * Otherwise they are read from the company's own enrolment.
	 *
	 * @return void
	 */
	public function testSubstitutionRefsAreReadFromTheCompanysEnrolment(): void {
		$enrolment = ['organisationRef' => 'org', 'bookingRef' => 'b2', 'learnerRef' => 'l2'];
		$refusals = $this->refusals(one: ['enrolment' => ['e1' => $enrolment]]);

		$this->assertSame(['b2', 'l2'], $refusals->substitutionRefs('org', ['enrolmentId' => 'e1']));
		$this->assertSame([404, 'not-yours'], $this->reasonOf($refusals->substitutionRefs('other', ['enrolmentId' => 'e1'])));
		$this->assertSame([404, 'not-yours'], $this->reasonOf($refusals->substitutionRefs('org', ['enrolmentId' => 'gone'])));
		$this->assertSame([404, 'not-yours'], $this->reasonOf($refusals->substitutionRefs('org', ['bookingRef' => 'b1'])));
	}//end testSubstitutionRefsAreReadFromTheCompanysEnrolment()

	/**
	 * An enrolment without a booking or a participant is not on a booking.
	 *
	 * @return void
	 */
	public function testAnEnrolmentOffTheBookingIsRefused(): void {
		$refusals = $this->refusals(one: ['enrolment' => ['e1' => ['organisationRef' => 'org', 'bookingRef' => '', 'learnerRef' => 'l']]]);

		$this->assertSame([404, 'not-on-booking'], $this->reasonOf($refusals->substitutionRefs('org', ['enrolmentId' => 'e1'])));
	}//end testAnEnrolmentOffTheBookingIsRefused()

	/**
	 * A closed booking takes no substitution and no new place.
	 *
	 * @return void
	 */
	public function testAClosedBookingIsRefused(): void {
		$refusals = $this->refusals();
		$now = new DateTimeImmutable('2026-12-01T10:00:00+01:00');

		$this->assertSame(
			[409, 'booking-closed'],
			$this->reasonOf($refusals->substitutionRefusal(['lifecycle' => 'cancelled'], ['learner' => 'a', 'substitute' => 'b'], $now))
		);
		$this->assertSame([409, 'booking-closed'], $this->reasonOf($refusals->placeRefusal(['lifecycle' => 'cancelled'], 'a')));
	}//end testAClosedBookingIsRefused()

	/**
	 * A colleague already on the booking cannot be sent again, and the replaced participant must be on it.
	 *
	 * @return void
	 */
	public function testSubstitutionNeedsTheReplacedAndNotTheSubstituteOnTheBooking(): void {
		$booking = ['id' => 'b1', 'lifecycle' => 'confirmed', 'firstDay' => '2026-12-14'];
		$now = new DateTimeImmutable('2026-12-01T10:00:00+01:00');
		$old = ['id' => 'e-old', 'learnerRef' => 'old', 'lifecycle' => 'confirmed'];
		$new = ['id' => 'e-new', 'learnerRef' => 'new', 'lifecycle' => 'confirmed'];
		$withdrawn = ['id' => 'e-new', 'learnerRef' => 'new', 'lifecycle' => 'withdrawn'];
		$refs = ['learner' => 'old', 'substitute' => 'new'];

		$this->assertSame([409, 'already-on-booking'], $this->reasonOf($this->refusals(many: [$old, $new])->substitutionRefusal($booking, $refs, $now)));
		$other = ['id' => 'e-other', 'learnerRef' => 'other', 'lifecycle' => 'confirmed'];
		$this->assertSame([404, 'not-on-booking'], $this->reasonOf($this->refusals(many: [$other])->substitutionRefusal($booking, $refs, $now)));
		$replaced = $this->refusals(many: [$old, $withdrawn])->substitutionRefusal($booking, $refs, $now);
		$this->assertSame($old, $replaced, 'A withdrawn colleague does not count.');
	}//end testSubstitutionNeedsTheReplacedAndNotTheSubstituteOnTheBooking()

	/**
	 * After the deadline (noon on the last weekday before the first day) the substitution is too late.
	 *
	 * @return void
	 */
	public function testASubstitutionAfterTheDeadlineIsTooLate(): void {
		$booking = ['id' => 'b1', 'lifecycle' => 'received', 'firstDay' => '2026-12-14'];
		$old = ['id' => 'e-old', 'learnerRef' => 'old', 'lifecycle' => 'confirmed'];
		$refs = ['learner' => 'old', 'substitute' => 'new'];
		$refusals = $this->refusals(many: [$old]);

		$late = $refusals->substitutionRefusal($booking, $refs, new DateTimeImmutable('2026-12-11T12:30:00+01:00'));
		$onTime = $refusals->substitutionRefusal($booking, $refs, new DateTimeImmutable('2026-12-11T12:00:00+01:00'));

		$this->assertSame([409, 'too-late'], $this->reasonOf($late));
		$this->assertSame('Vervangen kan tot vrijdag 12:00 uur. Bel de planning.', $late->body['message']);
		$this->assertSame($old, $onTime);
	}//end testASubstitutionAfterTheDeadlineIsTooLate()

	/**
	 * A person is refused when already on the booking, and a place is refused when all are taken.
	 *
	 * @return void
	 */
	public function testAPlaceNeedsAFreePlaceAndANewPerson(): void {
		$booking = ['id' => 'b1', 'lifecycle' => 'received', 'participantCount' => 2];
		$one = ['learnerRef' => 'one', 'lifecycle' => 'confirmed'];
		$two = ['learnerRef' => 'two', 'lifecycle' => 'confirmed'];
		$gone = ['learnerRef' => 'gone', 'lifecycle' => 'withdrawn'];

		$this->assertSame([409, 'already-on-booking'], $this->reasonOf($this->refusals(many: [$one])->placeRefusal($booking, 'one')));
		$this->assertSame([409, 'no-place-left'], $this->reasonOf($this->refusals(many: [$one, $two])->placeRefusal($booking, 'three')));
		$this->assertNull($this->refusals(many: [$one, $gone])->placeRefusal($booking, 'three'));
		$this->assertNull($this->refusals(many: [$one])->placeRefusal($booking, 'gone'));
	}//end testAPlaceNeedsAFreePlaceAndANewPerson()
}//end class
