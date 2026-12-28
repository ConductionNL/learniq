<?php

/**
 * Learniq QtiChoiceOrderResolver: which items get no shuffled option order.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/assessment/spec.md#requirement-per-attempt-item-order-and-answer-option-shuffle-are-independently-configurable
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\QtiChoiceOrderResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Non-choice, empty, unparseable and choiceless items; fixed choices keep their place.
 */
#[CoversClass(\OCA\Learniq\Service\QtiChoiceOrderResolver::class)]
class QtiChoiceOrderResolverTest extends TestCase {

	/**
	 * Items that cannot be shuffled answer null.
	 *
	 * @return void
	 */
	public function testItemsWithoutShuffleableChoicesAnswerNull(): void {
		$resolver = new QtiChoiceOrderResolver();

		self::assertNull($resolver->resolveOrder(['interactionType' => 'text-entry', 'qtiBody' => '<simpleChoice identifier="A"/>']), 'not a choice item');
		self::assertNull($resolver->resolveOrder(['interactionType' => 'choice', 'qtiBody' => '   ']), 'empty body');
		self::assertNull($resolver->resolveOrder(['interactionType' => 'choice', 'qtiBody' => ['A']]), 'body not a string');
		self::assertNull($resolver->resolveOrder(['interactionType' => 'choice', 'qtiBody' => '<choiceInteraction><simpleChoice']), 'unparseable');
		self::assertNull($resolver->resolveOrder(['interactionType' => 'choice', 'qtiBody' => '<choiceInteraction/>']), 'no choices');
		self::assertNull($resolver->resolveOrder(['interactionType' => 'choice', 'qtiBody' => '<choiceInteraction><simpleChoice>A</simpleChoice></choiceInteraction>']), 'no identifiers');
	}//end testItemsWithoutShuffleableChoicesAnswerNull()

	/**
	 * A fixed choice keeps its declared place, the others are permuted around it, and unidentified ones are left out.
	 *
	 * @return void
	 */
	public function testAFixedChoiceKeepsItsPlace(): void {
		$body = '<choiceInteraction><simpleChoice identifier="A"/><simpleChoice identifier="B"/><simpleChoice>?</simpleChoice>'
			. '<simpleChoice identifier="C"/><simpleChoice identifier="NONE" fixed="TRUE"/></choiceInteraction>';

		for ($run = 0; $run < 10; $run++) {
			$order = (new QtiChoiceOrderResolver())->resolveOrder(['interactionType' => 'choice', 'qtiBody' => $body]);
			self::assertIsArray($order);
			self::assertCount(4, $order);
			self::assertSame('NONE', $order[3]);
			$movable = array_slice($order, 0, 3);
			sort($movable);
			self::assertSame(['A', 'B', 'C'], $movable);
		}
	}//end testAFixedChoiceKeepsItsPlace()
}//end class
