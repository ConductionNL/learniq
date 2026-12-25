<?php

/**
 * Learniq PupilGrades
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The weighted grade average of a pupil row on the list.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

/**
 * The weighted grade average of a pupil row on the list.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */
class PupilGrades {

	/**
	 * Grade-entry states that count towards the average.
	 *
	 * @var array<int, string>
	 */
	private const COUNTING_GRADE_STATES = ['published', 'revised'];

	/**
	 * The weighted average of the counting grades (one decimal, null without
	 * any) and how many of them are insufficient.
	 *
	 * @param list<array<string, mixed>> $entries    The grade entries.
	 * @param list<string>               $skipScales Grade scales that do not count (see countingValue).
	 *
	 * @return array{average: float|null, insufficient: int, insufficientSubjects: int}
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function grades(array $entries, array $skipScales=[]): array {
		$sum = 0.0;
		$weights = 0.0;
		$insufficient = 0;
		foreach ($entries as $entry) {
			$value = $this->countingValue(entry: $entry, skipScales: $skipScales);
			if ($value === null) {
				continue;
			}

			$weight = $this->weightOf(entry: $entry);
			$sum += ($value * $weight);
			$weights += $weight;
			if ($value < PupilList::INSUFFICIENT_BELOW) {
				$insufficient++;
			}
		}

		$average = null;
		if ($weights > 0) {
			$average = round($sum / $weights, 1);
		}

		$bySubject = (new PupilFigures())->subjectAverages(grades: $entries, skipScales: $skipScales);
		$insufficientSubjects = count(array_filter($bySubject, static fn (float $value): bool => $value < PupilList::INSUFFICIENT_BELOW));

		return ['average' => $average, 'insufficient' => $insufficient, 'insufficientSubjects' => $insufficientSubjects];
	}//end grades()

	/**
	 * The numeric value of a grade entry that counts (published or revised), else null.
	 * A grade on one of `skipScales` (a band such as onvoldoende/voldoende/goed) never counts.
	 *
	 * @param array<string, mixed> $entry      The grade entry.
	 * @param list<string>         $skipScales Grade scales whose values are no numbers on 1 to 10.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function countingValue(array $entry, array $skipScales=[]): ?float {
		$value = ($entry['value'] ?? null);
		if ($skipScales !== [] && in_array((string)($entry['gradeScaleId'] ?? ''), $skipScales, true) === true) {
			return null;
		}

		if (in_array($entry['lifecycle'] ?? '', self::COUNTING_GRADE_STATES, true) === false) {
			return null;
		}

		if (is_int($value) === false && is_float($value) === false) {
			return null;
		}

		return (float)$value;
	}//end countingValue()

	/**
	 * The weight of a grade entry: its positive numeric weight, else 1.
	 *
	 * @param array<string, mixed> $entry The grade entry.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function weightOf(array $entry): float {
		$weight = ($entry['weight'] ?? 1);
		if ((is_int($weight) === false && is_float($weight) === false) || $weight <= 0) {
			return 1.0;
		}

		return (float)$weight;
	}//end weightOf()
}//end class
