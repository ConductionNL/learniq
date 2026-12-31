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
use OCP\IL10N;

/**
 * Builds the rows of Marking: per assignment of hers, how much came in and how much she marked.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
 */
final class ReviewToday {
	use TodayDayText;
	use RowValues;

	/**
	 * Assignment states that can still hold work to mark.
	 *
	 * @var list<string>
	 */
	private const OPEN_ASSIGNMENTS = ['published', 'closed'];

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
		[$mine, $open] = $this->entriesOf(assignments: $assignments, groups: $groups, uid: $uid);
		$mine          = $this->tallied(
			entries: ['mine' => $mine, 'open' => $open, 'submissions' => $submissions],
			context: ['uid' => $uid, 'now' => $now, 'marks' => $marks, 'cohorts' => $cohorts]
		);

		[$shown, $toMark, $arrived] = $this->shownEntries(mine: $mine, now: $now);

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
	 * Her assignments with their hand-in counters filled in.
	 *
	 * @param array<string, mixed> $entries `mine` (her assignments), `open` (every open one) and `submissions`.
	 * @param array<string, mixed> $context `uid`, `now`, her submitted `marks` and the other `cohorts`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function tallied(array $entries, array $context): array {
		$tally = new HandInTally();
		return $tally->count(
			mine: $entries['mine'],
			open: $entries['open'],
			submissions: $entries['submissions'],
			context: [
				'uid'         => $context['uid'],
				'now'         => $context['now'],
				'markedByHer' => $tally->markedBy(marks: $context['marks'], uid: $context['uid']),
				'cohorts'     => $context['cohorts'],
			]
		);
	}//end tallied()

	/**
	 * The open assignments, and the ones of her groups with empty counters.
	 *
	 * @param list<array<string, mixed>> $assignments Published and closed assignments.
	 * @param list<array<string, mixed>> $groups      Her groups.
	 * @param string                     $uid         The teacher.
	 *
	 * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>} Hers, then every open one, by id.
	 */
	private function entriesOf(array $assignments, array $groups, string $uid): array {
		$byCohort = $this->groupsByCohort(groups: $groups);
		$mine     = [];
		$open = [];
		foreach ($assignments as $assignment) {
			$assignment = (array)$assignment;
			$group      = ($byCohort[(string)($assignment['cohortId'] ?? '')] ?? null);
			$id         = self::idOf(row: $assignment);
			if ($id === '' || in_array(($assignment['lifecycle'] ?? ''), self::OPEN_ASSIGNMENTS, true) === false) {
				continue;
			}

			$open[$id] = $assignment;
			if ($group === null
				|| (new LessonFacts())->isHers(session: ['courseId' => ($assignment['courseId'] ?? null)], group: $group, uid: $uid) === false
			) {
				continue;
			}

			$mine[$id] = ['assignment' => $assignment, 'group' => $group, 'handedIn' => 0, 'marked' => 0, 'today' => 0, 'asMarker' => false];
		}

		return [$mine, $open];
	}//end entriesOf()

	/**
	 * Her groups keyed by the cohort they teach.
	 *
	 * @param list<array<string, mixed>> $groups Her groups.
	 *
	 * @return array<string, array<string, mixed>> The groups by cohort id.
	 */
	private function groupsByCohort(array $groups): array {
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
	 * The entries to show, latest deadline first, with the totals still to mark and arrived today.
	 *
	 * @param array<string, array<string, mixed>> $mine Her assignments with their counters.
	 * @param DateTimeImmutable                   $now  Now, in the teacher's time zone.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: int, 2: int} The entries, to mark, arrived today.
	 */
	private function shownEntries(array $mine, DateTimeImmutable $now): array {
		$shown   = [];
		$toMark  = 0;
		$arrived = 0;
		$horizon = $now->setTime(0, 0)->modify('+' . (self::DAYS_AHEAD + 1) . ' days');
		foreach ($mine as $entry) {
			$open = ($entry['handedIn'] - $entry['marked']);
			$due  = self::moment(value: ($entry['assignment']['dueAt'] ?? null));
			$toMark  += $open;
			$arrived += $entry['today'];
			$coming   = (($entry['assignment']['lifecycle'] ?? '') === 'published' && $due !== null
				&& $due >= $now->setTime(0, 0) && $due < $horizon);
			if ($open > 0 || $coming === true) {
				$shown[] = $entry + ['due' => $due, 'open' => $open];
			}
		}

		usort(
			$shown,
			static fn (array $one, array $two): int => (($two['due']?->getTimestamp() ?? 0) <=> ($one['due']?->getTimestamp() ?? 0))
		);

		return [$shown, $toMark, $arrived];
	}//end shownEntries()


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
	public function namesMarker(array $submission, string $uid): bool {
		return (new HandInTally())->namesMarker(submission: $submission, uid: $uid);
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
		$expected   = self::expectedOf(assignment: $assignment, cohort: $cohort);
		$parts      = [$this->handedInText(entry: $entry, expected: $expected), $this->deadlineText(due: $entry['due'], now: $now)];
		$title      = (string)($assignment['title'] ?? '') . self::cohortSuffix(name: (string)($cohort['name'] ?? ''));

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
	 * How many hand-ins are expected: the learners the assignment names, else the group's size.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 * @param array<string, mixed> $cohort     Its group's cohort.
	 *
	 * @return int
	 */
	private static function expectedOf(array $assignment, array $cohort): int {
		$expected = count(array_filter((array)($assignment['learnerRefs'] ?? [])));
		if ($expected === 0) {
			$expected = count((array)($cohort['learnerIds'] ?? []));
		}

		return $expected;
	}//end expectedOf()

	/**
	 * "3 of 24 handed in", or '' when nobody is expected.
	 *
	 * @param array<string, mixed> $entry    The assignment's entry.
	 * @param int                  $expected How many hand-ins are expected.
	 *
	 * @return string
	 */
	private function handedInText(array $entry, int $expected): string {
		if ($expected === 0) {
			return '';
		}

		return $this->l10n->t('%1$s of %2$s handed in', [$entry['handedIn'], $expected]);
	}//end handedInText()

	/**
	 * The group's name behind the title, '' when it has none.
	 *
	 * @param string $name The group's name.
	 *
	 * @return string
	 */
	private static function cohortSuffix(string $name): string {
		if ($name === '') {
			return '';
		}

		return ' · ' . $name;
	}//end cohortSuffix()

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
}//end class
