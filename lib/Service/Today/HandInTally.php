<?php

/**
 * Counts a teacher's hand-ins per assignment for the Marking rows of her Today.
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

/**
 * Counts a teacher's hand-ins per assignment: handed in, marked and arrived today.
 *
 * @spec exclude Structural helper, the requirement is on ReviewToday.
 */
final class HandInTally {
	use RowValues;

	/**
	 * Submission states that count as handed in.
	 *
	 * @var list<string>
	 */
	private const HANDED_IN = ['submitted', 'late', 'returned'];

	/**
	 * The ids of the submissions she has already marked (submitted marks).
	 *
	 * @param list<array<string, mixed>> $marks Her marks.
	 * @param string                     $uid   The teacher.
	 *
	 * @return array<string, bool>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
	 */
	public function markedBy(array $marks, string $uid): array {
		$markedByHer = [];
		foreach ($marks as $mark) {
			$mark = (array)$mark;
			if (($mark['markerId'] ?? '') === $uid && ($mark['lifecycle'] ?? '') === 'submitted') {
				$markedByHer[(string)($mark['submissionId'] ?? '')] = true;
			}
		}

		return $markedByHer;
	}//end markedBy()

	/**
	 * Count the hand-ins, the marked ones and the ones that arrived today per assignment.
	 *
	 * @param array<string, array<string, mixed>> $mine        Her assignments by id.
	 * @param array<string, array<string, mixed>> $open        Every open assignment by id.
	 * @param list<array<string, mixed>>          $submissions The hand-ins.
	 * @param array<string, mixed>                $context     uid, now, markedByHer and cohorts.
	 *
	 * @return array<string, array<string, mixed>> Her assignments with their counters.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
	 */
	public function count(array $mine, array $open, array $submissions, array $context): array {
		foreach ($submissions as $submission) {
			$submission = (array)$submission;
			$id         = (string)($submission['assignmentId'] ?? '');
			$marker     = $this->namesMarker(submission: $submission, uid: $context['uid']);
			if (isset($mine[$id]) === false && $marker === true && isset($open[$id]) === true) {
				$cohortId  = (string)($open[$id]['cohortId'] ?? '');
				$mine[$id] = [
					'assignment' => $open[$id],
					'group'      => ['cohort' => ($context['cohorts'][$cohortId] ?? [])],
					'handedIn'   => 0,
					'marked'     => 0,
					'today'      => 0,
					'asMarker'   => true,
				];
			}

			if (isset($mine[$id]) === true) {
				$mine[$id] = $this->tally(entry: $mine[$id], submission: $submission, marker: $marker, context: $context);
			}
		}

		return $mine;
	}//end count()

	/**
	 * Add one hand-in to the counters of its assignment.
	 *
	 * @param array<string, mixed> $entry      The assignment with its counters.
	 * @param array<string, mixed> $submission The hand-in.
	 * @param bool                 $marker     Whether the hand-in names the teacher as a marker.
	 * @param array<string, mixed> $context     uid, now, markedByHer and cohorts.
	 *
	 * @return array<string, mixed> The entry with the hand-in counted.
	 */
	private function tally(array $entry, array $submission, bool $marker, array $context): array {
		$lifecycle = (string)($submission['lifecycle'] ?? '');
		if (in_array($lifecycle, self::HANDED_IN, true) === false || ($entry['asMarker'] === true && $marker === false)) {
			return $entry;
		}

		$entry['handedIn']++;
		if ($lifecycle === 'returned' || $this->isMarked(entry: $entry, submission: $submission, context: $context) === true) {
			$entry['marked']++;
			return $entry;
		}

		if ($this->submittedToday(submission: $submission, now: $context['now']) === true) {
			$entry['today']++;
		}

		return $entry;
	}//end tally()

	/**
	 * Whether the hand-in arrived on the same calendar day as now.
	 *
	 * @param array<string, mixed> $submission The hand-in.
	 * @param DateTimeImmutable   $now        The current moment.
	 *
	 * @return bool True when submitted today.
	 */
	private function submittedToday(array $submission, DateTimeImmutable $now): bool {
		$submittedAt = self::moment(value: ($submission['submittedAt'] ?? null));
		if ($submittedAt === null) {
			return false;
		}

		return $submittedAt->setTimezone($now->getTimezone())->format('Y-m-d') === $now->format('Y-m-d');
	}//end submittedToday()

	/**
	 * Whether a hand-in has a grade, or has been marked by the teacher as a second marker.
	 *
	 * @param array<string, mixed> $entry      The assignment with its counters.
	 * @param array<string, mixed> $submission The hand-in.
	 * @param array<string, mixed> $context    The tally context, with markedByHer.
	 *
	 * @return bool
	 */
	private function isMarked(array $entry, array $submission, array $context): bool {
		if ((string)($submission['gradeEntryId'] ?? '') !== '') {
			return true;
		}

		return $entry['asMarker'] === true && isset($context['markedByHer'][self::idOf(row: $submission)]) === true;
	}//end isMarked()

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
		return $uid !== '' && in_array($uid, (array)($submission['markerIds'] ?? []), true) === true;
	}//end namesMarker()
}//end class
