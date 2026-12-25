<?php

/**
 * Learniq GradeScaleRuleReader
 *
 * Reads the rule of a stored GradeScale object.
 *
 * @category Grading
 * @package  OCA\Learniq\Grading
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grading/spec.md#requirement-the-scale-decides-how-a-final-grade-is-rounded-and-whether-it-passes
 */

declare(strict_types=1);

namespace OCA\Learniq\Grading;

/**
 * Builds the rule of a stored GradeScale object.
 *
 * @spec exclude Structural helper, the requirement is on GradeScaleRule.
 */
class GradeScaleRuleReader {
	/**
	 * The rule of a stored GradeScale.
	 *
	 * @param array<string, mixed> $scale The GradeScale object.
	 *
	 * @return GradeScaleRule
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-the-scale-decides-how-a-final-grade-is-rounded-and-whether-it-passes
	 */
	public function fromScale(array $scale): GradeScaleRule {
		$threshold = null;
		if (is_numeric($scale['passThreshold'] ?? null) === true) {
			$threshold = (float) $scale['passThreshold'];
		}

		$bands = [];
		foreach ((array) ($scale['bands'] ?? []) as $band) {
			if (is_array($band) === true) {
				$bands[] = $band;
			}
		}

		return new GradeScaleRule(
			kind: (string) ($scale['kind'] ?? 'numeric'),
			passThreshold: $threshold,
			roundingRule: (string) ($scale['roundingRule'] ?? 'none'),
			bands: $bands
		);
	}//end fromScale()
}//end class
