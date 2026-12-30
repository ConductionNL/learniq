<?php

/**
 * Tests for NextMarkEffect: the arithmetic of what the next mark does.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Grading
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
 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Grading;

use OCA\Learniq\Grading\NextMarkEffect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Grading\NextMarkEffect::class)]
class NextMarkEffectTest extends TestCase {

	/**
	 * Without any weight there is no average and no mark needed; a next mark
	 * that does not count needs nothing either.
	 *
	 * @return void
	 */
	public function testWithoutWeightThereIsNoAverageAndNoMarkNeeded(): void {
		$empty = new NextMarkEffect(weightedSum: 0.0, weightTotal: 0.0);
		self::assertNull($empty->average());
		self::assertNull($empty->markNeeded(passMark: 5.5, weight: 1.0));

		$failing = new NextMarkEffect(weightedSum: 10.0, weightTotal: 2.0);
		self::assertSame(5.0, $failing->average());
		self::assertNull($failing->markNeeded(passMark: 5.5, weight: 0.0));
		self::assertSame(6.5, $failing->markNeeded(passMark: 5.5, weight: 1.0));
	}//end testWithoutWeightThereIsNoAverageAndNoMarkNeeded()

	/**
	 * Fenna holds 5.4 over a weight of 2; a possible 7.0 with weight 2 lifts it to 6.2, a pass.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grading/spec.md#scenario-a-learner-tries-a-possible-next-mark
	 */
	public function testAPossibleNextMarkShowsTheAverageItWouldBecome(): void {
		$fenna = new NextMarkEffect(weightedSum: 10.8, weightTotal: 2.0);

		self::assertSame(expected: 5.4, actual: $fenna->average());
		self::assertSame(expected: 6.2, actual: $fenna->averageWith(mark: 7.0, weight: 2.0));
		self::assertGreaterThanOrEqual(expected: 5.5, actual: $fenna->averageWith(mark: 7.0, weight: 2.0));
		// The forecast reads the stored sums and never changes them.
		self::assertSame(expected: 5.4, actual: $fenna->average());
	}//end testAPossibleNextMarkShowsTheAverageItWouldBecome()

	/**
	 * Three tries around the centre, kept inside the scale, each with its resulting average.
	 *
	 * @return void
	 */
	public function testTheEffectsListThreeMarksInsideTheScale(): void {
		$fenna = new NextMarkEffect(weightedSum: 10.8, weightTotal: 2.0);

		self::assertSame(
			expected: [
				['mark' => 6.0, 'average' => 5.7],
				['mark' => 7.0, 'average' => 6.2],
				['mark' => 8.0, 'average' => 6.7],
			],
			actual: $fenna->effects(centre: 7.0, weight: 2.0)
		);

		// A centre at the top of the scale slides down so every try is a valid mark.
		$marks = array_column($fenna->effects(centre: 10.0, weight: 1.0), 'mark');
		self::assertSame(expected: [8.0, 9.0, 10.0], actual: $marks);
	}//end testTheEffectsListThreeMarksInsideTheScale()

	/**
	 * A mark that is needed but cannot be reached on the scale is reported as none.
	 *
	 * @return void
	 */
	public function testAnUnreachableMarkNeededIsNone(): void {
		$low = new NextMarkEffect(weightedSum: 4.0, weightTotal: 4.0);

		self::assertNull(actual: $low->markNeeded(passMark: 5.5, weight: 0.5));
		self::assertSame(expected: 1.0, actual: $low->average());
	}//end testAnUnreachableMarkNeededIsNone()
}//end class
