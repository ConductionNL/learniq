<?php

/**
 * Learniq enrolment forecast matrix
 *
 * Turns the rates or the intake of one enrolment-forecast scenario into the
 * `{ rows, columns, cells }` answer the shared data-matrix widget reads, and
 * writes one edited cell back into the scenario. The rows of both matrices
 * live inside the scenario record, so the widget reads and saves through the
 * app's endpoint instead of through row records.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use InvalidArgumentException;
use OCP\IL10N;

/**
 * Reads and edits the two editable matrices of an enrolment-forecast scenario.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
class EnrolmentForecastMatrix {

	/**
	 * The editable columns per part: column key => the value kind.
	 *
	 * A `rate` is a share from 0 to 1, a `count` a whole number of learners.
	 */
	private const COLUMNS = [
		'rates'  => [
			'upRate'     => 'rate',
			'repeatRate' => 'rate',
			'leaveRate'  => 'rate',
		],
		'intake' => ['expected' => 'count'],
	];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translates the column labels.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The matrix of one part of a scenario.
	 *
	 * Row ids are the index of the entry in the scenario's array, as the old
	 * view used them; the label is the programme name, with the programme year
	 * for the rates. The cells are keyed by that index, which PHP stores as an
	 * int; a JSON list read as `cells[rowId]` in the browser gives the same cell.
	 *
	 * @param array<string,mixed> $scenario       The scenario record.
	 * @param string              $part           `rates` or `intake`.
	 * @param array<string,string> $programmeNames Programme id => name.
	 *
	 * @return array{rows: list<array{id: string, label: string}>, columns: list<array<string, string>>, cells: array<int, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When the part is unknown.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function matrix(array $scenario, string $part, array $programmeNames): array {
		$columns = $this->columnsOf(part: $part);
		$rows    = [];
		$cells   = [];
		foreach (array_values((array) ($scenario[$part] ?? [])) as $index => $entry) {
			$entry        = (array) $entry;
			$programmeId  = (string) ($entry['programmeId'] ?? '');
			$label        = $programmeNames[$programmeId] ?? $programmeId;
			if ($part === 'rates' && isset($entry['programmeYear']) === true) {
				$label .= ' '.(string) $entry['programmeYear'];
			}

			$rows[] = ['id' => (string) $index, 'label' => $label];
			foreach (array_keys($columns) as $key) {
				$cells[(string) $index][$key] = $entry[$key] ?? null;
			}
		}

		return [
			'rows'    => $rows,
			'columns' => array_map(fn (string $key): array => ['key' => $key, 'label' => $this->labelOf(key: $key)], array_keys($columns)),
			'cells'   => $cells,
		];

	}//end matrix()

	/**
	 * The scenario with one cell of one part set to a new value.
	 *
	 * @param array<string,mixed> $scenario The scenario record.
	 * @param string              $part     `rates` or `intake`.
	 * @param string              $row      The row id (the entry's index).
	 * @param string              $column   The column key.
	 * @param mixed               $value    The new value.
	 *
	 * @return array<string,mixed> The scenario with the cell written.
	 *
	 * @throws InvalidArgumentException When the part, row, column or value is not valid.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function withCell(array $scenario, string $part, string $row, string $column, mixed $value): array {
		$columns = $this->columnsOf(part: $part);
		if (isset($columns[$column]) === false) {
			throw new InvalidArgumentException('Unknown column: '.$column);
		}

		$entries = array_values((array) ($scenario[$part] ?? []));
		if (ctype_digit($row) === false || isset($entries[(int) $row]) === false) {
			throw new InvalidArgumentException('Unknown row: '.$row);
		}

		$entry            = (array) $entries[(int) $row];
		$entry[$column]   = $this->valueOf(kind: $columns[$column], value: $value);
		$entries[(int) $row] = $entry;
		$scenario[$part]  = $entries;

		return $scenario;

	}//end withCell()

	/**
	 * The translated label of a column, as the old page showed it.
	 *
	 * @param string $key The column key.
	 *
	 * @return string The label.
	 */
	private function labelOf(string $key): string {
		return match ($key) {
			'upRate' => $this->l10n->t('Moves up'),
			'repeatRate' => $this->l10n->t('Repeats'),
			'leaveRate' => $this->l10n->t('Leaves'),
			default => $this->l10n->t('Expected learners'),
		};
	}//end labelOf()

	/**
	 * The editable columns of a part.
	 *
	 * @param string $part `rates` or `intake`.
	 *
	 * @return array<string,string> Column key => value kind.
	 *
	 * @throws InvalidArgumentException When the part is unknown.
	 */
	private function columnsOf(string $part): array {
		if (isset(self::COLUMNS[$part]) === false) {
			throw new InvalidArgumentException('Unknown part: '.$part);
		}

		return self::COLUMNS[$part];

	}//end columnsOf()

	/**
	 * A cell value checked against its kind.
	 *
	 * @param string $kind  `rate` or `count`.
	 * @param mixed  $value The value as sent.
	 *
	 * @return float|int The value to store.
	 *
	 * @throws InvalidArgumentException When the value does not fit the kind.
	 */
	private function valueOf(string $kind, mixed $value): float|int {
		if (is_numeric($value) === false) {
			throw new InvalidArgumentException('A number is required.');
		}

		if ($kind === 'rate') {
			$rate = (float) $value;
			if ($rate < 0.0 || $rate > 1.0) {
				throw new InvalidArgumentException('A rate is a share from 0 to 1.');
			}

			return $rate;
		}

		$count = (float) $value;
		if ($count < 0 || floor($count) !== $count) {
			throw new InvalidArgumentException('An intake is a whole number of learners, 0 or more.');
		}

		return (int) $count;

	}//end valueOf()
}//end class
