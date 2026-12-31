<?php

/**
 * Learniq Placement Facts
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the BPV-begeleider's First today rules count
 * (bpv-coach-today-and-placement-board T5): a student of hers without a
 * company while the BPV period runs, a company visit with no date proposed
 * or agreed, and hours that wait for a company longer than seven days. Every
 * method takes rows already read, so each rule and its empty case is a unit
 * test.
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
 * @spec openspec/changes/archive/2026-11-29-bpv-coach-today-and-placement-board/tasks.md#T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

/**
 * The facts of the BPV-begeleider's First today rules.
 *
 * @spec openspec/changes/archive/2026-11-29-bpv-coach-today-and-placement-board/tasks.md#T5
 */
final class PlacementFacts {
	use RowValues;

	/**
	 * How long submitted hours may wait for the company before they ask the coach, in days.
	 *
	 * @var int
	 */
	public const HOURS_WAIT_DAYS = 7;

	/**
	 * Students of the coach still searching for a company while their BPV period runs.
	 *
	 * @param list<array<string, mixed>> $placements The coach's placements.
	 * @param TodayContext               $context    The coach and now.
	 *
	 * @return array<string, mixed> count, learnerRef and lateLabel (of the first).
	 *
	 * @spec openspec/changes/archive/2026-11-29-bpv-coach-today-and-placement-board/tasks.md#T5
	 */
	public function placementWithoutCompany(array $placements, TodayContext $context): array {
		$searching = [];
		foreach ($placements as $placement) {
			$own = ($placement['schoolCoachId'] ?? null) === $context->uid() && ($placement['phase'] ?? '') === 'searching';
			if ($own === true && self::runsOn(placement: $placement, today: $context->today()) === true) {
				$searching[] = $placement;
			}
		}

		return [
			'count' => count($searching),
			'learnerRef' => (string)($searching[0]['learnerRef'] ?? ''),
			'lateLabel' => (string)($searching[0]['lateLabel'] ?? ''),
		];
	}//end placementWithoutCompany()

	/**
	 * The coach's company visits with no date proposed or agreed.
	 *
	 * @param list<array<string, mixed>> $visits The visits.
	 * @param string                     $uid    The coach.
	 *
	 * @return array<string, mixed> count, visitId and learnerRef (of the first).
	 *
	 * @spec openspec/changes/archive/2026-11-29-bpv-coach-today-and-placement-board/tasks.md#T5
	 */
	public function visitWithoutDate(array $visits, string $uid): array {
		$open = array_values(
			array_filter(
				$visits,
				static fn (array $visit): bool => ($visit['schoolCoachId'] ?? null) === $uid && ($visit['lifecycle'] ?? '') === 'unplanned'
			)
		);

		return [
			'count' => count($open),
			'visitId' => self::idOf(row: (array)($open[0] ?? [])),
			'learnerRef' => (string)($open[0]['learnerRef'] ?? ''),
		];
	}//end visitWithoutDate()

	/**
	 * Hour weeks of the coach's students that wait for the company longer than seven days.
	 *
	 * @param array<string, list<array<string, mixed>>> $bpv     `placements` (the coach's) and `weeks` (submitted hour weeks).
	 * @param TodayContext                              $context The coach and now.
	 *
	 * @return array<string, mixed> count (weeks), hours (waiting over them), isoWeek (the longest waiting).
	 *
	 * @spec openspec/changes/archive/2026-11-29-bpv-coach-today-and-placement-board/tasks.md#T5
	 */
	public function hoursWaiting(array $bpv, TodayContext $context): array {
		$mine = array_map(
			static fn (array $placement): string => self::idOf(row: $placement),
			array_filter(($bpv['placements'] ?? []), static fn (array $placement): bool => ($placement['schoolCoachId'] ?? null) === $context->uid())
		);
		$since = $context->now->modify('-' . self::HOURS_WAIT_DAYS . ' days');
		$waiting = [];
		foreach (($bpv['weeks'] ?? []) as $week) {
			$submitted = (self::moment(value: ($week['submittedAt'] ?? null)) ?? $context->now);
			$ownWeek = in_array((string)($week['bpvPlacementId'] ?? ''), $mine, true) && ($week['lifecycle'] ?? '') === 'submitted';
			if ($ownWeek === true && $submitted <= $since) {
				$waiting[] = $week;
			}
		}

		usort($waiting, static fn (array $one, array $two): int => strcmp((string)($one['submittedAt'] ?? ''), (string)($two['submittedAt'] ?? '')));

		return [
			'count' => count($waiting),
			'hours' => array_sum(array_map(static fn (array $week): float => (float)($week['hoursSubmitted'] ?? 0), $waiting)),
			'isoWeek' => (string)($waiting[0]['isoWeek'] ?? ''),
		];
	}//end hoursWaiting()

	/**
	 * The coach's submitted hour weeks per training company, the longest waiting company first.
	 *
	 * @param array<string, list<array<string, mixed>>> $bpv     `placements` (the coach's) and `weeks` (submitted hour weeks).
	 * @param TodayContext                              $context The coach and now.
	 *
	 * @return list<array<string, mixed>> Per company: company, students, weeks, hours, oldestSubmittedAt, oldestWeek.
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
	 */
	public function hoursPerCompany(array $bpv, TodayContext $context): array {
		$companyOf = self::coachCompanies(placements: ($bpv['placements'] ?? []), uid: $context->uid());
		$companies = [];
		foreach (self::submittedWeeks(weeks: ($bpv['weeks'] ?? []), companyOf: $companyOf) as $week) {
			$name = $companyOf[(string)($week['bpvPlacementId'] ?? '')];
			$companies[$name] = self::withWeek(row: ($companies[$name] ?? self::emptyCompany(name: $name)), week: $week);
		}

		$rows = array_map(self::companyRow(...), array_values($companies));
		usort($rows, static fn (array $one, array $two): int => strcmp($one['oldestSubmittedAt'], $two['oldestSubmittedAt']));

		return $rows;
	}//end hoursPerCompany()

	/**
	 * The training company name per placement id, for the coach's own placements.
	 *
	 * @param list<array<string, mixed>> $placements The placements.
	 * @param string                     $uid        The coach.
	 *
	 * @return array<string, string> Company name by placement id.
	 */
	private static function coachCompanies(array $placements, string $uid): array {
		$companyOf = [];
		foreach ($placements as $placement) {
			if (($placement['schoolCoachId'] ?? null) === $uid) {
				$companyOf[self::idOf(row: $placement)] = trim((string)($placement['trainingCompanyName'] ?? ''));
			}
		}

		return $companyOf;
	}//end coachCompanies()

	/**
	 * The submitted hour weeks of the coach's placements.
	 *
	 * @param list<array<string, mixed>> $weeks     The hour weeks.
	 * @param array<string, string>      $companyOf Company name by placement id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function submittedWeeks(array $weeks, array $companyOf): array {
		$isSubmitted = static fn (array $week): bool => ($week['lifecycle'] ?? '') === 'submitted'
			&& array_key_exists((string)($week['bpvPlacementId'] ?? ''), $companyOf) === true;

		return array_values(array_filter($weeks, $isSubmitted));
	}//end submittedWeeks()

	/**
	 * An empty per-company tally.
	 *
	 * @param string $name The company.
	 *
	 * @return array<string, mixed>
	 */
	private static function emptyCompany(string $name): array {
		return ['company' => $name, 'placements' => [], 'weeks' => 0, 'hours' => 0.0, 'oldestSubmittedAt' => '', 'oldestWeek' => ''];
	}//end emptyCompany()

	/**
	 * A company tally with one more submitted week counted in.
	 *
	 * @param array<string, mixed> $row  The tally so far.
	 * @param array<string, mixed> $week The submitted week.
	 *
	 * @return array<string, mixed>
	 */
	private static function withWeek(array $row, array $week): array {
		$row['placements'][(string)($week['bpvPlacementId'] ?? '')] = true;
		$row['weeks']++;
		$row['hours'] += (float)($week['hoursSubmitted'] ?? 0);
		$submitted = (string)($week['submittedAt'] ?? '');
		if (self::isOlder(submitted: $submitted, oldest: $row['oldestSubmittedAt']) === true) {
			$row['oldestSubmittedAt'] = $submitted;
			$row['oldestWeek'] = (string)($week['isoWeek'] ?? '');
		}

		return $row;
	}//end withWeek()

	/**
	 * Whether a submission moment replaces the oldest one so far.
	 *
	 * @param string $submitted The week's submission moment.
	 * @param string $oldest    The oldest so far, '' when none.
	 *
	 * @return bool
	 */
	private static function isOlder(string $submitted, string $oldest): bool {
		return $oldest === '' || ($submitted !== '' && strcmp($submitted, $oldest) < 0);
	}//end isOlder()

	/**
	 * The public shape of a company tally.
	 *
	 * @param array<string, mixed> $row The tally.
	 *
	 * @return array<string, mixed>
	 */
	private static function companyRow(array $row): array {
		return [
			'company' => $row['company'],
			'students' => count($row['placements']),
			'weeks' => $row['weeks'],
			'hours' => $row['hours'],
			'oldestSubmittedAt' => $row['oldestSubmittedAt'],
			'oldestWeek' => $row['oldestWeek'],
		];
	}//end companyRow()

	/**
	 * Whether a placement's BPV period has started and not ended on a day.
	 *
	 * @param array<string, mixed> $placement The placement.
	 * @param string               $today     The day, `Y-m-d`.
	 *
	 * @return bool
	 */
	private static function runsOn(array $placement, string $today): bool {
		$from = substr((string)($placement['periodFrom'] ?? ''), 0, 10);
		$until = substr((string)($placement['periodTo'] ?? ''), 0, 10);

		return $from !== '' && $from <= $today && ($until === '' || $until >= $today);
	}//end runsOn()
}//end class
