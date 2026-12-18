<?php

/**
 * Learniq CourseDayFacts
 *
 * Pure readings of a course day's stored rows: places taken, last session
 * date, open results and the stored decision and count.
 *
 * @category Service
 * @package  OCA\Learniq\Service\CourseDay
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CourseDay;

/**
 * Reads what a course day's bookings, enrolments and sessions say.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
 */
final class CourseDayFacts {
	/**
	 * Enrolment states that hold a place.
	 *
	 * @var list<string>
	 */
	private const PLACED = ['pending', 'active', 'completed'];

	/**
	 * Enrolment states that leave a result or certificate open after the day.
	 *
	 * @var list<string>
	 */
	private const OPEN_RESULT = ['pending', 'active'];

	/**
	 * The places taken: each enrolment once, and each open booking for its
	 * places or for its enrolments, whichever is more.
	 *
	 * @param list<array<string, mixed>> $bookings   The day's company bookings.
	 * @param list<array<string, mixed>> $enrolments The day's enrolments.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function participants(array $bookings, array $enrolments): int {
		[$total, $byBooking] = $this->placedEnrolments(enrolments: $enrolments);
		$unbooked = $byBooking;
		foreach ($bookings as $booking) {
			$id = (string)($booking['id'] ?? '');
			unset($unbooked[$id]);
			if ($this->isCancelled(booking: $booking) === false) {
				$total += max((int)($booking['participantCount'] ?? 0), ($byBooking[$id] ?? 0));
			}
		}

		// Enrolments on a booking that is not on this day still hold their places here.
		return ($total + array_sum($unbooked));
	}//end participants()

	/**
	 * The placed enrolments: how many name no booking, and how many name each booking.
	 *
	 * @param list<array<string, mixed>> $enrolments The day's enrolments.
	 *
	 * @return array{0: int, 1: array<string, int>}
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function placedEnrolments(array $enrolments): array {
		$byBooking = [];
		$loose     = 0;
		foreach (array_filter($enrolments, [$this, 'isPlaced']) as $enrolment) {
			$booking = (string)($enrolment['bookingRef'] ?? '');
			if ($booking === '') {
				$loose++;
				continue;
			}

			$byBooking[$booking] = (($byBooking[$booking] ?? 0) + 1);
		}

		return [$loose, $byBooking];
	}//end placedEnrolments()

	/**
	 * Whether an enrolment holds a place (pending, active or completed).
	 *
	 * @param array<string, mixed> $enrolment The enrolment.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function isPlaced(array $enrolment): bool {
		return in_array((string)($enrolment['lifecycle'] ?? 'pending'), self::PLACED, true);
	}//end isPlaced()

	/**
	 * Whether a booking is cancelled.
	 *
	 * @param array<string, mixed> $booking The booking.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function isCancelled(array $booking): bool {
		return (string)($booking['lifecycle'] ?? 'received') === 'cancelled';
	}//end isCancelled()

	/**
	 * The day's last date from its sessions, or null when it has none.
	 *
	 * @param list<array<string, mixed>> $sessions The day's sessions.
	 *
	 * @return string|null Y-m-d
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function lastDay(array $sessions): ?string {
		$last = null;
		foreach ($sessions as $session) {
			$date = $this->dateOf(session: $session);
			// Any valid date sorts after the empty string, so the first one is taken.
			if ($date !== null && $date > (string)$last) {
				$last = $date;
			}
		}

		return $last;
	}//end lastDay()

	/**
	 * A session's date (Y-m-d), or null when it has no valid start.
	 *
	 * @param array<string, mixed> $session The session.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function dateOf(array $session): ?string {
		$date = substr((string)($session['startsAt'] ?? ''), 0, 10);

		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
			return null;
		}

		return $date;
	}//end dateOf()

	/**
	 * Whether any participant's result or certificate is still open.
	 *
	 * @param list<array<string, mixed>> $enrolments The day's enrolments.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function hasOpenResults(array $enrolments): bool {
		foreach ($enrolments as $enrolment) {
			if (in_array((string)($enrolment['lifecycle'] ?? 'pending'), self::OPEN_RESULT, true) === true) {
				return true;
			}
		}

		return false;
	}//end hasOpenResults()

	/**
	 * A stored decision, or null when undecided.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function decision(mixed $value): ?string {
		if ($value === 'go' || $value === 'no-go') {
			return $value;
		}

		return null;
	}//end decision()

	/**
	 * A stored count, or null when there is none.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function intOrNull(mixed $value): ?int {
		if (is_int($value) === true || (is_string($value) === true && ctype_digit($value) === true)) {
			return (int)$value;
		}

		return null;
	}//end intOrNull()
}//end class
