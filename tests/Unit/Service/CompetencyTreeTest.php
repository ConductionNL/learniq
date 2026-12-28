<?php

/**
 * Learniq CompetencyTree unit tests.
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
 * @spec openspec/specs/competency/spec.md#requirement-coverage-counts-leaf-goals-planned-and-assessed-separately
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CompetencyTree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CompetencyTree::leaves().
 */
#[CoversClass(\OCA\Learniq\Service\CompetencyTree::class)]
class CompetencyTreeTest extends TestCase {

	/**
	 * A goal reached twice, or through a cycle, is listed once and the walk ends.
	 *
	 * @return void
	 */
	public function testAGoalReachedTwiceIsListedOnce(): void {
		$tree = [
			'roots' => ['domain-a', 'domain-b'],
			'children' => [
				'domain-a' => ['goal-1', 'shared'],
				'domain-b' => ['shared', 'loop'],
				'loop' => ['domain-b', 'goal-2'],
			],
		];

		self::assertSame(['goal-1', 'shared', 'goal-2'], (new CompetencyTree())->leaves($tree));
	}//end testAGoalReachedTwiceIsListedOnce()
}//end class
