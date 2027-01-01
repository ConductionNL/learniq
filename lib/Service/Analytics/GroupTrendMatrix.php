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
		$names = [];
		foreach ($cohorts as $cohort) {
			$id = (string)($cohort['id'] ?? $cohort['uuid'] ?? '');
			if ($id !== '') {
				$names[$id] = (string)($cohort['name'] ?? $id);
			}
		}

		$sums = [];
		$periods = [];
		foreach ($entries as $entry) {
			$cohortId = (string)($entry['cohortId'] ?? '');
			$period = (string)($entry['period'] ?? '');
			$value = $entry['value'] ?? null;
			if ($cohortId === '' || $period === '' || is_numeric($value) === false) {
				continue;
			}

			$periods[$period] = true;
			$sums[$cohortId][$period]['sum'] = ($sums[$cohortId][$period]['sum'] ?? 0.0) + (float)$value;
			$sums[$cohortId][$period]['count'] = ($sums[$cohortId][$period]['count'] ?? 0) + 1;
		}

		$periodKeys = array_map('strval', array_keys($periods));
		sort($periodKeys, SORT_NATURAL);

		$rows = [];
		$cells = [];
		foreach (array_keys($sums) as $cohortId) {
			$cohortId = (string)$cohortId;
			$rows[] = ['id' => $cohortId, 'label' => ($names[$cohortId] ?? $cohortId)];
			foreach ($sums[$cohortId] as $period => $tally) {
				$cells[$cohortId][(string)$period] = round($tally['sum'] / $tally['count'], 2);
			}
		}

		usort($rows, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

		return [
			'rows'    => $rows,
			'columns' => array_map(static fn (string $period): array => ['key' => $period, 'label' => $period], $periodKeys),
			'cells'   => $cells,
		];
	}//end build()
}//end class
