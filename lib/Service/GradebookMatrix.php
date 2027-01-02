<?php

/**
 * Learniq Gradebook Matrix
 *
 * Builds the rows, columns and cells the data-matrix page widget reads for
 * one cohort and one curriculum plan: a row per learner of the cohort, a
 * column per plan component, and the live grade entry's mark per learner and
 * component, in the shape the widget reads: `cells[rowId][columnKey]`.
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
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCP\IUserManager;

/**
 * The gradebook as rows, columns and cells.
 *
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */
class GradebookMatrix {

	/**
	 * Constructor.
	 *
	 * @param IUserManager $users Learner display names.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * Lifecycle states whose entry no longer counts as the learner's mark.
	 */
	private const SUPERSEDED = ['invalidated', 'revised'];

	/**
	 * The matrix of one cohort and plan.
	 *
	 * @param list<mixed>                $learnerIds The cohort's learner user ids.
	 * @param list<array<string, mixed>> $components The plan's components.
	 * @param list<array<string, mixed>> $entries    The grade entries of the cohort and plan.
	 *
	 * @return array{rows: list<array<string, mixed>>, columns: list<array<string, mixed>>, cells: array<string, array<string, float|null>>}
	 *
	 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
	 */
	public function build(array $learnerIds, array $components, array $entries): array {
		$index = $this->liveEntries(entries: $entries);
		$rows = [];
		foreach (array_values(array_unique(array_filter($learnerIds, 'is_string'))) as $learnerId) {
			$name = (string)($this->users->getDisplayName(uid: $learnerId) ?? '');
			$rows[] = ['id' => $learnerId, 'label' => $this->orElse(value: $name, fallback: $learnerId)];
		}

		$columns = [];
		foreach ($components as $component) {
			$key = (string)($component['componentId'] ?? '');
			if ($key === '') {
				continue;
			}

			$label = (string)($component['label'] ?? '');
			$columns[] = ['key' => $key, 'label' => $this->orElse(value: $label, fallback: $key)];
		}

		return ['rows' => $rows, 'columns' => $columns, 'cells' => $this->cells(rows: $rows, columns: $columns, index: $index)];
	}//end build()

	/**
	 * The value, or the fallback when the value is empty.
	 *
	 * @param string $value    The value.
	 * @param string $fallback The fallback.
	 *
	 * @return string
	 */
	private function orElse(string $value, string $fallback): string {
		if ($value === '') {
			return $fallback;
		}

		return $value;
	}//end orElse()

	/**
	 * The entry of each learner and component that still counts, by "learner|component".
	 *
	 * @param list<array<string, mixed>> $entries The grade entries.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function liveEntries(array $entries): array {
		$index = [];
		foreach ($entries as $entry) {
			if (in_array($entry['lifecycle'] ?? '', self::SUPERSEDED, true) === true) {
				continue;
			}

			$index[(string)($entry['learnerId'] ?? '') . '|' . (string)($entry['componentId'] ?? '')] = $entry;
		}

		return $index;
	}//end liveEntries()

	/**
	 * The mark of each row and column; an empty cell is null.
	 *
	 * @param list<array<string, mixed>>         $rows    The rows.
	 * @param list<array<string, mixed>>         $columns The columns.
	 * @param array<string, array<string, mixed>> $index   The live entries.
	 *
	 * @return array<string, array<string, float|null>>
	 */
	private function cells(array $rows, array $columns, array $index): array {
		$cells = [];
		foreach ($rows as $row) {
			foreach ($columns as $column) {
				$entry = $index[$row['id'] . '|' . $column['key']] ?? null;
				$cells[$row['id']][$column['key']] = null;
				if ($entry !== null && is_numeric($entry['value'] ?? null) === true) {
					$cells[$row['id']][$column['key']] = (float)$entry['value'];
				}
			}
		}

		return $cells;
	}//end cells()
}//end class
