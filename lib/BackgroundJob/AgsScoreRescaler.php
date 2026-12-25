<?php

/**
 * Learniq AgsScoreRescaler
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Maps an LTI AGS score onto a grade scale's range.
 *
 * @category BackgroundJob
 * @package  OCA\Learniq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\BackgroundJob;

/**
 * Rescales a raw AGS score; leaves it raw when the scale is not a continuous range.
 *
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/specs/grading/spec.md#scenario-an-lti-ags-score-creates-a-traceable-concept-gradeentry
 */
class AgsScoreRescaler {

	/**
	 * The score on the scale's [min, max] range, or as given when the scale
	 * is not numeric or percentage, or lacks a numeric min and max.
	 *
	 * @param float                $scoreGiven   The raw scoreGiven.
	 * @param float                $scoreMaximum The AGS scoreMaximum, above zero.
	 * @param array<string, mixed> $scaleData    The grade scale row.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/specs/grading/spec.md#scenario-an-lti-ags-score-creates-a-traceable-concept-gradeentry
	 */
	public function rescale(float $scoreGiven, float $scoreMaximum, array $scaleData): float {
		if (in_array(($scaleData['kind'] ?? null), ['numeric', 'percentage'], true) === false) {
			return $scoreGiven;
		}

		$min = ($scaleData['min'] ?? null);
		$max = ($scaleData['max'] ?? null);
		if (is_numeric($min) === false || is_numeric($max) === false) {
			return $scoreGiven;
		}

		return (float)$min + (($scoreGiven / $scoreMaximum) * ((float)$max - (float)$min));
	}//end rescale()
}//end class
