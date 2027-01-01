<?php

/**
 * GroupTrendMatrix: the average published grade per cohort and grading period, as the rows, columns and cells a data matrix reads.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Analytics
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Analytics;

/**
 * Averages grade entries per cohort and period.
 *
 * An entry without a cohort, a period or a numeric value is left out, and so is a cohort with no entry left.
 *
 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
 */
final class GroupTrendMatrix {

	/**
	 * The matrix of averages.
	 *
	 * @param array<int,array<string,mixed>> $cohorts The cohorts, each with an id (or uuid) and a name.
	 * @param array<int,array<string,mixed>> $entries The grade entries, each with cohortId, period and value.
	 *
	 * @return array{rows: array<int,array<string,string>>, columns: array<int,array<string,string>>, cells: array<string,array<string,float>>}
	 *
	 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
	 */
	public function build(array $cohorts, array $entries): array {
		$cells = $this->averages(sums: $this->tally(entries: $entries));

		return [
			'rows'    => $this->rows(cells: $cells, names: $this->namesById(cohorts: $cohorts)),
			'columns' => $this->columns(cells: $cells),
			'cells'   => $cells,
		];
	}//end build()

	/**
	 * One row per cohort with an average, by label.
	 *
	 * @param array<string,array<string,float>> $cells The averages.
	 * @param array<string,string>              $names The cohort names by id.
	 *
	 * @return array<int,array<string,string>>
	 *
	 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
	 */
	private function rows(array $cells, array $names): array {
		$rows = [];
		foreach (array_keys($cells) as $cohortId) {
			$rows[] = ['id' => (string)$cohortId, 'label' => ($names[(string)$cohortId] ?? (string)$cohortId)];
		}

		usort($rows, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

		return $rows;
	}//end rows()

	/**
	 * One column per period, in natural order.
	 *
	 * @param array<string,array<string,float>> $cells The averages.
	 *
	 * @return array<int,array<string,string>>
	 *
	 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
	 */
	private function columns(array $cells): array {
		$periods = [];
		foreach ($cells as $byPeriod) {
			$periods += array_fill_keys(array_map('strval', array_keys($byPeriod)), true);
		}

		$keys = array_map('strval', array_keys($periods));
		sort($keys, SORT_NATURAL);

		return array_map(static fn (string $period): array => ['key' => $period, 'label' => $period], $keys);
	}//end columns()

	/**
	 * The average per cohort and period.
	 *
	 * @param array<string,array<string,array{sum: float, count: int}>> $sums The tally.
	 *
	 * @return array<string,array<string,float>>
	 *
	 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
	 */
	private function averages(array $sums): array {
		$cells = [];
		foreach ($sums as $cohortId => $byPeriod) {
			foreach ($byPeriod as $period => $tally) {
				$cells[(string)$cohortId][(string)$period] = round($tally['sum'] / (float)$tally['count'], 2);
			}
		}

		return $cells;
	}//end averages()

	/**
	 * The cohort names by id.
	 *
	 * @param array<int,array<string,mixed>> $cohorts The cohorts.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
	 */
	private function namesById(array $cohorts): array {
		$names = [];
		foreach ($cohorts as $cohort) {
			$id = (string)($cohort['id'] ?? $cohort['uuid'] ?? '');
			if ($id !== '') {
				$names[$id] = (string)($cohort['name'] ?? $id);
			}
		}

		return $names;
	}//end namesById()

	/**
	 * The sum and count of the numeric grades per cohort and period.
	 *
	 * @param array<int,array<string,mixed>> $entries The grade entries.
	 *
	 * @return array<string,array<string,array{sum: float, count: int}>>
	 *
	 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
	 */
	private function tally(array $entries): array {
		$sums = [];
		foreach ($entries as $entry) {
			$cohortId = (string)($entry['cohortId'] ?? '');
			$period = (string)($entry['period'] ?? '');
			$value = $entry['value'] ?? null;
			if ($cohortId !== '' && $period !== '' && is_numeric($value) === true) {
				$sums[$cohortId][$period]['sum'] = ($sums[$cohortId][$period]['sum'] ?? 0.0) + (float)$value;
				$sums[$cohortId][$period]['count'] = ($sums[$cohortId][$period]['count'] ?? 0) + 1;
			}
		}

		return $sums;
	}//end tally()
}//end class
