<?php

/**
 * Learniq EmployerBookingInput
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads what an employer's booking request carries, and the body that answers it.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use DateTimeImmutable;

/**
 * Pure reads over an employer's booking request.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
 */
class EmployerBookingInput {

	/**
	 * Whether a substitution request lacks the substitute, or names the replaced
	 * participant neither by `enrolmentId` nor by `bookingRef` with `learnerRef`.
	 *
	 * @param array<string, mixed> $body The request.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
	 */
	public function isIncompleteSubstitution(array $body): bool {
		if ($this->text(value: ($body['substituteRef'] ?? null)) === '') {
			return true;
		}

		if ($this->text(value: ($body['enrolmentId'] ?? null)) !== '') {
			return false;
		}

		return $this->text(value: ($body['bookingRef'] ?? null)) === '' || $this->text(value: ($body['learnerRef'] ?? null)) === '';
	}//end isIncompleteSubstitution()

	/**
	 * The form's birth date if it is one, else null with the answer refused
	 * as not a `date`.
	 *
	 * @param PortalAnswers $answers The form's answers.
	 * @param mixed         $value   What the form sent.
	 *
	 * @return string|null `yyyy-mm-dd`.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
	 */
	public function answeredBirthDate(PortalAnswers $answers, mixed $value): ?string {
		$birthDate = $this->birthDate(value: $answers->text(field: 'birthDate', value: $value));
		if ($birthDate === null) {
			$answers->wrongKind(field: 'birthDate', kind: 'date');
		}

		return $birthDate;
	}//end answeredBirthDate()

	/**
	 * A birth date that is a real day between 100 and 14 years ago, or null.
	 *
	 * @param string $value What the form sent.
	 *
	 * @return string|null `yyyy-mm-dd`.
	 */
	private function birthDate(string $value): ?string {
		$parts = [];
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false) {
			return null;
		}

		$date = new DateTimeImmutable($value);
		$today = new DateTimeImmutable('today');
		if ($date > $today->modify('-14 years') || $date < $today->modify('-100 years')) {
			return null;
		}

		return $value;
	}//end birthDate()

	/**
	 * What the employer reads back about a booking.
	 *
	 * @param array<string, mixed> $booking The stored booking.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
	 */
	public function bookingBody(array $booking): array {
		return [
			'bookingRef' => (string)($booking['id'] ?? ($booking['uuid'] ?? '')),
			'participantCount' => ($booking['participantCount'] ?? null),
			'employerStatus' => ($booking['employerStatus'] ?? null),
			'statusNote' => ($booking['statusNote'] ?? null),
		];
	}//end bookingBody()

	/**
	 * A string value, trimmed, or ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
	 */
	public function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()
}//end class
