<?php

/**
 * Learniq Curriculum Gap List
 *
 * Lists, per subject and year, the goals nothing refers to and the goals taught but never tested.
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
 * Lists, per subject and year, the goals nothing refers to and the goals taught but never tested.
 *
 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
 */
class CurriculumGapList {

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
	 * The gap list: per subject and year, the goals nothing refers to and the goals taught but never tested.
	 *
	 * @param array<int, array<string, mixed>> $goals        The framework's Competency rows.
	 * @param array<int, array<string, mixed>> $coverageRows The framework's CurriculumCoverage rows.
	 * @param array<string, string>            $subjectNames Course uuid to name.
	 * @param array<string, string>            $labels       Translated words: noSubject, allYears.
	 *
	 * @return array<int, array{subject: string, year: string, notCovered: array<int, string>, plannedNotAssessed: array<int, string>}>
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
	 */
	public function build(array $goals, array $coverageRows, array $subjectNames, array $labels): array {
		$names = [];
		foreach ($this->outline->orderedGoals(goals: $goals) as $node) {
			$names[$node['id']] = $node['text'];
		}

		$perSubject = array_values(array_filter(
			$coverageRows,
			static fn (array $row): bool => in_array(needle: ($row['subjectScope'] ?? ''), haystack: ['subject', 'none'], strict: true) === true
		));
		$hasYears   = array_filter($perSubject, fn (array $row): bool => $this->isYearRow(row: $row)) !== [];

		$sections = [];
		foreach ($perSubject as $row) {
			if ($this->isYearRow(row: $row) !== $hasYears) {
				continue;
			}

			$notCovered         = $this->texts(ids: (array) ($row['uncoveredIds'] ?? []), names: $names);
			$plannedNotAssessed = $this->texts(ids: (array) ($row['plannedNotAssessedIds'] ?? []), names: $names);
			if ($notCovered === [] && $plannedNotAssessed === []) {
				continue;
			}

			$year = (string) ($labels['allYears'] ?? '');
			if ($this->isYearRow(row: $row) === true) {
				$year = (string) $row['year'];
			}

			$sections[] = [
				'subject'            => $this->subject(row: $row, subjectNames: $subjectNames, labels: $labels),
				'year'               => $year,
				'notCovered'         => $notCovered,
				'plannedNotAssessed' => $plannedNotAssessed,
			];
		}

		usort($sections, static function (array $left, array $right): int {
			$bySubject = strcmp($left['subject'], $right['subject']);
			if ($bySubject !== 0) {
				return $bySubject;
			}

			return strnatcasecmp($left['year'], $right['year']);
		});

		return $sections;
	}//end build()

	/**
	 * The goal texts for a list of goal ids; an unknown id shows as itself.
	 *
	 * @param array<int, mixed>     $ids   The goal ids.
	 * @param array<string, string> $names Goal id to text.
	 *
	 * @return array<int, string>
	 */
	private function texts(array $ids, array $names): array {
		return array_map(static fn (mixed $id): string => $names[(string) $id] ?? (string) $id, $ids);
	}//end texts()

	/**
	 * The subject a gap section names.
	 *
	 * @param array<string, mixed>  $row          A CurriculumCoverage row.
	 * @param array<string, string> $subjectNames Course uuid to name.
	 * @param array<string, string> $labels       The translated words.
	 *
	 * @return string
	 */
	private function subject(array $row, array $subjectNames, array $labels): string {
		if (($row['subjectScope'] ?? '') === 'none') {
			return (string) ($labels['noSubject'] ?? '');
		}

		$subjectId = (string) ($row['subjectId'] ?? '');
		if ($subjectId === '') {
			return (string) ($labels['noSubject'] ?? '');
		}

		return $subjectNames[$subjectId] ?? $subjectId;
	}//end subject()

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
}//end class
