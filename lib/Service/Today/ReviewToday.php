<?php

/**
 * The rows of Marking on a teacher's Today (board vaartveld/LqToday, "Nakijken").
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use IntlDateFormatter;
use OCP\IL10N;

/**
 * Builds the rows of Marking: per assignment of hers, how much came in and how much she marked.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
 */
final class ReviewToday {
	use RowValues;

	/**
	 * Assignment states that can still hold work to mark.
	 *
	 * @var list<string>
	 */
	private const OPEN_ASSIGNMENTS = ['published', 'closed'];

	/**
	 * Submission states that count as handed in.
	 *
	 * @var list<string>
	 */
	private const HANDED_IN = ['submitted', 'late', 'returned'];

	/**
	 * The most rows the list shows.
	 *
	 * @var int
	 */
	public const MAX_ROWS = 5;

	/**
	 * How many days ahead an assignment with nothing to mark yet still shows.
	 *
	 * @var int
	 */
	private const DAYS_AHEAD = 7;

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
	 * The rows, the latest deadline first, and the totals for the card.
	 *
	 * An assignment is hers when its group is one of hers and the group's
	 * subject teacher assignments give her its course (as for her lessons).
	 * It is hers as a marker too when hand-ins of it name her among their
	 * markers (double marking, `markerIds`): then only those hand-ins count,
	 * and one is marked once she submitted her own mark on it.
	 * It shows while it holds hand-ins she has not marked, or while it is
	 * published and its deadline is within a week from today.
	 *
	 * @param list<array<string, mixed>>          $assignments Published and closed assignments.
	 * @param list<array<string, mixed>>          $submissions Submissions of those assignments.
	 * @param list<array<string, mixed>>          $groups      Her groups (`{cohort, subjectTeachers}`).
	 * @param string                              $uid         The teacher.
	 * @param DateTimeImmutable                   $now         Now, in the teacher's time zone.
	 * @param list<array<string, mixed>>          $marks       Her submitted marks (`submission-mark`).
	 * @param array<string, array<string, mixed>> $cohorts     Other groups by id, to name a marker's assignment.
	 *
	 * @return array{rows: list<array<string, mixed>>, toMark: int, assignments: int, arrivedToday: int, arrivedLine: string}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
	 */
	public function rows(
		array $assignments,
		array $submissions,
		array $groups,
		string $uid,
		DateTimeImmutable $now,
		array $marks=[],
		array $cohorts=[]
	): array {
		$byCohort = self::groupsByCohort(groups: $groups);
		$open     = self::openAssignments(assignments: $assignments);
		$state    = [
			'uid'         => $uid,
			'now'         => $now,
			'cohorts'     => $cohorts,
			'open'        => $open,
			'markedByHer' => self::markedByHer(marks: $marks, uid: $uid),
			'mine'        => self::herAssignments(open: $open, context: ['byCohort' => $byCohort, 'uid' => $uid]),
		];

		[$shown, $toMark, $arrived] = self::shownEntries(
			mine: self::countHandIns(submissions: $submissions, state: $state),
			now: $now
		);

		usort(
			$shown,
			static fn (array $one, array $two): int => (($two['due']?->getTimestamp() ?? 0) <=> ($one['due']?->getTimestamp() ?? 0))
		);

		$rows = [];
		foreach (array_slice($shown, 0, self::MAX_ROWS) as $entry) {
			$rows[] = $this->row(entry: $entry, now: $now);
		}

		return [
			'rows'         => $rows,
			'toMark'       => $toMark,
			'assignments'  => count(array_filter($shown, static fn (array $entry): bool => $entry['open'] > 0)),
			'arrivedToday' => $arrived,
			'arrivedLine'  => $this->arrivedLine(arrived: $arrived),
		];
	}//end rows()

	/**
	 * Her groups keyed by the id of their cohort.
	 *
	 * @param list<array<string, mixed>> $groups Her groups (`{cohort, subjectTeachers}`).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function groupsByCohort(array $groups): array {
		$byCohort = [];
		foreach ($groups as $group) {
			$cohortId = self::idOf(row: (array)($group['cohort'] ?? []));
			if ($cohortId !== '') {
				$byCohort[$cohortId] = (array)$group;
			}
		}

		return $byCohort;
	}//end groupsByCohort()

	/**
	 * The assignments that can still hold work to mark, by id.
	 *
	 * @param list<array<string, mixed>> $assignments Published and closed assignments.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function openAssignments(array $assignments): array {
		$open = [];
		foreach ($assignments as $assignment) {
			$assignment = (array)$assignment;
			$id         = self::idOf(row: $assignment);
			if ($id !== '' && in_array(($assignment['lifecycle'] ?? ''), self::OPEN_ASSIGNMENTS, true) === true) {
				$open[$id] = $assignment;
			}
		}

		return $open;
	}//end openAssignments()

	/**
	 * The entries of the open assignments whose group gives her the course.
	 *
	 * @param array<string, array<string, mixed>> $open    Every open assignment by id.
	 * @param array<string, mixed>                $context `byCohort` (her groups by cohort id) and `uid`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function herAssignments(array $open, array $context): array {
		$mine = [];
		foreach ($open as $id => $assignment) {
			$group = ($context['byCohort'][(string)($assignment['cohortId'] ?? '')] ?? null);
			if ($group !== null && self::isHersIn(assignment: $assignment, group: $group, uid: $context['uid']) === true) {
				$mine[$id] = self::entry(assignment: $assignment, group: $group);
			}
		}

		return $mine;
	}//end herAssignments()

	/**
	 * Whether the group's subject teachers give her the course of the assignment.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 * @param array<string, mixed> $group      Its group.
	 * @param string               $uid        The teacher.
	 *
	 * @return bool
	 */
	private static function isHersIn(array $assignment, array $group, string $uid): bool {
		return LessonsToday::isHers(session: ['courseId' => ($assignment['courseId'] ?? null)], group: $group, uid: $uid) === true;
	}//end isHersIn()

	/**
	 * A fresh entry of the list, with nothing counted yet.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 * @param array<string, mixed> $group      Its group.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(array $assignment, array $group): array {
		return ['assignment' => $assignment, 'group' => $group, 'handedIn' => 0, 'marked' => 0, 'today' => 0, 'asMarker' => false];
	}//end entry()

	/**
	 * The ids of the hand-ins she submitted her own mark on.
	 *
	 * @param list<array<string, mixed>> $marks Her submitted marks (`submission-mark`).
	 * @param string                     $uid   The teacher.
	 *
	 * @return array<string, true>
	 */
	private static function markedByHer(array $marks, string $uid): array {
		$markedByHer = [];
		foreach ($marks as $mark) {
			$mark = (array)$mark;
			if (($mark['markerId'] ?? '') === $uid && ($mark['lifecycle'] ?? '') === 'submitted') {
				$markedByHer[(string)($mark['submissionId'] ?? '')] = true;
			}
		}

		return $markedByHer;
	}//end markedByHer()

	/**
	 * Count every hand-in on its entry.
	 *
	 * @param list<array<string, mixed>> $submissions Submissions of the open assignments.
	 * @param array<string, mixed>       $state       `uid`, `now`, `cohorts`, `open`, `markedByHer` and `mine`.
	 *
	 * @return array<string, array<string, mixed>> Her entries with their counts.
	 */
	private static function countHandIns(array $submissions, array $state): array {
		foreach ($submissions as $submission) {
			$state = self::countSubmission(state: $state, submission: (array)$submission);
		}

		return $state['mine'];
	}//end countHandIns()

	/**
	 * The state with one hand-in counted, after adding an entry for an assignment she only marks.
	 *
	 * @param array<string, mixed> $state      The state of {@see self::countHandIns()}.
	 * @param array<string, mixed> $submission The hand-in.
	 *
	 * @return array<string, mixed>
	 */
	private static function countSubmission(array $state, array $submission): array {
		$state = self::claimed(state: $state, submission: $submission);
		if (self::countable(state: $state, submission: $submission) === false) {
			return $state;
		}

		$id                 = (string)($submission['assignmentId'] ?? '');
		$state['mine'][$id] = self::counted(entry: $state['mine'][$id], outcome: self::outcomeOf(state: $state, submission: $submission));

		return $state;
	}//end countSubmission()

	/**
	 * The state with an entry added for the assignment of a hand-in that names her as marker.
	 *
	 * @param array<string, mixed> $state      The state of {@see self::countHandIns()}.
	 * @param array<string, mixed> $submission The hand-in.
	 *
	 * @return array<string, mixed>
	 */
	private static function claimed(array $state, array $submission): array {
		$id = (string)($submission['assignmentId'] ?? '');
		if (isset($state['mine'][$id]) === true || isset($state['open'][$id]) === false
			|| self::namesMarker(submission: $submission, uid: $state['uid']) === false
		) {
			return $state;
		}

		$cohortId           = (string)($state['open'][$id]['cohortId'] ?? '');
		$entry              = self::entry(assignment: $state['open'][$id], group: ['cohort' => ($state['cohorts'][$cohortId] ?? [])]);
		$state['mine'][$id] = array_replace($entry, ['asMarker' => true]);

		return $state;
	}//end claimed()

	/**
	 * Whether a hand-in counts: it is on one of her entries, handed in, and hers to mark.
	 *
	 * @param array<string, mixed> $state      The state of {@see self::countHandIns()}.
	 * @param array<string, mixed> $submission The hand-in.
	 *
	 * @return bool
	 */
	private static function countable(array $state, array $submission): bool {
		$entry = ($state['mine'][(string)($submission['assignmentId'] ?? '')] ?? null);
		if ($entry === null || in_array((string)($submission['lifecycle'] ?? ''), self::HANDED_IN, true) === false) {
			return false;
		}

		return ($entry['asMarker'] === false || self::namesMarker(submission: $submission, uid: $state['uid']) === true);
	}//end countable()

	/**
	 * What a counted hand-in adds beyond "handed in": `marked`, `today` (arrived today, still to mark) or null.
	 *
	 * @param array<string, mixed> $state      The state of {@see self::countHandIns()}.
	 * @param array<string, mixed> $submission The hand-in.
	 *
	 * @return string|null
	 */
	private static function outcomeOf(array $state, array $submission): ?string {
		if (self::isMarked(state: $state, submission: $submission) === true) {
			return 'marked';
		}

		$at = self::moment(value: ($submission['submittedAt'] ?? null));
		if ($at !== null && $at->setTimezone($state['now']->getTimezone())->format('Y-m-d') === $state['now']->format('Y-m-d')) {
			return 'today';
		}

		return null;
	}//end outcomeOf()

	/**
	 * Whether a hand-in is marked: returned, graded, or (as a marker) marked by her.
	 *
	 * @param array<string, mixed> $state      The state of {@see self::countHandIns()}.
	 * @param array<string, mixed> $submission The hand-in.
	 *
	 * @return bool
	 */
	private static function isMarked(array $state, array $submission): bool {
		$asMarker = ($state['mine'][(string)($submission['assignmentId'] ?? '')]['asMarker'] === true);

		return (($submission['lifecycle'] ?? '') === 'returned' || (string)($submission['gradeEntryId'] ?? '') !== ''
			|| ($asMarker === true && isset($state['markedByHer'][self::idOf(row: $submission)]) === true));
	}//end isMarked()

	/**
	 * An entry with one more hand-in counted.
	 *
	 * @param array<string, mixed> $entry   The entry.
	 * @param string|null          $outcome `marked`, `today` or null.
	 *
	 * @return array<string, mixed>
	 */
	private static function counted(array $entry, ?string $outcome): array {
		$entry['handedIn']++;
		if ($outcome !== null) {
			$entry[$outcome]++;
		}

		return $entry;
	}//end counted()

	/**
	 * The entries that show (something to mark, or published and due within a week), with the totals.
	 *
	 * @param array<string, array<string, mixed>> $mine Her entries.
	 * @param DateTimeImmutable                   $now  Now, in the teacher's time zone.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: int, 2: int} The shown entries, the number to mark and the number that arrived today.
	 */
	private static function shownEntries(array $mine, DateTimeImmutable $now): array {
		$entries = [];
		foreach ($mine as $entry) {
			$entries[] = ($entry + [
				'due'  => self::moment(value: ($entry['assignment']['dueAt'] ?? null)),
				'open' => ($entry['handedIn'] - $entry['marked']),
			]);
		}

		$shown = array_values(
			array_filter(
				$entries,
				static fn (array $entry): bool => ($entry['open'] > 0 || self::comesUp(entry: $entry, now: $now) === true)
			)
		);

		return [$shown, array_sum(array_column($entries, 'open')), array_sum(array_column($entries, 'today'))];
	}//end shownEntries()

	/**
	 * Whether an entry is published and due from today up to a week ahead.
	 *
	 * @param array<string, mixed> $entry The entry, with its `due`.
	 * @param DateTimeImmutable    $now   Now, in the teacher's time zone.
	 *
	 * @return bool
	 */
	private static function comesUp(array $entry, DateTimeImmutable $now): bool {
		$due     = $entry['due'];
		$horizon = $now->setTime(0, 0)->modify('+' . (self::DAYS_AHEAD + 1) . ' days');

		return (($entry['assignment']['lifecycle'] ?? '') === 'published' && $due !== null
			&& $due >= $now->setTime(0, 0) && $due < $horizon);
	}//end comesUp()

	/**
	 * Whether a hand-in names the teacher among its markers (double marking).
	 *
	 * @param array<string, mixed> $submission The hand-in.
	 * @param string               $uid        The teacher.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
	 */
	public static function namesMarker(array $submission, string $uid): bool {
		return $uid !== '' && in_array($uid, (array)($submission['markerIds'] ?? []), true) === true;
	}//end namesMarker()

	/**
	 * The line under the Marking tile's number (board vaartveld/LqToday '19 kwamen vandaag binnen').
	 *
	 * @param int $arrived The hand-ins still to mark that came in today.
	 *
	 * @return string
	 */
	private function arrivedLine(int $arrived): string {
		if ($arrived === 0) {
			return $this->l10n->t('nothing came in today');
		}

		return $this->l10n->n('%n came in today', '%n came in today', $arrived);
	}//end arrivedLine()

	/**
	 * One assignment's row.
	 *
	 * @param array<string, mixed> $entry The assignment, its group and its counts.
	 * @param DateTimeImmutable    $now   Now.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $entry, DateTimeImmutable $now): array {
		$assignment = (array)$entry['assignment'];
		$cohort     = (array)($entry['group']['cohort'] ?? []);
		$expected   = count(array_filter((array)($assignment['learnerRefs'] ?? [])));
		if ($expected === 0) {
			$expected = count((array)($cohort['learnerIds'] ?? []));
		}

		$parts = [];
		if ($expected > 0) {
			$parts[] = $this->l10n->t('%1$s of %2$s handed in', [$entry['handedIn'], $expected]);
		}

		$parts[] = $this->deadlineText(due: $entry['due'], now: $now);
		$title   = (string)($assignment['title'] ?? '');
		$name    = (string)($cohort['name'] ?? '');
		if ($name !== '') {
			$title .= ' · ' . $name;
		}

		return [
			'id'       => self::idOf(row: $assignment),
			'title'    => $title,
			'line'     => implode(' · ', array_values(array_filter($parts, static fn (string $part): bool => $part !== ''))),
			'done'     => $this->l10n->t('%1$s of %2$s marked', [$entry['marked'], $entry['handedIn']]),
			'handedIn' => $entry['handedIn'],
			'marked'   => $entry['marked'],
			'toMark'   => $entry['open'],
		];
	}//end row()

	/**
	 * What the deadline says: today is the last day, the day it closes, or the day it closed.
	 *
	 * @param DateTimeImmutable|null $due The deadline.
	 * @param DateTimeImmutable      $now Now.
	 *
	 * @return string
	 */
	private function deadlineText(?DateTimeImmutable $due, DateTimeImmutable $now): string {
		if ($due === null) {
			return '';
		}

		$due = $due->setTimezone($now->getTimezone());
		if ($due->format('Y-m-d') === $now->format('Y-m-d')) {
			return $this->l10n->t('today is the last day');
		}

		$day = $this->dayText(day: $due);
		if ($due > $now) {
			return $this->l10n->t('hand in by %1$s', [$day]);
		}

		return $this->l10n->t('deadline was %1$s', [$day]);
	}//end deadlineText()

	/**
	 * "vrijdag 9 oktober" in the reader's language.
	 *
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return string
	 */
	private function dayText(DateTimeImmutable $day): string {
		$formatter = new IntlDateFormatter(
			$this->l10n->getLanguageCode(),
			IntlDateFormatter::FULL,
			IntlDateFormatter::NONE,
			$day->getTimezone(),
			IntlDateFormatter::GREGORIAN,
			'EEEE d MMMM'
		);
		$text      = $formatter->format($day);

		if (is_string($text) === false) {
			return $day->format('Y-m-d');
		}

		return $text;
	}//end dayText()
}//end class
