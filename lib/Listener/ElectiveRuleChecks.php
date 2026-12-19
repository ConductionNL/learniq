<?php

/**
 * Learniq ElectiveRuleChecks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The elective rules of a curriculum plan that need only the choice itself.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

/**
 * Checks a subject choice against a plan's min/max, combination and exclusion rules.
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
 */
class ElectiveRuleChecks {

	/**
	 * MinElectives/maxElectives check.
	 *
	 * @param array<string,mixed> $rules electiveRules block.
	 * @param array<int,mixed> $selected selectedElectiveCourseIds.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
	 */
	public function minMax(array $rules, array $selected): array {
		$errors = [];
		$count = count($selected);

		$min = $rules['minElectives'] ?? null;
		if (is_int($min) === true && $count < $min) {
			$errors[] = sprintf('At least %d elective(s) required (selected %d).', $min, $count);
		}

		$max = $rules['maxElectives'] ?? null;
		if (is_int($max) === true && $count > $max) {
			$errors[] = sprintf('At most %d elective(s) allowed (selected %d).', $max, $count);
		}

		return $errors;
	}//end minMax()

	/**
	 * MandatoryCombinations check — every named combination must be selected in full.
	 *
	 * @param array<string,mixed> $rules electiveRules block.
	 * @param array<int,mixed> $selected selectedElectiveCourseIds.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
	 */
	public function mandatoryCombinations(array $rules, array $selected): array {
		$errors = [];
		$combinations = $rules['mandatoryCombinations'] ?? [];
		if (is_array($combinations) === false) {
			return $errors;
		}

		foreach ($combinations as $combination) {
			$error = $this->combinationError(combination: $combination, selected: $selected);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}//end mandatoryCombinations()

	/**
	 * What one mandatory combination misses, or null when it is selected in full or is no combination.
	 *
	 * @param mixed            $combination The named combination.
	 * @param array<int,mixed> $selected    selectedElectiveCourseIds.
	 *
	 * @return string|null
	 */
	private function combinationError(mixed $combination, array $selected): ?string {
		if (is_array($combination) === false || count($combination) === 0) {
			return null;
		}

		$missing = array_values(array_diff($combination, $selected));
		if (count($missing) > 0) {
			return sprintf('Mandatory combination not fully selected: missing %s.', implode(', ', $missing));
		}

		return null;
	}//end combinationError()

	/**
	 * MutuallyExclusive check — at most one course per named set.
	 *
	 * @param array<string,mixed> $rules electiveRules block.
	 * @param array<int,mixed> $selected selectedElectiveCourseIds.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
	 */
	public function mutuallyExclusive(array $rules, array $selected): array {
		$errors = [];
		$groups = $rules['mutuallyExclusive'] ?? [];
		if (is_array($groups) === false) {
			return $errors;
		}

		foreach ($groups as $group) {
			if (is_array($group) === false) {
				continue;
			}

			$chosen = array_values(array_intersect($group, $selected));
			if (count($chosen) > 1) {
				$errors[] = sprintf('Mutually exclusive courses selected together: %s.', implode(', ', $chosen));
			}
		}

		return $errors;
	}//end mutuallyExclusive()
}//end class
