<?php

/**
 * Learniq AgsScoreRescaler unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\BackgroundJob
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
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/specs/grading/spec.md#scenario-an-lti-ags-score-creates-a-traceable-concept-gradeentry
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\BackgroundJob;

use OCA\Learniq\BackgroundJob\AgsScoreRescaler;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AgsScoreRescaler::rescale().
 */
class AgsScoreRescalerTest extends TestCase {

	/**
	 * A numeric 1–10 scale maps the AGS fraction onto its range.
	 *
	 * @return void
	 */
	public function testANumericScaleMapsTheScoreOntoItsRange(): void {
		$rescaled = (new AgsScoreRescaler())->rescale(15.0, 20.0, ['kind' => 'numeric', 'min' => 1, 'max' => 10]);

		$this->assertEqualsWithDelta(expected: 7.75, actual: $rescaled, delta: 0.0001);
	}//end testANumericScaleMapsTheScoreOntoItsRange()

	/**
	 * A percentage scale given as numeric strings is rescaled too.
	 *
	 * @return void
	 */
	public function testAPercentageScaleWithStringBoundsIsRescaled(): void {
		$rescaled = (new AgsScoreRescaler())->rescale(3.0, 4.0, ['kind' => 'percentage', 'min' => '0', 'max' => '100']);

		$this->assertEqualsWithDelta(expected: 75.0, actual: $rescaled, delta: 0.0001);
	}//end testAPercentageScaleWithStringBoundsIsRescaled()

	/**
	 * A zero score lands on the scale's minimum and a full score on its maximum.
	 *
	 * @return void
	 */
	public function testTheEndsOfTheAgsRangeLandOnTheEndsOfTheScale(): void {
		$rescaler = new AgsScoreRescaler();
		$scale    = ['kind' => 'numeric', 'min' => 1, 'max' => 10];

		$this->assertEqualsWithDelta(expected: 1.0, actual: $rescaler->rescale(0.0, 50.0, $scale), delta: 0.0001);
		$this->assertEqualsWithDelta(expected: 10.0, actual: $rescaler->rescale(50.0, 50.0, $scale), delta: 0.0001);
	}//end testTheEndsOfTheAgsRangeLandOnTheEndsOfTheScale()

	/**
	 * A letter or pass/fail scale is not a continuous range, so the score stays raw.
	 *
	 * @return void
	 */
	public function testANonRangeScaleLeavesTheScoreRaw(): void {
		$rescaler = new AgsScoreRescaler();

		$this->assertSame(expected: 15.0, actual: $rescaler->rescale(15.0, 20.0, ['kind' => 'letter', 'min' => 1, 'max' => 10]));
		$this->assertSame(expected: 15.0, actual: $rescaler->rescale(15.0, 20.0, ['min' => 1, 'max' => 10]));
	}//end testANonRangeScaleLeavesTheScoreRaw()

	/**
	 * A numeric scale without a numeric min and max leaves the score raw.
	 *
	 * @return void
	 */
	public function testANumericScaleWithoutNumericBoundsLeavesTheScoreRaw(): void {
		$rescaler = new AgsScoreRescaler();

		$this->assertSame(expected: 15.0, actual: $rescaler->rescale(15.0, 20.0, ['kind' => 'numeric', 'max' => 10]));
		$this->assertSame(expected: 15.0, actual: $rescaler->rescale(15.0, 20.0, ['kind' => 'numeric', 'min' => 'low', 'max' => 10]));
		$this->assertSame(expected: 15.0, actual: $rescaler->rescale(15.0, 20.0, ['kind' => 'numeric', 'min' => 1, 'max' => null]));
	}//end testANumericScaleWithoutNumericBoundsLeavesTheScoreRaw()
}//end class
