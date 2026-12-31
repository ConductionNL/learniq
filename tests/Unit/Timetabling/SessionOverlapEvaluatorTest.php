<?php

/**
 * Tests for SessionOverlapEvaluator: when a room is too small for a group.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Timetabling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/timetabling/spec.md#scenario-an-exam-session-exceeding-room-capacity-is-flagged-as-room-capacity-exceeded
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Timetabling;

use OCA\Learniq\Timetabling\SessionOverlapEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SessionOverlapEvaluator::exceedsCapacity().
 */
#[CoversClass(\OCA\Learniq\Timetabling\SessionOverlapEvaluator::class)]
class SessionOverlapEvaluatorTest extends TestCase {

	/**
	 * A room without a capacity, or an unknown room, is never too small; a
	 * room is too small only for more learners than it seats.
	 *
	 * @return void
	 */
	public function testARoomIsTooSmallOnlyWithAKnownCapacity(): void {
		$evaluator = new SessionOverlapEvaluator();
		$cohort    = ['learnerIds' => ['a', 'b', 'c']];

		self::assertFalse($evaluator->exceedsCapacity($cohort, null));
		self::assertFalse($evaluator->exceedsCapacity($cohort, ['capacity' => 0]));
		self::assertTrue($evaluator->exceedsCapacity($cohort, ['capacity' => 2]));
		self::assertFalse($evaluator->exceedsCapacity($cohort, ['capacity' => 3]));
	}//end testARoomIsTooSmallOnlyWithAKnownCapacity()
}//end class
