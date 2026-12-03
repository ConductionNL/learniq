<?php

/**
 * Learniq: what the next mark does to a weighted average.
 *
 * @category Grading
 * @package  OCA\Learniq\Grading
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
 */

declare(strict_types=1);

namespace OCA\Learniq\Grading;

/**
 * Plain arithmetic over a weighted average: the mark the next test needs for
 * the average to reach a pass mark, and the average three marks would give.
 * No I/O, no rounding rules of a scale: marks and averages are written to one
 * decimal, as a report reads them.
 *
 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
 */
final class NextMarkEffect {

	/**
	 * Constructor.
	 *
	 * @param float $weightedSum The marks times their weights, added up.
	 * @param float $weightTotal The weights added up.
	 * @param float $lowest      The lowest mark of the scale.
	 * @param float $highest     The highest mark of the scale.
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function __construct(
		public readonly float $weightedSum,
		public readonly float $weightTotal,
		public readonly float $lowest=1.0,
		public readonly float $highest=10.0,
	) {
	}//end __construct()

	/**
	 * The average now, to one decimal; null without weight.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function average(): ?float {
		if ($this->weightTotal <= 0.0) {
			return null;
		}

		return self::oneDecimal(value: $this->weightedSum / $this->weightTotal);
	}//end average()

	/**
	 * The average after one more mark that counts `$weight` times, to one decimal.
	 *
	 * @param float $mark   The next mark.
	 * @param float $weight How often it counts.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function averageWith(float $mark, float $weight): float {
		return self::oneDecimal(value: ($this->weightedSum + ($mark * $weight)) / ($this->weightTotal + $weight));
	}//end averageWith()

	/**
	 * The lowest mark, to one decimal and rounded up, that lifts the average
	 * to the pass mark; null when the average already passes, when no mark
	 * of the scale reaches it, or without weight.
	 *
	 * @param float $passMark The pass mark.
	 * @param float $weight   How often the next mark counts.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function markNeeded(float $passMark, float $weight): ?float {
		if ($weight <= 0.0 || $this->weightTotal <= 0.0) {
			return null;
		}

		if (($this->weightedSum / $this->weightTotal) >= $passMark) {
			return null;
		}

		$needed = ((($passMark * ($this->weightTotal + $weight)) - $this->weightedSum) / $weight);
		// Up to a tenth, with a margin for float noise (6.0000000001 is 6,0).
		$needed = (ceil(($needed * 10.0) - 1e-9) / 10.0);
		if ($needed > $this->highest) {
			return null;
		}

		return max($needed, $this->lowest);
	}//end markNeeded()

	/**
	 * Three whole marks around a centre, each with the average it gives:
	 * one below, the centre itself and one above, kept on the scale.
	 *
	 * @param float $centre The mark to centre on (rounded to a whole mark).
	 * @param float $weight How often the next mark counts.
	 *
	 * @return array<int, array{mark: float, average: float}>
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function effects(float $centre, float $weight): array {
		$middle = round($centre);
		$middle = min(max($middle, ($this->lowest + 1.0)), ($this->highest - 1.0));

		$effects = [];
		foreach ([$middle - 1.0, $middle, $middle + 1.0] as $mark) {
			$effects[] = ['mark' => $mark, 'average' => $this->averageWith(mark: $mark, weight: $weight)];
		}

		return $effects;
	}//end effects()

	/**
	 * A number to one decimal, halves up (5,125 reads 5,1; 5,875 reads 5,9).
	 *
	 * @param float $value The number.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public static function oneDecimal(float $value): float {
		return round($value + 1e-9, 1);
	}//end oneDecimal()
}//end class
