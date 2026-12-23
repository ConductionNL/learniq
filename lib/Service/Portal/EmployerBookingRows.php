<?php

/**
 * Learniq Employer Booking Rows
 *
 * The rows an employer's booking writes: the booking of places and the
 * enrolment of a named participant, and whether an edition can be booked.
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
use DateTimeZone;

/**
 * The booking and enrolment rows of PortalEmployerBookings.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */
final class EmployerBookingRows {

	/**
	 * Whether the edition exists, is at the company's location and is still planned.
	 *
	 * @param array<string, mixed>|null $cohort  The edition, or null.
	 * @param array<string, mixed>      $company The company.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function isBookable(?array $cohort, array $company): bool {
		$here = ($cohort !== null && ($cohort['locationId'] ?? null) === ($company['locationId'] ?? ''));
		return ($here === true && ($cohort['lifecycle'] ?? '') === 'planned');
	}//end isBookable()

	/**
	 * The booking row: the places asked, no participants yet, received.
	 *
	 * @param array<string, mixed> $company The company.
	 * @param array<string, mixed> $request `organisationRef`, `cohortId`, `places` and `courseId`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function bookingRow(array $company, array $request): array {
		return [
			'organisationRef' => $request['organisationRef'],
			'cohortId' => $request['cohortId'],
			'courseId' => $request['courseId'],
			'participantCount' => $request['places'],
			'participantRefs' => [],
			'missingDetailsCount' => 0,
			'requestedAt' => self::requestedAt(),
			'requestedByName' => ($company['contactName'] ?? null),
			'lifecycle' => 'received',
			'tenant_id' => ($company['tenant_id'] ?? null),
		];
	}//end bookingRow()

	/**
	 * Now in the booking zone, as an ATOM time.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	private static function requestedAt(): string {
		return (new DateTimeImmutable('now', new DateTimeZone(EmployerBookingFacts::ZONE)))->format(DATE_ATOM);
	}//end requestedAt()

	/**
	 * The participant's enrolment: from HR, not mandatory, on the booking's edition.
	 *
	 * @param array<string, mixed> $booking The booking.
	 * @param array<string, mixed> $job     `organisationRef`, `bookingId`, `learnerRef`, the learner's `ncUserId` and the `cohort`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function enrolmentRow(array $booking, array $job): array {
		return [
			'learnerId' => $job['ncUserId'],
			'learnerRef' => $job['learnerRef'],
			'courseId' => ($booking['courseId'] ?? ($job['cohort']['courseId'] ?? null)),
			'cohortId' => ($booking['cohortId'] ?? null),
			'locationId' => ($job['cohort']['locationId'] ?? null),
			'bookingRef' => $job['bookingId'],
			'organisationRef' => $job['organisationRef'],
			'source' => 'hr',
			'mandatory' => false,
			'requestedAt' => self::requestedAt(),
			'tenant_id' => ($booking['tenant_id'] ?? null),
		];
	}//end enrolmentRow()
}//end class
