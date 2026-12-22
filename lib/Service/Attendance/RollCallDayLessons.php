<?php

/**
 * Learniq Roll Call Day Lessons
 *
 * Which read lessons fall on a day: the read asks a window around the day and
 * the day itself is decided here, in the caller's time zone, so a lesson is
 * never matched on the wrong side of midnight.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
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
 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The window a day's lessons are read in, and one group's lessons of the day out of the read rows.
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
 */
final class RollCallDayLessons {
	use RollCallRows;

	/**
	 * The startsAt window asked around a day: a day before to two days after.
	 *
	 * @param string       $date The day, `Y-m-d`.
	 * @param DateTimeZone $zone The caller's time zone.
	 *
	 * @return array{gte: string, lte: string}
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
	 */
	public function window(string $date, DateTimeZone $zone): array {
		$start = new DateTimeImmutable($date . 'T00:00:00', $zone);

		return [
			'gte' => $start->modify('-1 day')->format(DATE_ATOM),
			'lte' => $start->modify('+2 days')->format(DATE_ATOM),
		];
	}//end window()

	/**
	 * One group's lessons of the day out of read rows, by start, the cancelled ones too.
	 *
	 * @param array<int, array<string, mixed>> $rows     The read lessons.
	 * @param string                           $cohortId The group.
	 * @param string                           $date     The day, `Y-m-d`.
	 * @param DateTimeZone                     $zone     The caller's time zone.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
	 */
	public function ofGroup(array $rows, string $cohortId, string $date, DateTimeZone $zone): array {
		$sessions = array_filter(
			$rows,
			fn (array $row): bool => ($row['cohortId'] ?? null) === $cohortId
				&& $this->moment(value: ($row['startsAt'] ?? null))?->setTimezone($zone)->format('Y-m-d') === $date
		);
		usort($sessions, fn (array $left, array $right): int => ($this->startOf(row: $left) <=> $this->startOf(row: $right)));

		return $sessions;
	}//end ofGroup()

	/**
	 * The start of a lesson as a Unix time, 0 when unknown.
	 *
	 * @param array<string, mixed> $row The lesson.
	 *
	 * @return int
	 */
	private function startOf(array $row): int {
		return ($this->moment(value: ($row['startsAt'] ?? null))?->getTimestamp() ?? 0);
	}//end startOf()
}//end class
