<?php

/**
 * Learniq Group Day Today
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rows of "Today in my mentor group" on a mentor's Today: the lessons of
 * today of the groups she mentors that she should know about, in order. A
 * lesson is listed when she teaches it herself, when it is cancelled, when it
 * moved to another room or when a substitute teaches it; the other lessons of
 * the group's day are left out. Takes the groups already read
 * (FirstTodayReader), so every state is a unit test.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCP\IL10N;

/**
 * Builds the rows of Today in my mentor group.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */
final class GroupDayToday {
	use RowValues;

	/**
	 * At most this many pupils are named on a filled register's line; with more, the line counts them.
	 *
	 * @var int
	 */
	public const MAX_NAMED = 3;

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
	 * The rows of the groups the reader mentors, first lesson first.
	 *
	 * Each group is `{cohort, sessions, tallies, marks, subjectTeachers}` as
	 * FirstTodayReader::groupsToday() reads it; a group whose cohort does not
	 * name the reader as mentor is left out.
	 *
	 * @param list<array<string, mixed>>          $groups   The groups of today.
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles by user id, for their given names.
	 * @param string                              $uid      The mentor.
	 *
	 * @return array{rows: list<array<string, mixed>>, groupName: string}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function rows(array $groups, array $profiles, string $uid): array {
		$mentored = array_values(
			array_filter(
				$groups,
				static fn (array $group): bool => (((array)($group['cohort'] ?? []))['mentorId'] ?? null) === $uid
			)
		);
		$names    = array_map(static fn (array $group): string => (string)(((array)($group['cohort'] ?? []))['name'] ?? ''), $mentored);
		$several  = count($mentored) > 1;
		$lessons  = [];
		foreach ($mentored as $group) {
			foreach ((array)($group['sessions'] ?? []) as $session) {
				$session = (array)$session;
				$change  = self::changeOf(session: $session, uid: $uid);
				$hers    = self::taughtBy(session: $session, group: $group, uid: $uid);
				if ($hers === false && $change === '') {
					continue;
				}

				$lessons[] = ['session' => $session, 'group' => $group, 'change' => $change, 'hers' => $hers];
			}
		}

		usort(
			$lessons,
			static fn (array $one, array $two): int => strcmp((string)($one['session']['startsAt'] ?? ''), (string)($two['session']['startsAt'] ?? ''))
		);

		$rows = [];
		foreach ($lessons as $lesson) {
			$rows[] = $this->row(lesson: $lesson, profiles: $profiles, several: $several);
		}

		return ['rows' => $rows, 'groupName' => implode(', ', array_filter($names, static fn (string $name): bool => $name !== ''))];
	}//end rows()

	/**
	 * Whether the reader teaches the lesson herself: she covers it, the group's
	 * subject teacher assignments name her for its course, or it has no course
	 * and she is the group's mentor (the mentor hour).
	 *
	 * Unlike My lessons today, a group without subject teacher assignments does
	 * not make every lesson hers: a mentor reads her group's day, not her own.
	 *
	 * @param array<string, mixed> $session The lesson.
	 * @param array<string, mixed> $group   Its group.
	 * @param string               $uid     The reader.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public static function taughtBy(array $session, array $group, string $uid): bool {
		if (($session['substituteTeacherId'] ?? null) === $uid) {
			return true;
		}

		$courseId = (string)($session['courseId'] ?? '');
		if ($courseId === '') {
			return (((array)($group['cohort'] ?? []))['mentorId'] ?? null) === $uid;
		}

		$teachers = (array)($group['subjectTeachers'] ?? []);
		return in_array($uid, (array)($teachers[$courseId] ?? []), true);
	}//end taughtBy()

	/**
	 * What changed about the lesson: `cancelled`, `substitute` (someone other
	 * than the reader stands in), `room` (it moved to another room), or ''.
	 *
	 * @param array<string, mixed> $session The lesson.
	 * @param string               $uid     The reader.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public static function changeOf(array $session, string $uid): string {
		if (($session['lifecycle'] ?? null) === 'cancelled') {
			return 'cancelled';
		}

		$substitute = (string)($session['substituteTeacherId'] ?? '');
		if ($substitute !== '' && $substitute !== $uid) {
			return 'substitute';
		}

		if (trim((string)($session['movedFromRoom'] ?? '')) !== '' || ($session['changeReasonKind'] ?? null) === 'room-unavailable') {
			return 'room';
		}

		return '';
	}//end changeOf()

	/**
	 * One lesson's row.
	 *
	 * @param array<string, mixed>                $lesson   The lesson: `{session, group, change, hers}`.
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles.
	 * @param bool                                $several  Whether the reader mentors more than one group.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $lesson, array $profiles, bool $several): array {
		$session = $lesson['session'];
		$group   = $lesson['group'];
		$change  = $lesson['change'];
		$cohort  = (array)($group['cohort'] ?? []);
		$id      = self::idOf(row: $session);
		$hour    = LessonsToday::hourOf(session: $session);
		$title   = $this->titleOf(lesson: $lesson, cohort: $cohort, several: $several);

		$marks  = (array)(((array)($group['marks'] ?? []))[$id] ?? []);
		$pupils = count((array)($cohort['learnerIds'] ?? []));
		$label  = '';
		if ($hour !== null) {
			$label = $this->l10n->t('Lesson hour %1$s', [$hour]);
		}

		return [
			'id'         => $id,
			'hour'       => (string)($hour ?? ''),
			'hourLabel'  => $label,
			'title'      => $title,
			'line'       => $this->lineOf(session: $session, change: $change, marks: $marks, profiles: $profiles, pupils: $pupils),
			'change'     => $change,
			'stateLabel' => $this->changeLabel(change: $change),
			'hers'       => $lesson['hers'],
			'cohortId'   => self::idOf(row: $cohort),
		];
	}//end row()

	/**
	 * The lesson's title: its subject, with the room when it moved, "with you" when the reader teaches it,
	 * and the group's name when the reader mentors several groups.
	 *
	 * @param array<string, mixed> $lesson The lesson: `{session, group, change, hers}`.
	 * @param array<string, mixed> $cohort The group's cohort.
	 * @param bool                 $several Whether the reader mentors more than one group.
	 *
	 * @return string
	 */
	private function titleOf(array $lesson, array $cohort, bool $several): string {
		$session = $lesson['session'];
		$change  = $lesson['change'];
		$subject = trim((string)($session['title'] ?? ''));
		$room    = trim((string)($session['location'] ?? ''));

		$title = $subject;
		if ($change === 'room' && $room !== '') {
			$title = $this->l10n->t('%1$s in %2$s', [$subject, $room]);
		} else if ($lesson['hers'] === true && $change !== 'cancelled') {
			$title = $this->l10n->t('%1$s, with you', [$subject]);
		}

		if ($several === true && (string)($cohort['name'] ?? '') !== '') {
			$title .= ' · ' . (string)$cohort['name'];
		}

		return $title;
	}//end titleOf()

	/**
	 * The line under the lesson: why it changed, what its register says, else its room and the group's size.
	 *
	 * @param array<string, mixed>                $session  The lesson.
	 * @param string                              $change   What changed.
	 * @param array<string, array<string, mixed>> $marks    The lesson's saved marks by pupil.
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles.
	 * @param int                                 $pupils   The group's size.
	 *
	 * @return string
	 */
	private function lineOf(array $session, string $change, array $marks, array $profiles, int $pupils): string {
		$reason = trim((string)($session['changeReason'] ?? ''));
		if ($change === 'cancelled') {
			if ($reason !== '') {
				return $reason;
			}

			return $this->l10n->t('This lesson does not take place');
		}

		if ($change === 'room') {
			$from = trim((string)($session['movedFromRoom'] ?? ''));
			if ($from !== '') {
				return $this->l10n->t('Not in %1$s', [$from]);
			}

			return $reason;
		}

		if ($change === 'substitute' && $reason !== '') {
			return $reason;
		}

		$register = $this->registerLine(marks: $marks, profiles: $profiles);
		if ($register !== '') {
			return $register;
		}

		$parts = [trim((string)($session['location'] ?? ''))];
		if ($pupils > 0) {
			$parts[] = $this->l10n->n('%n pupil', '%n pupils', $pupils);
		}

		return implode(' · ', array_values(array_filter($parts, static fn (string $part): bool => $part !== '')));
	}//end lineOf()

	/**
	 * A filled register's line: the pupils present, then who was ill, late or
	 * absent by given name ("25 present, Daan ill, Yusuf 12 minutes late").
	 * With more than MAX_NAMED such pupils the line counts them instead. ''
	 * when the register has no marks.
	 *
	 * @param array<string, array<string, mixed>> $marks    The lesson's saved marks by pupil.
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function registerLine(array $marks, array $profiles): string {
		$tally = LessonsToday::tally(marks: $marks);
		if ($tally['marks'] === 0) {
			return '';
		}

		$named = [];
		foreach ($marks as $learnerId => $mark) {
			$mark   = (array)$mark;
			$status = (string)($mark['status'] ?? '');
			if ($status === '' || $status === 'present' || $status === 'left-early') {
				continue;
			}

			$named[] = $this->markText(mark: $mark, name: self::givenName(learnerId: (string)$learnerId, mark: $mark, profiles: $profiles));
		}

		$parts = [$this->l10n->t('%1$s present', [$tally['present']])];
		if (count($named) <= self::MAX_NAMED) {
			sort($named);
			return implode(', ', array_merge($parts, $named));
		}

		$counted = [
			'ill' => $this->l10n->t('%1$s ill', [$tally['ill']]),
			'late' => $this->l10n->t('%1$s late', [$tally['late']]),
			'absent' => $this->l10n->t('%1$s absent', [$tally['absent']]),
		];
		foreach ($counted as $kind => $text) {
			if ($tally[$kind] > 0) {
				$parts[] = $text;
			}
		}

		return implode(', ', $parts);
	}//end registerLine()

	/**
	 * One pupil's mark in words: "Daan ill", "Yusuf 12 minutes late", "Lucas absent".
	 *
	 * @param array<string, mixed> $mark The mark.
	 * @param string               $name The pupil's given name.
	 *
	 * @return string
	 */
	private function markText(array $mark, string $name): string {
		if (($mark['status'] ?? null) === 'late') {
			$minutes = (int)($mark['lateMinutes'] ?? 0);
			if ($minutes > 0) {
				return $this->l10n->n('%1$s %n minute late', '%1$s %n minutes late', $minutes, [$name]);
			}

			return $this->l10n->t('%1$s late', [$name]);
		}

		if (($mark['absenceReasonKind'] ?? null) === 'illness') {
			return $this->l10n->t('%1$s ill', [$name]);
		}

		return $this->l10n->t('%1$s absent', [$name]);
	}//end markText()

	/**
	 * A pupil's given name from her profile, else her user id.
	 *
	 * @param string                              $learnerId The pupil's user id (the marks' key).
	 * @param array<string, mixed>                $mark      Her mark, whose learnerId wins over the key.
	 * @param array<string, array<string, mixed>> $profiles  The pupils' profiles.
	 *
	 * @return string
	 */
	private static function givenName(string $learnerId, array $mark, array $profiles): string {
		$uid     = (string)($mark['learnerId'] ?? $learnerId);
		$profile = (array)($profiles[$uid] ?? []);
		$given   = trim((string)($profile['givenName'] ?? ''));

		if ($given !== '') {
			return $given;
		}

		return $uid;
	}//end givenName()

	/**
	 * The pill of a change.
	 *
	 * @param string $change The change.
	 *
	 * @return string
	 */
	private function changeLabel(string $change): string {
		return match ($change) {
			'cancelled' => $this->l10n->t('Cancelled'),
			'substitute' => $this->l10n->t('Substitute'),
			'room' => $this->l10n->t('Other room'),
			default => '',
		};
	}//end changeLabel()
}//end class
