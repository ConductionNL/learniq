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
	 * The most learners one intake cell may hold.
	 */
	private const MAX_INTAKE = 100000;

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
	 * @param array<string,mixed>       $scenario The scenario record.
	 * @param EnrolmentForecastPartRead $read     The part and the programme names.
	 *
	 * @return array{rows: list<array{id: string, label: string}>, columns: list<array<string, string>>, cells: array<string, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When the part is unknown.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function matrix(array $scenario, EnrolmentForecastPartRead $read): array {
		$columns = $this->columnsOf(part: $read->part);
		$prefix  = (string) ($scenario['id'] ?? '').':';
		$rows    = [];
		$cells   = [];
		foreach (array_values((array) ($scenario[$read->part] ?? [])) as $index => $entry) {
			$rows[] = ['id' => $prefix.$index, 'label' => $this->rowLabel(entry: (array) $entry, read: $read)];
			foreach (array_keys($columns) as $key) {
				$cells[$prefix.$index][$key] = ((array) $entry)[$key] ?? null;
			}
		}

		$list = [];
		foreach (array_keys($columns) as $key) {
			$list[] = ['key' => $key, 'label' => $this->labelOf(key: $key)];
		}

		return ['rows' => $rows, 'columns' => $list, 'cells' => $cells];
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
		$result = (array) ($scenario['result'] ?? []);
		if ($part === 'years') {
			return $this->years(entries: (array) ($result['programmeYears'] ?? []));
		}

		if ($part === 'subjects') {
			return $this->subjects(entries: (array) ($result['subjects'] ?? []));
		}

		throw new InvalidArgumentException('Unknown part: '.$part);
	}//end result()

	/**
	 * The stored forecast of a scenario as CSV, in the columns the old page exported.
	 *
	 * Every cell is quoted, a quote inside a value is doubled, and a value that a
	 * spreadsheet would read as a formula gets a leading quote.
	 *
	 * @param array<string,mixed> $scenario The scenario record, with its `result`.
	 *
	 * @return string The CSV text, a header row first.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function csv(array $scenario): string {
		$text = [];
		foreach ($this->csvLines(scenario: $scenario) as $line) {
			$text[] = implode(',', array_map(fn ($cell): string => $this->csvCell(value: (string) $cell), $line));
		}

		return implode("\n", $text);
	}//end csv()

	/**
	 * The scenario with one cell of one part set to a new value.
	 *
	 * @param array<string,mixed>        $scenario The scenario record.
	 * @param EnrolmentForecastCellEdit $edit     The cell and its new value.
	 *
	 * @return array<string,mixed> The scenario with the cell written.
	 *
	 * @throws InvalidArgumentException When the part, row, column or value is not valid.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function withCell(array $scenario, EnrolmentForecastCellEdit $edit): array {
		$columns = $this->columnsOf(part: $edit->part);
		if (isset($columns[$edit->column]) === false) {
			throw new InvalidArgumentException('Unknown column: '.$edit->column);
		}

		$entries = array_values((array) ($scenario[$edit->part] ?? []));
		if (ctype_digit($edit->row) === false || isset($entries[(int) $edit->row]) === false) {
			throw new InvalidArgumentException('Unknown row: '.$edit->row);
		}

		$entry = (array) $entries[(int) $edit->row];
		$entry[$edit->column]      = $this->valueOf(kind: $columns[$edit->column], value: $edit->value);
		$entries[(int) $edit->row] = $entry;
		$scenario[$edit->part]     = $entries;

		return $scenario;
	}//end withCell()

	/**
	 * The label of one row of the rates or the intake.
	 *
	 * @param array<string,mixed>       $entry The entry of the part.
	 * @param EnrolmentForecastPartRead $read  The part and the programme names.
	 *
	 * @return string The programme name (its id when unnamed), with the programme year for the rates.
	 */
	private function rowLabel(array $entry, EnrolmentForecastPartRead $read): string {
		$programmeId = (string) ($entry['programmeId'] ?? '');
		$label       = $read->programmeNames[$programmeId] ?? $programmeId;
		if ($read->part === 'rates' && isset($entry['programmeYear']) === true) {
			$label .= ' '.(string) $entry['programmeYear'];
		}

		return $label;
	}//end rowLabel()

	/**
	 * The learners and groups per programme year as a matrix.
	 *
	 * @param array<int,mixed> $entries The `programmeYears` of the stored result.
	 *
	 * @return array{rows: list<array{id: string, label: string}>, columns: list<array<string, string>>, cells: array<string, array<string, mixed>>}
	 */
	private function years(array $entries): array {
		$rows  = [];
		$cells = [];
		foreach ($entries as $entry) {
			$entry = (array) $entry;
			$id    = (string) ($entry['programmeId'] ?? '').'-'.(string) ($entry['programmeYear'] ?? '');
			$label = trim((string) ($entry['programmeName'] ?? '').' '.(string) ($entry['programmeYear'] ?? ''));

			$rows[]     = ['id' => $id, 'label' => $label];
			$cells[$id] = $this->figures(entry: $entry);
		}

		return [
			'rows'    => $rows,
			'columns' => $this->columnList(labels: ['learners' => $this->l10n->t('Learners'), 'groupsNeeded' => $this->l10n->t('Groups needed')]),
			'cells'   => $cells,
		];
	}//end years()

	/**
	 * The learners and groups per programme year and subject as a matrix.
	 *
	 * @param array<int,mixed> $entries The `subjects` of the stored result.
	 *
	 * @return array{rows: list<array{id: string, label: string}>, columns: list<array<string, string>>, cells: array<string, array<string, mixed>>}
	 */
	private function subjects(array $entries): array {
		$rows  = [];
		$cells = [];
		foreach ($entries as $entry) {
			$entry = (array) $entry;
			$id    = (string) ($entry['programmeId'] ?? '').'-'.(string) ($entry['programmeYear'] ?? '').'-'.(string) ($entry['courseId'] ?? '');
			$label = trim((string) ($entry['programmeName'] ?? '').' '.(string) ($entry['programmeYear'] ?? '')).', '.(string) ($entry['courseName'] ?? '');

			$rows[]     = ['id' => $id, 'label' => $label];
			$cells[$id] = $this->figures(entry: $entry) + ['estimate' => $this->estimateText(entry: $entry)];
		}

		$labels = ['learners' => $this->l10n->t('Learners'), 'estimate' => $this->l10n->t('Estimate'), 'groupsNeeded' => $this->l10n->t('Groups needed')];

		return ['rows' => $rows, 'columns' => $this->columnList(labels: $labels), 'cells' => $cells];
	}//end subjects()

	/**
	 * The learners and groups of one entry of the stored result.
	 *
	 * @param array<string,mixed> $entry The entry.
	 *
	 * @return array<string,mixed>
	 */
	private function figures(array $entry): array {
		return [
			'learners'     => $entry['learners'] ?? null,
			'groupsNeeded' => $entry['groupsNeeded'] ?? null,
		];
	}//end figures()

	/**
	 * Whether the numbers of a subject are estimated, in words.
	 *
	 * @param array<string,mixed> $entry The subject entry.
	 *
	 * @return string The translated word, or an empty string.
	 */
	private function estimateText(array $entry): string {
		if (($entry['isEstimated'] ?? false) === true) {
			return $this->l10n->t('estimated');
		}

		return '';
	}//end estimateText()

	/**
	 * Column keys and labels as the matrix answer lists them.
	 *
	 * @param array<string,string> $labels Column key => label.
	 *
	 * @return list<array{key: string, label: string}>
	 */
	private function columnList(array $labels): array {
		$list = [];
		foreach ($labels as $key => $label) {
			$list[] = ['key' => (string) $key, 'label' => $label];
		}

		return $list;
	}//end columnList()

	/**
	 * The lines of the CSV: a header, then a line per programme year and per subject.
	 *
	 * @param array<string,mixed> $scenario The scenario record, with its `result`.
	 *
	 * @return list<list<mixed>>
	 */
	private function csvLines(array $scenario): array {
		$result = (array) ($scenario['result'] ?? []);
		$name   = (string) ($result['scenario'] ?? ($scenario['name'] ?? ''));
		$lines  = [['scenario', 'programme', 'year', 'subject', 'learners', 'estimated', 'groups']];
		foreach ((array) ($result['programmeYears'] ?? []) as $row) {
			$row     = (array) $row;
			$lines[] = [$name, $row['programmeName'] ?? '', $row['programmeYear'] ?? '', '', $row['learners'] ?? '', '', $row['groupsNeeded'] ?? ''];
		}

		foreach ((array) ($result['subjects'] ?? []) as $row) {
			$row     = (array) $row;
			$lines[] = [
				$name,
				$row['programmeName'] ?? '',
				$row['programmeYear'] ?? '',
				$row['courseName'] ?? '',
				$row['learners'] ?? '',
				$this->estimatedWord(row: $row),
				$row['groupsNeeded'] ?? '',
			];
		}

		return $lines;
	}//end csvLines()

	/**
	 * Whether a subject of the CSV is estimated, as the old export wrote it.
	 *
	 * @param array<string,mixed> $row The subject entry.
	 *
	 * @return string `yes`, or an empty string.
	 */
	private function estimatedWord(array $row): string {
		if (($row['isEstimated'] ?? false) === true) {
			return 'yes';
		}

		return '';
	}//end estimatedWord()

	/**
	 * One CSV cell: quoted, with a formula-looking value neutralised.
	 *
	 * @param string $value The cell as text.
	 *
	 * @return string The quoted cell.
	 */
	private function csvCell(string $value): string {
		if ($value !== '' && strpos('=+-@', $value[0]) !== false) {
			$value = "'".$value;
		}

		return '"'.str_replace('"', '""', $value).'"';
	}//end csvCell()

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
			return $this->rateOf(value: (float) $value);
		}

		return $this->countOf(value: (float) $value);
	}//end valueOf()

	/**
	 * A rate: a share from 0 to 1.
	 *
	 * @param float $value The value as sent.
	 *
	 * @return float The rate.
	 *
	 * @throws InvalidArgumentException When the value is outside 0 to 1.
	 */
	private function rateOf(float $value): float {
		if ($value < 0.0 || $value > 1.0) {
			throw new InvalidArgumentException('A rate is a share from 0 to 1.');
		}

		return $value;
	}//end rateOf()

	/**
	 * An intake: a whole number of learners, 0 up to the limit.
	 *
	 * @param float $value The value as sent.
	 *
	 * @return int The count.
	 *
	 * @throws InvalidArgumentException When the value is not a whole number in range.
	 */
	private function countOf(float $value): int {
		if ($value < 0 || $value > self::MAX_INTAKE || floor($value) !== $value) {
			throw new InvalidArgumentException('An intake is a whole number of learners, 0 or more.');
		}

		return (int) $value;
	}//end countOf()
}//end class
