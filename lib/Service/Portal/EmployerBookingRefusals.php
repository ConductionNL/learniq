<?php

/**
 * Learniq EmployerBookingRefusals
 *
 * What an employer does in the portal: book places on an edition, name a
 * participant for a place, and supply a participant's missing birth date.
 * The company is always the one portaliq resolved from her account's claim
 * (`organisationRef`), never a value the form sent, and every row she names
 * must belong to that company (employer-portal-audience).
 *
 * WHY TWO STEPS TO BOOK. Portaliq's forms have no multi-select, and the
 * board asks for the number of places first ("De namen vult u in de volgende
 * stap in"). So a booking is made for a number of places, and each place gets
 * its participant afterwards, one at a time. A place without a name keeps the
 * booking on "Wacht op u".
 *
 * WHY THE BIRTH DATE IS WRITE-ONLY. The exam institution needs it; the
 * employer supplies it, and never reads it back. Her collections project only
 * whether it is missing (`detailsStatus`), not the date.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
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

namespace OCA\Learniq\Service\Portal;

use DateTimeImmutable;

/**
 * Says why a booking cannot take, swap or lose a participant.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */
class EmployerBookingRefusals {

	/**
	 * Constructor.
	 *
	 * @param EmployerBookingProjection $projection Reads the rows.
	 * @param EmployerBookingInput      $input      Reads the request values.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function __construct(
		private readonly EmployerBookingProjection $projection,
		private readonly EmployerBookingInput $input = new EmployerBookingInput(),
	) {
	}//end __construct()

	/**
	 * The booking and the replaced participant a substitution names: given
	 * as `bookingRef` and `learnerRef`, or read from her own company's
	 * enrolment the row action stamps as `enrolmentId`.
	 *
	 * @param string               $organisationRef The company, from the claim.
	 * @param array<string, mixed> $body            The request.
	 *
	 * @return PortalOutcome|array{0: string, 1: string} The refusal, or the booking id and the replaced participant.
	 *
	 * @spec openspec/changes/archive/2026-11-24-employer-substitutes-a-colleague/tasks.md#T4
	 */
	public function substitutionRefs(string $organisationRef, array $body): PortalOutcome|array {
		$bookingId = $this->input->text(value: ($body['bookingRef'] ?? null));
		$learnerRef = $this->input->text(value: ($body['learnerRef'] ?? null));
		if ($bookingId !== '' && $learnerRef !== '') {
			return [$bookingId, $learnerRef];
		}

		$enrolment = $this->projection->one(schema: 'enrolment', id: $this->input->text(value: ($body['enrolmentId'] ?? null)));
		if ($enrolment === null || ($enrolment['organisationRef'] ?? null) !== $organisationRef) {
			return new PortalOutcome(status: 404, body: ['error' => 'not_found'], reason: 'not-yours');
		}

		$bookingId = (string)($enrolment['bookingRef'] ?? '');
		$learnerRef = (string)($enrolment['learnerRef'] ?? '');
		if ($bookingId === '' || $learnerRef === '') {
			return new PortalOutcome(status: 404, body: ['error' => 'not_on_booking'], reason: 'not-on-booking');
		}

		return [$bookingId, $learnerRef];
	}//end substitutionRefs()

	/**
	 * Why a substitution cannot go ahead, or the enrolment it replaces.
	 *
	 * @param array<string, mixed>  $booking The booking.
	 * @param array<string, string> $refs    `learner`, the participant to replace, and `substitute`, the colleague sent instead.
	 * @param DateTimeImmutable     $now     The moment the deadline is read against.
	 *
	 * @return PortalOutcome|array<string, mixed> The refusal, or the replaced enrolment.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function substitutionRefusal(array $booking, array $refs, DateTimeImmutable $now): PortalOutcome|array {
		if (in_array(($booking['lifecycle'] ?? 'received'), ['received', 'confirmed'], true) === false) {
			return new PortalOutcome(status: 409, body: ['error' => 'booking_closed'], reason: 'booking-closed');
		}

		$replaced = null;
		foreach ($this->projection->many(schema: 'enrolment', filters: ['bookingRef' => (string)($booking['id'] ?? '')]) as $enrolment) {
			if (($enrolment['lifecycle'] ?? '') === 'withdrawn') {
				continue;
			}

			if (($enrolment['learnerRef'] ?? null) === $refs['substitute']) {
				return new PortalOutcome(status: 409, body: ['error' => 'already_on_booking'], reason: 'already-on-booking');
			}

			if (($enrolment['learnerRef'] ?? null) === $refs['learner']) {
				$replaced = $enrolment;
			}
		}

		if ($replaced === null) {
			return new PortalOutcome(status: 404, body: ['error' => 'not_on_booking'], reason: 'not-on-booking');
		}

		$cohort = ($this->projection->one(schema: 'cohort', id: (string)($booking['cohortId'] ?? '')) ?? []);
		$late = (new SubstitutionDeadline())->refusal(
			deadline: (new SubstitutionDeadline())->moment(cohort: $cohort, firstDay: ($booking['firstDay'] ?? null)),
			now: $now
		);
		if ($late !== null) {
			return new PortalOutcome(status: 409, body: ['error' => 'too_late', 'message' => $late], reason: 'too-late');
		}

		return $replaced;
	}//end substitutionRefusal()

	/**
	 * Why a person cannot take a place on this booking, or null when they can.
	 *
	 * @param array<string, mixed> $booking    The booking.
	 * @param string               $learnerRef The person.
	 *
	 * @return PortalOutcome|null
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function placeRefusal(array $booking, string $learnerRef): ?PortalOutcome {
		if (in_array(($booking['lifecycle'] ?? 'received'), ['received', 'confirmed'], true) === false) {
			return new PortalOutcome(status: 409, body: ['error' => 'booking_closed'], reason: 'booking-closed');
		}

		$taken = 0;
		foreach ($this->projection->many(schema: 'enrolment', filters: ['bookingRef' => (string)($booking['id'] ?? '')]) as $enrolment) {
			if (($enrolment['lifecycle'] ?? '') === 'withdrawn') {
				continue;
			}

			if (($enrolment['learnerRef'] ?? null) === $learnerRef) {
				return new PortalOutcome(status: 409, body: ['error' => 'already_on_booking'], reason: 'already-on-booking');
			}

			$taken++;
		}

		if ($taken >= (int)($booking['participantCount'] ?? 0)) {
			return new PortalOutcome(status: 409, body: ['error' => 'no_place_left'], reason: 'no-place-left');
		}

		return null;
	}//end placeRefusal()
}//end class
