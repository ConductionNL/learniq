<?php

/**
 * Learniq Curriculum Coverage Matrix Builder
 *
 * Lays one framework's CurriculumCoverage rows out as the read-only coverage
 * matrix (goals as rows under their domain, years as columns, planned and
 * assessed worded in each cell) and as the gap list per subject and year. It
 * computes no coverage itself: the rows come from the rollup.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * Builds the coverage matrix and the gap list of one framework.
 *
 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
 */
class CurriculumCoverageMatrixBuilder {

	/**
	 * Constructor.
	 *
	 * @param CurriculumGoalOutline $outline The goal outline reader.
	 *
	 * @return void
	 */
	public function __construct(private readonly CurriculumGoalOutline $outline) {
	}//end __construct()

	/**
	 * The matrix of one framework and subject selection.
	 *
	 * @param array<int, array<string, mixed>> $goals        The framework's Competency rows.
	 * @param array<int, array<string, mixed>> $coverageRows The framework's CurriculumCoverage rows.
	 * @param string                           $subjectKey   'all', 'none' or a Course uuid.
	 * @param array<string, string>            $labels       Translated words: plannedAssessed, planned, assessed, notCovered, allYears.
	 *
	 * @return array{rows: array<int, array<string, string>>, columns: array<int, array<string, string>>, cells: array<string, array<string, string>>}
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
	 */
	public function matrix(array $goals, array $coverageRows, string $subjectKey, array $labels): array {
		$selected = array_values(array_filter(
			$coverageRows,
			fn (array $row): bool => $this->inSelection(row: $row, subjectKey: $subjectKey)
		));
		$years    = $this->years(rows: $selected);
		$columns  = $this->columns(years: $years, labels: $labels);
		$detail   = $this->details(rows: $selected);
		$inYear   = $this->goalsPerYear(rows: $selected);
		$ordered  = $this->outline->orderedGoals(goals: $goals);

		$yearOfColumn = [];
		if ($years === []) {
			$yearOfColumn['all'] = null;
		}

		foreach ($years as $year) {
			$yearOfColumn['y:'.$year] = $year;
		}

		$rows  = [];
		$cells = [];
		foreach ($this->shownLeaves(ordered: $ordered, detail: $detail) as $node) {
			$rows[] = ['id' => $node['id'], 'label' => $node['text'], 'group' => $node['group']];
			foreach ($yearOfColumn as $key => $year) {
				$applies = $year === null || isset($inYear[$year][$node['id']]) === true;
				$cells[$node['id']][$key] = '';
				if ($applies === true) {
					$cells[$node['id']][$key] = $this->word(entry: ($detail[$node['id']] ?? null), labels: $labels);
				}
			}
		}

		return ['rows' => $rows, 'columns' => $columns, 'cells' => $cells];
	}//end matrix()

	/**
	 * Whether a coverage row belongs to a subject selection.
	 *
	 * @param array<string, mixed> $row        A CurriculumCoverage row.
	 * @param string               $subjectKey 'all', 'none' or a Course uuid.
	 *
	 * @return bool
	 */
	private function inSelection(array $row, string $subjectKey): bool {
		if ($subjectKey === 'all' || $subjectKey === '') {
			return ($row['subjectScope'] ?? '') === 'all';
		}

		if ($subjectKey === 'none') {
			return ($row['subjectScope'] ?? '') === 'none';
		}

		return ($row['subjectScope'] ?? '') === 'subject' && (string) ($row['subjectId'] ?? '') === $subjectKey;
	}//end inSelection()

	/**
	 * Whether a coverage row is for one year, not the all-years row.
	 *
	 * @param array<string, mixed> $row A CurriculumCoverage row.
	 *
	 * @return bool
	 */
	private function isYearRow(array $row): bool {
		return is_string($row['year'] ?? null) === true && $row['year'] !== '';
	}//end isYearRow()

	/**
	 * The year labels of the selected rows in natural order.
	 *
	 * @param array<int, array<string, mixed>> $rows The selected coverage rows.
	 *
	 * @return array<int, string>
	 */
	private function years(array $rows): array {
		$years = [];
		foreach ($rows as $row) {
			if ($this->isYearRow(row: $row) === true) {
				$years[(string) $row['year']] = (string) $row['year'];
			}
		}

		$years = array_values($years);
		usort($years, static fn (string $left, string $right): int => strnatcasecmp($left, $right));

		return $years;
	}//end years()

	/**
	 * The matrix columns: one per year, or one for all years when there are none.
	 *
	 * @param array<int, string>    $years  The year labels.
	 * @param array<string, string> $labels The translated words.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function columns(array $years, array $labels): array {
		if ($years === []) {
			return [['key' => 'all', 'label' => (string) ($labels['allYears'] ?? '')]];
		}

		return array_map(static fn (string $year): array => ['key' => 'y:'.$year, 'label' => $year], $years);
	}//end columns()

	/**
	 * The all-years row's goal entries, by goal id.
	 *
	 * @param array<int, array<string, mixed>> $rows The selected coverage rows.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function details(array $rows): array {
		$details = [];
		foreach ($rows as $row) {
			if ($this->isYearRow(row: $row) === true) {
				continue;
			}

			foreach ((array) ($row['goals'] ?? []) as $entry) {
				$details[(string) ($entry['competencyId'] ?? '')] = (array) $entry;
			}
		}

		return $details;
	}//end details()

	/**
	 * The goals each year row covers, by year.
	 *
	 * @param array<int, array<string, mixed>> $rows The selected coverage rows.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private function goalsPerYear(array $rows): array {
		$perYear = [];
		foreach ($rows as $row) {
			if ($this->isYearRow(row: $row) === false) {
				continue;
			}

			foreach ((array) ($row['goals'] ?? []) as $entry) {
				$perYear[(string) $row['year']][(string) ($entry['competencyId'] ?? '')] = true;
			}
		}

		return $perYear;
	}//end goalsPerYear()

	/**
	 * The leaf goals the total row has an entry for, in tree order.
	 *
	 * @param array<int, array<string, mixed>>         $ordered The goals in tree order.
	 * @param array<string, array<string, mixed>>      $detail  The total row's entries.
	 *
	 * @return array<int, array{id: string, text: string, group: string, isLeaf: bool, parentId: string}>
	 */
	private function shownLeaves(array $ordered, array $detail): array {
		return array_values(array_filter(
			$ordered,
			static fn (array $node): bool => $node['isLeaf'] === true && isset($detail[$node['id']]) === true
		));
	}//end shownLeaves()

	/**
	 * The word for a goal's coverage: planned, assessed, both or neither.
	 *
	 * @param array<string, mixed>|null $entry  The goal's entry from a coverage row.
	 * @param array<string, string>     $labels The translated words.
	 *
	 * @return string
	 */
	private function word(?array $entry, array $labels): string {
		$planned  = ($entry['planned'] ?? false) === true;
		$assessed = ($entry['assessed'] ?? false) === true;
		if ($planned === true && $assessed === true) {
			return (string) ($labels['plannedAssessed'] ?? '');
		}

		if ($planned === true) {
			return (string) ($labels['planned'] ?? '');
		}

		if ($assessed === true) {
			return (string) ($labels['assessed'] ?? '');
		}

		return (string) ($labels['notCovered'] ?? '');
	}//end word()

}//end class
