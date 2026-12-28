<?php

/**
 * Learniq ItemPoolFilter unit tests.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ItemPoolFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tag and difficulty filtering and variant grouping of an item pool.
 */
#[CoversClass(\OCA\Learniq\Service\ItemPoolFilter::class)]
class ItemPoolFilterTest extends TestCase {

	/**
	 * Items outside the difficulty bounds or without a difficulty are dropped, as is one without id;
	 * entities are read through their serialisation and grouped by variant.
	 *
	 * @return void
	 */
	public function testDifficultyBoundsIdsAndVariants(): void {
		$entity = new class {
			/**
			 * The item.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'i-entity', 'difficulty' => 0.5, 'variantGroupId' => 'v-1'];
			}//end jsonSerialize()
		};
		$items = [
			['id' => 'i-easy', 'difficulty' => 0.1],
			['id' => 'i-hard', 'difficulty' => 0.9],
			['id' => 'i-none'],
			['difficulty' => 0.5],
			['id' => 'i-mid', 'difficulty' => 0.5, 'variantGroupId' => 'v-1'],
			['id' => 'i-solo', 'difficulty' => 0.6],
			$entity,
		];

		$groups = (new ItemPoolFilter())->filterAndGroupByVariant(items: $items, poolConfig: ['difficultyMin' => 0.3, 'difficultyMax' => 0.7]);

		self::assertSame(['v-1' => ['i-mid', 'i-entity'], '__singleton__i-solo' => ['i-solo']], $groups);
	}//end testDifficultyBoundsIdsAndVariants()

	/**
	 * Without a lower bound only the upper bound applies, and a missing difficulty fails it.
	 *
	 * @return void
	 */
	public function testOnlyAnUpperBound(): void {
		$items = [['id' => 'a', 'difficulty' => 0.1], ['id' => 'b'], ['id' => 'c', 'difficulty' => 0.8]];

		self::assertSame(['__singleton__a' => ['a']], (new ItemPoolFilter())->filterAndGroupByVariant(items: $items, poolConfig: ['difficultyMax' => 0.5]));
	}//end testOnlyAnUpperBound()

	/**
	 * Both bounds are inclusive, and a missing difficulty fails a lower bound too.
	 *
	 * @return void
	 */
	public function testBoundsAreInclusiveAndAMissingDifficultyFailsTheLowerBound(): void {
		$items  = [['id' => 'lo', 'difficulty' => 0.3], ['id' => 'hi', 'difficulty' => 0.7], ['id' => 'none']];
		$filter = new ItemPoolFilter();

		self::assertSame(['__singleton__lo' => ['lo'], '__singleton__hi' => ['hi']], $filter->filterAndGroupByVariant(items: $items, poolConfig: ['difficultyMin' => 0.3, 'difficultyMax' => 0.7]));
		self::assertSame(['__singleton__hi' => ['hi']], $filter->filterAndGroupByVariant(items: $items, poolConfig: ['difficultyMin' => 0.5]));
	}//end testBoundsAreInclusiveAndAMissingDifficultyFailsTheLowerBound()
}//end class
