<?php

/**
 * Finds the pupils missing from a teacher's lessons of today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

/**
 * Finds the pupils missing from a teacher's lessons of today, from register marks and absence reports.
 *
 * @spec exclude Structural helper, the requirement is on AbsentToday.
 */
final class AbsenceFinder {
	use RowValues;

	/**
	 * Marks that say the pupil was there.
	 *
	 * @var list<string>
	 */
	private const THERE = ['present', 'late', 'left-early'];

	/**
	 * Her lessons of a group today that are not cancelled, in order of start.
	 *
	 * @param array<string, mixed> $group The group.
	 * @param string               $uid   The teacher.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
	 */
	public function lessonsOf(array $group, string $uid): array {
		$lessons = [];
		foreach ((array)($group['sessions'] ?? []) as $session) {
			$session = (array)$session;
			if (($session['lifecycle'] ?? '') !== 'cancelled' && (new LessonFacts())->isHers(session: $session, group: $group, uid: $uid) === true) {
				$lessons[] = $session;
			}
		}

		usort(
			$lessons,
			static fn (array $one, array $two): int => strcmp((string)($one['startsAt'] ?? ''), (string)($two['startsAt'] ?? ''))
		);

		return $lessons;
	}//end lessonsOf()

	/**
	 * Add the pupils missed in the lessons of a group: first by a register mark, then by a report.
	 *
	 * @param array<string, array<string, mixed>> $found   The pupils found so far, by id.
	 * @param array<string, mixed>                $group   The group.
	 * @param list<array<string, mixed>>          $lessons Her lessons of the group.
	 *
	 * @return array<string, array<string, mixed>> The pupils found, by id.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
	 */
	public function collect(array $found, array $group, array $lessons): array {
		$cohort = (array)($group['cohort'] ?? []);
		foreach ($lessons as $session) {
			$order     = (string)($session['startsAt'] ?? '');
			$sessionId = self::idOf(row: $session);
			$hour      = (new LessonFacts())->hourOf(session: $session);
			foreach ((array)(((array)($group['marks'] ?? []))[$sessionId] ?? []) as $learnerId => $mark) {
				$status = (string)(((array)$mark)['status'] ?? '');
				if ($status === '' || in_array($status, self::THERE, true) === true || isset($found[$learnerId]) === true) {
					continue;
				}

				$found[$learnerId] = ['order' => $order, 'cohort' => $cohort, 'mark' => (array)$mark, 'hour' => $hour, 'report' => null];
			}

			foreach ((array)($group['reportRows'] ?? []) as $learnerId => $report) {
				$report = (array)$report;
				if ($this->coversHour(report: $report, hour: $hour) === false) {
					continue;
				}

				if (isset($found[$learnerId]) === false) {
					$found[$learnerId] = ['order' => $order, 'cohort' => $cohort, 'mark' => null, 'hour' => $hour, 'report' => $report];
					continue;
				}

				$found[$learnerId]['report'] = ($found[$learnerId]['report'] ?? $report);
			}
		}

		return $found;
	}//end collect()

	/**
	 * Whether a report covers a lesson hour: a report without hours covers the whole day.
	 *
	 * @param array<string, mixed> $report The report.
	 * @param int|null             $hour   The lesson hour, or null.
	 *
	 * @return bool
	 */
	private function coversHour(array $report, ?int $hour): bool {
		$from = $report['fromLessonHour'] ?? null;
		if (is_numeric($from) === false || $hour === null) {
			return true;
		}

		$to = $report['toLessonHour'] ?? null;
		if (is_numeric($to) === false) {
			$to = $from;
		}

		return $hour >= (int)$from && $hour <= (int)$to;
	}//end coversHour()
}//end class
