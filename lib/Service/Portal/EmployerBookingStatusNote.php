<?php

/**
 * Learniq EmployerBookingStatusNote
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The line under a booking's status for the employer. The text is Dutch on
 * purpose: it is a readable copy stored on the row, like the others made by
 * EmployerBookingFacts.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

/**
 * Words the line under a booking's status.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
 */
class EmployerBookingStatusNote {

	/**
	 * Constructor.
	 *
	 * @param CourseDayLines $lines The day lines.
	 *
	 * @return void
	 */
	public function __construct(private readonly CourseDayLines $lines) {
	}//end __construct()

	/**
	 * The line under the status.
	 *
	 * @param string               $status  The employer status.
	 * @param array<string, mixed> $booking The booking's state (`lifecycle`), its `counts` (`open` places,
	 *                                      `missing` details, booked `places`) and when it was made (`requestedAt`).
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
	 */
	public function statusNote(string $status, array $booking): ?string {
		$lifecycle = $booking['lifecycle'];
		$counts = $booking['counts'];
		if ($status === 'waiting-for-you') {
			return $this->waitingNote(open: $counts['open'], missing: $counts['missing']);
		}

		if ($lifecycle === 'confirmed' && $counts['places'] === 1) {
			return 'De plek staat vast';
		}

		if ($lifecycle === 'confirmed') {
			return 'De plekken staan vast';
		}

		$requested = $this->lines->date(value: $booking['requestedAt']);
		if ($lifecycle === 'received' && $requested !== null) {
			return 'Bevestiging uiterlijk ' . $this->lines->dayAndDate(day: $this->lines->workingDaysAfter(day: $requested, count: 2));
		}

		if ($lifecycle === 'completed') {
			return 'Afgerond';
		}

		return null;
	}//end statusNote()

	/**
	 * What waits: names first, then birth dates.
	 *
	 * @param int $open    Places without a name.
	 * @param int $missing Participants without a birth date.
	 *
	 * @return string
	 */
	private function waitingNote(int $open, int $missing): string {
		if ($open === 1) {
			return 'Vul de naam van 1 deelnemer in';
		}

		if ($open > 1) {
			return 'Vul de namen van ' . $open . ' deelnemers in';
		}

		if ($missing === 1) {
			return 'Geboortedatum van 1 deelnemer ontbreekt';
		}

		return 'Geboortedatum van ' . $missing . ' deelnemers ontbreekt';
	}//end waitingNote()
}//end class
