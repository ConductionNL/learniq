<?php

/**
 * Learniq Mentor Group Facts
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The four counts of a mentor's Today over the groups she mentors: the pupils
 * present today, the pupils with a signal, the pupils whose talk is planned
 * and the class's average. Takes the rows already read, so every count is a
 * unit test; a teacher who mentors no group counts nothing.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

/**
 * Counts a mentor's groups for the tiles on her Today.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
 */
final class MentorGroupFacts {

	/**
	 * Register marks of a pupil who is there.
	 *
	 * @var list<string>
	 */
	private const THERE = ['present', 'late', 'left-early'];

	/**
	 * Slot states in which a time is chosen.
	 *
	 * @var list<string>
	 */
	private const CHOSEN = ['booked', 'acknowledged', 'confirmed'];

	/**
	 * The groups of today whose mentor is the reader.
	 *
	 * @param list<array<string, mixed>> $groups Today's groups (FirstTodayReader::groupsToday).
	 * @param string                     $uid    The reader.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
	 */
	public function mentored(array $groups, string $uid): array {
		return array_values(
			array_filter(
				$groups,
				static fn (array $group): bool => $uid !== '' && (((array)($group['cohort'] ?? []))['mentorId'] ?? null) === $uid
			)
		);
	}//end mentored()

	/**
	 * The pupils of the groups, once each.
	 *
	 * @param list<array<string, mixed>> $groups Her mentor groups.
	 *
	 * @return array<string, true>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
	 */
	public function pupils(array $groups): array {
		$pupils = [];
		foreach ($groups as $group) {
			foreach ((array)(((array)($group['cohort'] ?? []))['learnerIds'] ?? []) as $learnerId) {
				if (is_string($learnerId) === true && $learnerId !== '') {
					$pupils[$learnerId] = true;
				}
			}
		}

		return $pupils;
	}//end pupils()

	/**
	 * Present today: her pupils, less those a register of today marks away or
	 * a parent reported for today.
	 *
	 * @param list<array<string, mixed>> $groups Her mentor groups with today's sessions, marks and reports.
	 *
	 * @return array{count: int, total: int, reported: int, unreported: int} reported: pupils a parent reported
	 *                                                                    for today; unreported: pupils a
	 *                                                                    register marks absent without notice.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-team-leaders-today-counts-her-pupils-in-four-tiles
	 */
	public function presentToday(array $groups): array {
		$pupils     = $this->pupils(groups: $groups);
		$away       = [];
		$reported   = [];
		$unreported = [];
		foreach ($groups as $group) {
			foreach (array_keys((array)($group['reportRows'] ?? [])) as $learnerId) {
				$away[(string)$learnerId]     = true;
				$reported[(string)$learnerId] = true;
			}

			$marked      = $this->markedAway(group: $group);
			$away       += $marked['away'];
			$unreported += $marked['unreported'];
		}

		$total = count($pupils);
		return [
			'count' => ($total - count(array_intersect_key($away, $pupils))),
			'total' => $total,
			'reported' => count(array_intersect_key($reported, $pupils)),
			'unreported' => count(array_diff_key(array_intersect_key($unreported, $pupils), $reported)),
		];
	}//end presentToday()

	/**
	 * The pupils a register of today marks away in one group, skipping cancelled lessons.
	 *
	 * @param array<string, mixed> $group A mentor group with today's sessions and marks.
	 *
	 * @return array{away: array<string, true>, unreported: array<string, true>} unreported: absent without notice.
	 */
	private function markedAway(array $group): array {
		$away       = [];
		$unreported = [];
		$marks      = (array)($group['marks'] ?? []);
		foreach ((array)($group['sessions'] ?? []) as $session) {
			$session = (array)$session;
			if (($session['lifecycle'] ?? '') === 'cancelled') {
				continue;
			}

			$sessionId = (string)($session['id'] ?? ($session['uuid'] ?? ''));
			foreach ((array)($marks[$sessionId] ?? []) as $learnerId => $mark) {
				$status = (string)(((array)$mark)['status'] ?? '');
				if ($status !== '' && in_array($status, self::THERE, true) === false) {
					$away[(string)$learnerId] = true;
				}

				if ($status === 'absent-unexcused') {
					$unreported[(string)$learnerId] = true;
				}
			}
		}

		return ['away' => $away, 'unreported' => $unreported];
	}//end markedAway()

	/**
	 * Pupils with a signal: her pupils with a row in Signals in my class (MentorSignals::signals()).
	 *
	 * @param list<array<string, mixed>> $groups  Her mentor groups.
	 * @param list<array<string, mixed>> $signals Her pupils' signals, one per pupil.
	 *
	 * @return array{count: int, total: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
	 */
	public function withSignal(array $groups, array $signals): array {
		$pupils = $this->pupils(groups: $groups);
		$signal = [];
		foreach ($signals as $row) {
			$learnerId = (string)($row['learnerId'] ?? '');
			if (isset($pupils[$learnerId]) === true) {
				$signal[$learnerId] = true;
			}
		}

		return ['count' => count($signal), 'total' => count($pupils)];
	}//end withSignal()

	/**
	 * Talks planned: her pupils with a time chosen in one of her slots that is still to come.
	 *
	 * @param list<array<string, mixed>> $groups Her mentor groups.
	 * @param list<array<string, mixed>> $slots  Her conference slots.
	 * @param string                     $from   The first moment that counts (`Y-m-d`, the reader's today).
	 *
	 * @return array{count: int, total: int, open: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
	 */
	public function talksPlanned(array $groups, array $slots, string $from): array {
		$pupils  = $this->pupils(groups: $groups);
		$planned = [];
		foreach ($slots as $slot) {
			$learnerId = (string)($slot['learnerId'] ?? '');
			if (isset($pupils[$learnerId]) === false || in_array(($slot['lifecycle'] ?? ''), self::CHOSEN, true) === false) {
				continue;
			}

			if (substr((string)($slot['startsAt'] ?? ''), 0, 10) >= $from) {
				$planned[$learnerId] = true;
			}
		}

		$total = count($pupils);
		return ['count' => count($planned), 'total' => $total, 'open' => ($total - count($planned))];
	}//end talksPlanned()

	/**
	 * The class's average: the mean of the current final grades of her pupils, to one decimal.
	 *
	 * @param list<array<string, mixed>> $groups      Her mentor groups.
	 * @param list<array<string, mixed>> $finalGrades Current final grades.
	 *
	 * @return array{count: float|null, grades: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
	 */
	public function classAverage(array $groups, array $finalGrades): array {
		$pupils = $this->pupils(groups: $groups);
		$values = [];
		foreach ($finalGrades as $grade) {
			$value = $grade['value'] ?? null;
			if (isset($pupils[(string)($grade['learnerId'] ?? '')]) === true && is_numeric($value) === true) {
				$values[] = (float)$value;
			}
		}

		if ($values === []) {
			return ['count' => null, 'grades' => 0];
		}

		return ['count' => round((float)array_sum($values) / (float)count($values), 1), 'grades' => count($values)];
	}//end classAverage()
}//end class
