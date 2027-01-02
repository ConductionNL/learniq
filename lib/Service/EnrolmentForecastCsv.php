<?php

/**
 * Learniq enrolment forecast CSV
 *
 * Writes the stored forecast of a scenario as CSV text.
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

/**
 * Writes the stored forecast of a scenario as CSV text.
 *
 * Every cell is quoted, a quote inside a value is doubled, and a value that a
 * spreadsheet would read as a formula gets a leading quote.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
final class EnrolmentForecastCsv {

	/**
	 * The stored forecast of a scenario as CSV, in the columns the old page exported.
	 *
	 * @param array<string,mixed> $scenario The scenario record, with its `result`.
	 *
	 * @return string The CSV text, a header row first.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	public function render(array $scenario): string {
		$text = [];
		foreach ($this->csvLines(scenario: $scenario) as $line) {
			$text[] = implode(',', array_map(fn ($cell): string => $this->csvCell(value: (string) $cell), $line));
		}

		return implode("\n", $text);
	}//end render()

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
		$header = [['scenario', 'programme', 'year', 'subject', 'learners', 'estimated', 'groups']];
		$years  = $this->yearLines(name: $name, rows: (array) ($result['programmeYears'] ?? []));

		return array_merge($header, $years, $this->subjectLines(name: $name, rows: (array) ($result['subjects'] ?? [])));
	}//end csvLines()
	/**
	 * The CSV lines of the programme years.
	 *
	 * @param string           $name The scenario name.
	 * @param array<int,mixed> $rows The `programmeYears` of the stored result.
	 *
	 * @return list<list<mixed>>
	 */
	private function yearLines(string $name, array $rows): array {
		$lines = [];
		foreach ($rows as $row) {
			$row     = (array) $row;
			$lines[] = [$name, $row['programmeName'] ?? '', $row['programmeYear'] ?? '', '', $row['learners'] ?? '', '', $row['groupsNeeded'] ?? ''];
		}

		return $lines;
	}//end yearLines()
	/**
	 * The CSV lines of the subjects.
	 *
	 * @param string           $name The scenario name.
	 * @param array<int,mixed> $rows The `subjects` of the stored result.
	 *
	 * @return list<list<mixed>>
	 */
	private function subjectLines(string $name, array $rows): array {
		$lines = [];
		foreach ($rows as $row) {
			$lines[] = $this->subjectLine(name: $name, row: (array) $row);
		}

		return $lines;
	}//end subjectLines()

	/**
	 * The CSV line of one subject.
	 *
	 * @param string              $name The scenario name.
	 * @param array<string,mixed> $row  The subject entry.
	 *
	 * @return list<mixed>
	 */
	private function subjectLine(string $name, array $row): array {
		return [
			$name,
			$row['programmeName'] ?? '',
			$row['programmeYear'] ?? '',
			$row['courseName'] ?? '',
			$row['learners'] ?? '',
			$this->estimatedWord(row: $row),
			$row['groupsNeeded'] ?? '',
		];
	}//end subjectLine()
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
}//end class
