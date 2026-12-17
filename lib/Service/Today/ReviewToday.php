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
		$byCohort = [];
		foreach ($groups as $group) {
			$cohortId = self::idOf(row: (array)($group['cohort'] ?? []));
			if ($cohortId !== '') {
				$byCohort[$cohortId] = (array)$group;
			}
		}

		$mine = [];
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

		$markedByHer = [];
		foreach ($marks as $mark) {
			$mark = (array)$mark;
			if (($mark['markerId'] ?? '') === $uid && ($mark['lifecycle'] ?? '') === 'submitted') {
				$markedByHer[(string)($mark['submissionId'] ?? '')] = true;
			}
		}

		$today = $now->format('Y-m-d');
		foreach ($submissions as $submission) {
			$submission = (array)$submission;
			$id         = (string)($submission['assignmentId'] ?? '');
			$lifecycle  = (string)($submission['lifecycle'] ?? '');
			$marker     = self::namesMarker(submission: $submission, uid: $uid);
			if (isset($mine[$id]) === false && $marker === true && isset($open[$id]) === true) {
				$cohortId  = (string)($open[$id]['cohortId'] ?? '');
				$mine[$id] = [
					'assignment' => $open[$id],
					'group'      => ['cohort' => ($cohorts[$cohortId] ?? [])],
					'handedIn'   => 0,
					'marked'     => 0,
					'today'      => 0,
					'asMarker'   => true,
				];
			}

			if (isset($mine[$id]) === false || in_array($lifecycle, self::HANDED_IN, true) === false
				|| ($mine[$id]['asMarker'] === true && $marker === false)
			) {
				continue;
			}

			$mine[$id]['handedIn']++;
			if ($lifecycle === 'returned' || (string)($submission['gradeEntryId'] ?? '') !== ''
				|| ($mine[$id]['asMarker'] === true && isset($markedByHer[self::idOf(row: $submission)]) === true)
			) {
				$mine[$id]['marked']++;
				continue;
			}

			$submittedAt = self::moment(value: ($submission['submittedAt'] ?? null));
			if ($submittedAt !== null && $submittedAt->setTimezone($now->getTimezone())->format('Y-m-d') === $today) {
				$mine[$id]['today']++;
			}
		}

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
