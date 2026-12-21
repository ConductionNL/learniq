<?php

/**
 * Pure facts about a lesson: its mark tally, whose it is and its hour.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

/**
 * Pure facts about a lesson: its mark tally, whose it is and its hour.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */
final class LessonFacts {

	/**
	 * The saved marks of one lesson by kind.
	 *
	 * Present counts the pupils who were there (also those who left early),
	 * late those who came late, ill an absence for illness, absent every
	 * other absence.
	 *
	 * @param array<string, array<string, mixed>> $marks The lesson's marks by pupil.
	 *
	 * @return array{marks: int, present: int, late: int, ill: int, absent: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function tally(array $marks): array {
		$tally = ['marks' => 0, 'present' => 0, 'late' => 0, 'ill' => 0, 'absent' => 0];
		foreach ($marks as $mark) {
			$status = (string)($mark['status'] ?? '');
			if ($status === '') {
				continue;
			}

			$tally['marks']++;
			if ($status === 'present' || $status === 'left-early') {
				$tally['present']++;
				continue;
			}

			if ($status === 'late') {
				$tally['late']++;
				continue;
			}

			if (($mark['absenceReasonKind'] ?? null) === 'illness') {
				$tally['ill']++;
				continue;
			}

			$tally['absent']++;
		}//end foreach

		return $tally;
	}//end tally()

	/**
	 * Whether a lesson of the group is the teacher's own.
	 *
	 * @param array<string, mixed> $session The lesson.
	 * @param array<string, mixed> $group   Its group.
	 * @param string               $uid     The teacher.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function isHers(array $session, array $group, string $uid): bool {
		if (($session['substituteTeacherId'] ?? null) === $uid) {
			return true;
		}

		$teachers = (array)($group['subjectTeachers'] ?? []);
		$courseId = (string)($session['courseId'] ?? '');
		if ($courseId === '') {
			$mentorId = ((array)($group['cohort'] ?? []))['mentorId'] ?? null;
			return $teachers === [] || $mentorId === $uid;
		}

		if ($teachers === []) {
			return true;
		}

		return in_array($uid, (array)($teachers[$courseId] ?? []), true);
	}//end isHers()

	/**
	 * The lesson hour, or null when the lesson has none.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function hourOf(array $session): ?int {
		$hour = $session['lessonHour'] ?? null;
		if (is_int($hour) === true && $hour > 0) {
			return $hour;
		}

		if (is_string($hour) === true && ctype_digit($hour) === true && (int)$hour > 0) {
			return (int)$hour;
		}

		return null;
	}//end hourOf()
}//end class
