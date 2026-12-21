<?php

/**
 * The rows of Lessons cancelled today on a head's Today (board vaartveld/LqRoleC, "Lesuitval vandaag").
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCP\IL10N;

/**
 * Builds the rows of Lessons cancelled today: one row per teacher whose lessons of today are cancelled.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
 */
final class LessonsDroppedToday {

	/**
	 * The most rows the card lists.
	 */
	public const LIMIT = 5;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The cancelled lessons of today, one row per teacher, the teacher with the most lesson hours on top.
	 *
	 * A lesson is cancelled when its lifecycle is `cancelled`. Its teacher is the group's subject teacher
	 * of the lesson's course, else the group's mentor (a mentor hour has no course). A row is titled with
	 * the teacher and what she teaches ("Rachid El Idrissi, Lichamelijke opvoeding"); its line is why and
	 * for which groups ("Afwezig. Vervalt voor H4b, H5a en V4c."); its trailing value counts the lesson
	 * hours ("4 lesuren"). At most LIMIT rows; `hours` and `teachers` count them all.
	 *
	 * @param list<array<string, mixed>>          $groups Today's groups with their lessons (cancelled ones included)
	 *                                                    and `subjectTeachers` (courseId => uids).
	 * @param array<string, array<string, mixed>> $staff  The staff rows by user id.
	 *
	 * @return array{rows: list<array<string, string|int>>, hours: int, teachers: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
	 */
	public function rows(array $groups, array $staff): array {
		$byTeacher = $this->droppedByTeacher(groups: $groups);
		$hours     = (int)array_sum(array_column($byTeacher, 'hours'));

		$rows = [];
		foreach ($byTeacher as $uid => $dropped) {
			$rows[] = [
				'id'    => (string)$uid,
				'title' => $this->titleOf(uid: (string)$uid, subjects: $dropped['subjects'], staff: $staff),
				'line'  => $this->lineOf(reasons: $dropped['reasons'], groups: $dropped['groups']),
				'hours' => $this->l10n->n('%n lesson hour', '%n lesson hours', $dropped['hours']),
				'count' => $dropped['hours'],
			];
		}

		usort(
			$rows,
			static fn (array $left, array $right): int => [$right['count'], $left['title']] <=> [$left['count'], $right['title']]
		);

		return ['rows' => array_slice($rows, 0, self::LIMIT), 'hours' => $hours, 'teachers' => count($rows)];
	}//end rows()

	/**
	 * Today's cancelled lessons per teacher: how many, and which subjects, groups and reasons.
	 *
	 * @param list<array<string, mixed>> $groups Today's groups with their lessons.
	 *
	 * @return array<string, array{hours: int, subjects: list<string>, groups: list<string>, reasons: list<string>}>
	 */
	private function droppedByTeacher(array $groups): array {
		$byTeacher = [];
		foreach ($groups as $group) {
			$cohort = (array)($group['cohort'] ?? []);
			foreach ((array)($group['sessions'] ?? []) as $session) {
				$session = (array)$session;
				if (($session['lifecycle'] ?? null) !== 'cancelled') {
					continue;
				}

				$uid = self::teacherOf(session: $session, group: $group);
				if (isset($byTeacher[$uid]) === false) {
					$byTeacher[$uid] = ['hours' => 0, 'subjects' => [], 'groups' => [], 'reasons' => []];
				}

				$byTeacher[$uid]['hours']++;
				self::addOnce(list: $byTeacher[$uid]['subjects'], value: trim((string)($session['title'] ?? '')));
				self::addOnce(list: $byTeacher[$uid]['groups'], value: trim((string)($cohort['name'] ?? '')));
				self::addOnce(list: $byTeacher[$uid]['reasons'], value: $this->reasonOf(session: $session));
			}
		}

		return $byTeacher;
	}//end droppedByTeacher()

	/**
	 * Who teaches a lesson: the group's subject teacher of its course, else the group's mentor, else ''.
	 *
	 * @param array<string, mixed> $session The lesson.
	 * @param array<string, mixed> $group   Its group, with `subjectTeachers`.
	 *
	 * @return string
	 */
	private static function teacherOf(array $session, array $group): string {
		$courseId   = (string)($session['courseId'] ?? '');
		$teachers   = (array)(((array)($group['subjectTeachers'] ?? []))[$courseId] ?? []);
		if ($courseId !== '' && $teachers !== []) {
			return (string)reset($teachers);
		}

		return (string)(((array)($group['cohort'] ?? []))['mentorId'] ?? '');
	}//end teacherOf()

	/**
	 * Adds a value to a list once, skipping empty ones.
	 *
	 * @param list<string> $list  The list.
	 * @param string       $value The value.
	 *
	 * @return void
	 */
	private static function addOnce(array &$list, string $value): void {
		if ($value !== '' && in_array($value, $list, true) === false) {
			$list[] = $value;
		}
	}//end addOnce()

	/**
	 * Why a lesson is cancelled, short: "Absent" for an absent teacher, else the reason the timetable gave.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return string
	 */
	private function reasonOf(array $session): string {
		$given = trim((string)($session['changeReason'] ?? ''));

		return match ((string)($session['changeReasonKind'] ?? '')) {
			'teacher-absence'   => $this->l10n->t('Absent'),
			'timetable-change'  => $this->l10n->t('Timetable change'),
			'room-unavailable'  => $this->l10n->t('No room available'),
			default             => rtrim($given, '.'),
		};
	}//end reasonOf()

	/**
	 * The row's title: the teacher's name and what she teaches.
	 *
	 * @param string                              $uid      The teacher, or '' when unknown.
	 * @param list<string>                        $subjects The subjects of her cancelled lessons.
	 * @param array<string, array<string, mixed>> $staff    The staff rows by user id.
	 *
	 * @return string
	 */
	private function titleOf(string $uid, array $subjects, array $staff): string {
		$name = trim((string)($staff[$uid]['name'] ?? ''));
		if ($name === '') {
			$name = $uid;
		}

		if ($name === '') {
			$name = $this->l10n->t('Teacher not known');
		}

		if ($subjects === []) {
			return $name;
		}

		return $this->l10n->t('%1$s, %2$s', [$name, $this->listed(values: $subjects)]);
	}//end titleOf()

	/**
	 * The row's line: why, then for which groups ("Absent. Cancelled for H4b and H5a.").
	 *
	 * @param list<string> $reasons The reasons.
	 * @param list<string> $groups  The groups' names.
	 *
	 * @return string
	 */
	private function lineOf(array $reasons, array $groups): string {
		$parts = [];
		if ($reasons !== []) {
			$parts[] = implode('. ', $reasons) . '.';
		}

		if ($groups !== []) {
			$parts[] = $this->l10n->t('Cancelled for %s.', [$this->listed(values: $groups)]);
		}

		return implode(' ', $parts);
	}//end lineOf()

	/**
	 * Values as one phrase: "A", "A and B", "A, B and C".
	 *
	 * @param list<string> $values The values.
	 *
	 * @return string
	 */
	private function listed(array $values): string {
		if (count($values) < 2) {
			return (string)($values[0] ?? '');
		}

		$last = array_pop($values);
		return $this->l10n->t('%1$s and %2$s', [implode(', ', $values), $last]);
	}//end listed()
}//end class
