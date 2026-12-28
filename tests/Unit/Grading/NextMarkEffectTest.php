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
}//end class
