<?php

/**
 * Tests for ItemAnalysis.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Analytics
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Analytics;

use OCA\Learniq\Service\Analytics\ItemAnalysis;
use PHPUnit\Framework\TestCase;

/**
 * The item analysis answer keeps one item's rows, flattens its distractors and finds the asked assessment's reliability.
 *
 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
 */
class ItemAnalysisTest extends TestCase {

	/**
	 * Statistics rows of two items over two assessments.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function statistics(): array {
		return [
			['itemId' => 'item-1', 'assessmentId' => 'b', 'sampleSize' => 40, 'pValue' => 0.6543, 'itemTotalCorrelation' => '0.311', 'insufficientData' => false, 'distractorAnalysis' => [['optionId' => 'A', 'selectedByHighGroup' => 12, 'selectedByLowGroup' => 3], ['optionId' => 'B', 'selectedByHighGroup' => 2, 'selectedByLowGroup' => 9]]],
			['itemId' => 'item-1', 'assessmentId' => 'a', 'sampleSize' => 5, 'insufficientData' => true, 'distractorAnalysis' => [['optionId' => 'A', 'selectedByHighGroup' => 1, 'selectedByLowGroup' => 1]]],
			['itemId' => 'item-2', 'assessmentId' => 'a', 'sampleSize' => 50, 'pValue' => 0.9],
		];
	}//end statistics()

	/**
	 * Only the item's rows are kept, ordered by assessment, with figures rounded and missing ones null.
	 *
	 * @return void
	 */
	public function testStatisticsKeepOnlyTheItemInAssessmentOrder(): void {
		$rows = (new ItemAnalysis())->statisticsOf(statistics: self::statistics(), itemId: 'item-1');

		self::assertSame(expected: ['a', 'b'], actual: array_column($rows, 'assessmentId'));
		self::assertTrue($rows[0]['insufficientData']);
		self::assertNull($rows[0]['pValue']);
		self::assertSame(expected: 0.65, actual: $rows[1]['pValue']);
		self::assertSame(expected: 0.31, actual: $rows[1]['itemTotalCorrelation']);
		self::assertSame(expected: 40, actual: $rows[1]['sampleSize']);
	}//end testStatisticsKeepOnlyTheItemInAssessmentOrder()

	/**
	 * Distractor rows come from the item's assessments with enough data, one per option.
	 *
	 * @return void
	 */
	public function testDistractorsSkipInsufficientData(): void {
		$rows = (new ItemAnalysis())->distractorsOf(statistics: self::statistics(), scope: ['itemId' => 'item-1']);

		self::assertSame(
			expected: [
				['assessmentId' => 'b', 'option' => 'A', 'highGroup' => 12, 'lowGroup' => 3],
				['assessmentId' => 'b', 'option' => 'B', 'highGroup' => 2, 'lowGroup' => 9],
			],
			actual: $rows
		);
	}//end testDistractorsSkipInsufficientData()

	/**
	 * A named assessment keeps only its options; without one, several assessments name themselves in the label.
	 *
	 * @return void
	 */
	public function testDistractorsPerAssessment(): void {
		$statistics   = self::statistics();
		$option       = ['optionId' => 'A', 'selectedByHighGroup' => 7, 'selectedByLowGroup' => 4];
		$statistics[] = ['itemId' => 'item-1', 'assessmentId' => 'c', 'sampleSize' => 35, 'insufficientData' => false, 'distractorAnalysis' => [$option]];
		$analysis     = new ItemAnalysis();

		self::assertSame(
			expected: [['assessmentId' => 'c', 'option' => 'A', 'highGroup' => 7, 'lowGroup' => 4]],
			actual: $analysis->distractorsOf(statistics: $statistics, scope: ['itemId' => 'item-1', 'assessmentId' => 'c'])
		);
		self::assertSame(
			expected: ['b: A', 'b: B', 'c: A'],
			actual: array_column($analysis->distractorsOf(statistics: $statistics, scope: ['itemId' => 'item-1']), 'option')
		);
		self::assertSame(expected: [], actual: $analysis->distractorsOf(statistics: $statistics, scope: ['itemId' => 'item-1', 'assessmentId' => 'a']));
	}//end testDistractorsPerAssessment()

	/**
	 * The reliability of the asked assessment is returned; none asked or none computed gives null.
	 *
	 * @return void
	 */
	public function testReliabilityOfTheAskedAssessment(): void {
		$analysis = new ItemAnalysis();
		$rows     = [
			['assessmentId' => 'x', 'cronbachAlpha' => 0.812, 'sampleSize' => 35, 'itemCount' => 20],
			['assessmentId' => 'y', 'insufficientData' => true, 'sampleSize' => 10, 'reliabilityMinSampleSize' => 25],
		];

		self::assertSame(
			expected: ['cronbachAlpha' => 0.81, 'sampleSize' => 35, 'itemCount' => 20, 'insufficientData' => false, 'minSampleSize' => 30],
			actual: $analysis->reliabilityOf(reliabilities: $rows, assessmentId: 'x')
		);
		self::assertSame(expected: 25, actual: $analysis->reliabilityOf(reliabilities: $rows, assessmentId: 'y')['minSampleSize']);
		self::assertNull($analysis->reliabilityOf(reliabilities: $rows, assessmentId: 'z'));
		self::assertNull($analysis->reliabilityOf(reliabilities: $rows, assessmentId: ''));
	}//end testReliabilityOfTheAskedAssessment()
}//end class
