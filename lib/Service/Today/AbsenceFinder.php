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
		foreach ($lessons as $session) {
			$lesson = [
				'order'  => (string)($session['startsAt'] ?? ''),
				'cohort' => (array)($group['cohort'] ?? []),
				'hour'   => (new LessonFacts())->hourOf(session: $session),
			];
			$marks  = (array)(((array)($group['marks'] ?? []))[self::idOf(row: $session)] ?? []);
			$found  = $this->addMarked(found: $found, marks: $marks, lesson: $lesson);
			$found  = $this->addReported(found: $found, reports: (array)($group['reportRows'] ?? []), lesson: $lesson);
		}

		return $found;
	}//end collect()

	/**
	 * Add the pupils whose register mark for a lesson says they are not there; the first lesson missed stays.
	 *
	 * @param array<string, array<string, mixed>> $found  The pupils found so far, by id.
	 * @param array<string, mixed>                $marks  The lesson's saved marks by pupil.
	 * @param array<string, mixed>                $lesson The lesson: its `order` (start), `cohort` and `hour`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function addMarked(array $found, array $marks, array $lesson): array {
		foreach ($marks as $learnerId => $mark) {
			$status = (string)(((array)$mark)['status'] ?? '');
			if ($status === '' || in_array($status, self::THERE, true) === true || isset($found[$learnerId]) === true) {
				continue;
			}

			$found[$learnerId] = (['mark' => (array)$mark, 'report' => null] + $lesson);
		}

		return $found;
	}//end addMarked()

	/**
	 * Add the pupils an absence report covers for a lesson; a pupil already found keeps her first lesson and gets the report.
	 *
	 * @param array<string, array<string, mixed>> $found   The pupils found so far, by id.
	 * @param array<string, mixed>                $reports The group's absence reports by pupil.
	 * @param array<string, mixed>                $lesson  The lesson: its `order` (start), `cohort` and `hour`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function addReported(array $found, array $reports, array $lesson): array {
		foreach ($reports as $learnerId => $report) {
			$report = (array)$report;
			if ($this->coversHour(report: $report, hour: $lesson['hour']) === false) {
				continue;
			}

			if (isset($found[$learnerId]) === false) {
				$found[$learnerId] = (['mark' => null, 'report' => $report] + $lesson);
				continue;
			}

			$found[$learnerId]['report'] = ($found[$learnerId]['report'] ?? $report);
		}

		return $found;
	}//end addReported()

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
