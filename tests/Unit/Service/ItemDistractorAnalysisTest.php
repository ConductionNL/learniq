<?php

/**
 * Tests for ItemDistractorAnalysis: which items get a distractor analysis.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/assessment/spec.md#requirement-per-item-statistics-are-computed-from-graded-results-gated-by-a-minimum-sample-size
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ItemDistractorAnalysis;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ItemDistractorAnalysis.
 */
#[CoversClass(\OCA\Learniq\Service\ItemDistractorAnalysis::class)]
class ItemDistractorAnalysisTest extends TestCase {

	/**
	 * A choice item with an answer key but without a QTI body declares no
	 * options, so it has no analysis.
	 *
	 * @return void
	 */
	public function testAChoiceItemWithoutABodyHasNoAnalysis(): void {
		$item    = ['interactionType' => 'choice', 'correctResponse' => 'A', 'qtiBody' => '   '];
		$vectors = ['selections' => ['A', 'B'], 'totalScores' => [3.0, 1.0]];

		self::assertNull((new ItemDistractorAnalysis())->analyse(item: $item, vectors: $vectors));
	}//end testAChoiceItemWithoutABodyHasNoAnalysis()
}//end class
