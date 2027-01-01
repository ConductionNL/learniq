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
	 * A row id is `<scenario id>:<index of the entry>`, so a cell edit names its
	 * scenario: the widget's save call carries the row id and no page token.
	 * The label is the programme name, with the programme year for the rates.
	 *
	 * @param array<string,mixed> $scenario       The scenario record.
	 * @param string              $part           `rates` or `intake`.
	 * @param array<string,string> $programmeNames Programme id => name.
	 *
	 * @return array{rows: list<array{id: string, label: string}>, columns: list<array<string, string>>, cells: array<string, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When the part is unknown.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function matrix(array $scenario, string $part, array $programmeNames): array {
		$columns = $this->columnsOf(part: $part);
		$prefix  = (string) ($scenario['id'] ?? '').':';
		$rows    = [];
		$cells   = [];
		foreach (array_values((array) ($scenario[$part] ?? [])) as $index => $entry) {
			$entry        = (array) $entry;
			$programmeId  = (string) ($entry['programmeId'] ?? '');
			$label        = $programmeNames[$programmeId] ?? $programmeId;
			if ($part === 'rates' && isset($entry['programmeYear']) === true) {
				$label .= ' '.(string) $entry['programmeYear'];
			}

			$rows[] = ['id' => $prefix.$index, 'label' => $label];
			foreach (array_keys($columns) as $key) {
				$cells[$prefix.$index][$key] = $entry[$key] ?? null;
			}
		}

		return [
			'rows'    => $rows,
			'columns' => array_map(fn (string $key): array => ['key' => $key, 'label' => $this->labelOf(key: $key)], array_keys($columns)),
			'cells'   => $cells,
		];

	}//end matrix()

	/**
	 * The stored forecast of a scenario as a read-only matrix.
	 *
	 * `years` lists the learners and groups per programme year, `subjects` the
	 * same per programme year and subject; a subject whose numbers are estimated
	 * says so in its Estimate column. A scenario that was never computed gives
	 * an empty matrix with its columns.
	 *
	 * @param array<string,mixed> $scenario The scenario record, with its `result`.
	 * @param string              $part     `years` or `subjects`.
	 *
	 * @return array{rows: list<array{id: string, label: string}>, columns: list<array<string, string>>, cells: array<string, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When the part is unknown.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function result(array $scenario, string $part): array {
		if ($part !== 'years' && $part !== 'subjects') {
			throw new InvalidArgumentException('Unknown part: '.$part);
		}

		$result  = (array) ($scenario['result'] ?? []);
		$entries = (array) ($result['programmeYears'] ?? []);
		$columns = ['learners' => $this->l10n->t('Learners'), 'groupsNeeded' => $this->l10n->t('Groups needed')];
		if ($part === 'subjects') {
			$entries = (array) ($result['subjects'] ?? []);
			$columns = ['learners' => $this->l10n->t('Learners'), 'estimate' => $this->l10n->t('Estimate'), 'groupsNeeded' => $this->l10n->t('Groups needed')];
		}

		$rows  = [];
		$cells = [];
		foreach ($entries as $entry) {
			$entry = (array) $entry;
			$id    = (string) ($entry['programmeId'] ?? '').'-'.(string) ($entry['programmeYear'] ?? '');
			$label = trim((string) ($entry['programmeName'] ?? '').' '.(string) ($entry['programmeYear'] ?? ''));
			if ($part === 'subjects') {
				$id   .= '-'.(string) ($entry['courseId'] ?? '');
				$label .= ', '.(string) ($entry['courseName'] ?? '');
			}

			$rows[]     = ['id' => $id, 'label' => $label];
			$cells[$id] = [
				'learners'     => $entry['learners'] ?? null,
				'groupsNeeded' => $entry['groupsNeeded'] ?? null,
			];
			if ($part === 'subjects') {
				$cells[$id]['estimate'] = '';
				if (($entry['isEstimated'] ?? false) === true) {
					$cells[$id]['estimate'] = $this->l10n->t('estimated');
				}
			}
		}

		$columnList = [];
		foreach ($columns as $key => $label) {
			$columnList[] = ['key' => $key, 'label' => $label];
		}

		return ['rows' => $rows, 'columns' => $columnList, 'cells' => $cells];
	}//end result()

	/**
	 * The stored forecast of a scenario as CSV, in the columns the old page exported.
	 *
	 * Every cell is quoted; a quote inside a value is doubled.
	 *
	 * @param array<string,mixed> $scenario The scenario record, with its `result`.
	 *
	 * @return string The CSV text, a header row first.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function csv(array $scenario): string {
		$result = (array) ($scenario['result'] ?? []);
		$name   = (string) ($result['scenario'] ?? ($scenario['name'] ?? ''));
		$lines  = [['scenario', 'programme', 'year', 'subject', 'learners', 'estimated', 'groups']];
		foreach ((array) ($result['programmeYears'] ?? []) as $row) {
			$row     = (array) $row;
			$lines[] = [$name, $row['programmeName'] ?? '', $row['programmeYear'] ?? '', '', $row['learners'] ?? '', '', $row['groupsNeeded'] ?? ''];
		}

		foreach ((array) ($result['subjects'] ?? []) as $row) {
			$row       = (array) $row;
			$estimated = '';
			if (($row['isEstimated'] ?? false) === true) {
				$estimated = 'yes';
			}

			$lines[] = [
				$name,
				$row['programmeName'] ?? '',
				$row['programmeYear'] ?? '',
				$row['courseName'] ?? '',
				$row['learners'] ?? '',
				$estimated,
				$row['groupsNeeded'] ?? '',
			];
		}

		$text = [];
		foreach ($lines as $line) {
			$quoted = array_map(static fn ($cell): string => '"'.str_replace('"', '""', (string) $cell).'"', $line);
			$text[] = implode(',', $quoted);
		}

		return implode("\n", $text);
	}//end csv()

	/**
	 * The scenario with one cell of one part set to a new value.
	 *
	 * @param array<string,mixed> $scenario The scenario record.
	 * @param string              $part     `rates` or `intake`.
	 * @param string              $row      The entry's index in the part.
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
