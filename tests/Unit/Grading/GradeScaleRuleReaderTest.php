<?php

/**
 * Learniq GradeScaleRuleReader unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Grading
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grading/spec.md#requirement-the-scale-decides-how-a-final-grade-is-rounded-and-whether-it-passes
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Grading;

use OCA\Learniq\Grading\GradeScaleRule;
use OCA\Learniq\Grading\GradeScaleRuleReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests how a stored GradeScale object becomes a rule.
 */
#[CoversClass(GradeScaleRuleReader::class)]
#[UsesClass(GradeScaleRule::class)]
class GradeScaleRuleReaderTest extends TestCase {

	/**
	 * A scale with no fields reads as an unlimited numeric scale that rounds nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyScaleReadsAsTheDefaults(): void {
		$rule = (new GradeScaleRuleReader())->fromScale(scale: []);

		self::assertSame('numeric', $rule->kind);
		self::assertNull($rule->passThreshold);
		self::assertSame('none', $rule->roundingRule);
		self::assertSame([], $rule->bands);
	}//end testAnEmptyScaleReadsAsTheDefaults()

	/**
	 * Every field of a stored scale lands on the rule, and a numeric string threshold becomes a float.
	 *
	 * @return void
	 */
	public function testEveryFieldIsCarriedOver(): void {
		$band = ['label' => 'A', 'min' => 90];
		$rule = (new GradeScaleRuleReader())->fromScale(
			scale: [
				'kind'          => 'letter',
				'passThreshold' => '5.5',
				'roundingRule'  => 'half-up-1dp',
				'bands'         => [$band],
			]
		);

		self::assertSame('letter', $rule->kind);
		self::assertSame(5.5, $rule->passThreshold);
		self::assertSame('half-up-1dp', $rule->roundingRule);
		self::assertSame([$band], $rule->bands);
	}//end testEveryFieldIsCarriedOver()

	/**
	 * A threshold that is not a number is dropped, so the scale passes everything.
	 *
	 * @return void
	 */
	public function testANonNumericThresholdIsIgnored(): void {
		$rule = (new GradeScaleRuleReader())->fromScale(scale: ['passThreshold' => 'high']);

		self::assertNull($rule->passThreshold);
		self::assertTrue($rule->passes(value: 1.0));
	}//end testANonNumericThresholdIsIgnored()

	/**
	 * Bands that are not arrays are skipped and the list is reindexed.
	 *
	 * @return void
	 */
	public function testBandsThatAreNotArraysAreSkipped(): void {
		$band = ['label' => 'B'];
		$rule = (new GradeScaleRuleReader())->fromScale(scale: ['bands' => ['junk', $band, 7]]);

		self::assertSame([$band], $rule->bands);
	}//end testBandsThatAreNotArraysAreSkipped()
}//end class
