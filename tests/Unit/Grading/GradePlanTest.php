<?php

/**
 * A grade plan: its components and the pass rules a value must meet.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/grading/spec.md#requirement-a-plan-satisfied-entirely-by-exemptions-passes
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Grading;

use OCA\Learniq\Grading\GradePlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Grading\GradePlan::class)]
class GradePlanTest extends TestCase {

	/**
	 * The components are listed first, then those named by pass rules, as strings.
	 *
	 * @return void
	 */
	public function testRequiredComponentsAreThePlansAndTheRulesOnes(): void {
		$plan = new GradePlan(
			[['componentId' => 'oral', 'minValue' => 5.5], ['minValue' => 5.5], ['componentId' => '']],
			[7 => ['name' => 'Written'], 'lab' => ['name' => 'Lab']]
		);

		$this->assertSame(['7', 'lab', 'oral'], $plan->requiredComponentIds());
		$this->assertSame([], (new GradePlan([], []))->requiredComponentIds());
	}//end testRequiredComponentsAreThePlansAndTheRulesOnes()

	/**
	 * A rule without a component compares the value itself with its minimum, the minimum itself passing.
	 *
	 * @return void
	 */
	public function testARuleWithoutAComponentComparesTheValue(): void {
		$plan = new GradePlan([['minValue' => 5.5]], []);

		$this->assertTrue($plan->rulesMetBy(5.5, []));
		$this->assertTrue($plan->rulesMetBy(8.0, []));
		$this->assertFalse($plan->rulesMetBy(5.4, []));
		$this->assertTrue((new GradePlan([], []))->rulesMetBy(1.0, []), 'A plan without rules is always met.');
	}//end testARuleWithoutAComponentComparesTheValue()

	/**
	 * A rule on a component needs that component's best result at or above the minimum, or an exemption.
	 *
	 * @return void
	 */
	public function testARuleOnAComponentNeedsItsBestResultOrAnExemption(): void {
		$plan = new GradePlan([['componentId' => 'oral', 'minValue' => 5.5]], ['oral' => []]);

		$this->assertTrue($plan->rulesMetBy(1.0, ['oral' => ['value' => 6.0]]));
		$this->assertTrue($plan->rulesMetBy(1.0, ['oral' => ['value' => 5.5]]));
		$this->assertFalse($plan->rulesMetBy(9.0, ['oral' => ['value' => 5.0]]));
		$this->assertFalse($plan->rulesMetBy(9.0, ['oral' => []]));
		$this->assertFalse($plan->rulesMetBy(9.0, []));
		$this->assertTrue($plan->rulesMetBy(1.0, ['oral' => ['sourceKind' => 'exemption']]));
	}//end testARuleOnAComponentNeedsItsBestResultOrAnExemption()

	/**
	 * A component named both by the plan and by a rule is listed twice, in that order.
	 *
	 * @return void
	 */
	public function testAComponentNamedTwiceIsListedTwice(): void {
		$plan = new GradePlan([['componentId' => 'exam', 'minValue' => 5]], ['exam' => []]);

		$this->assertSame(['exam', 'exam'], $plan->requiredComponentIds());
	}//end testAComponentNamedTwiceIsListedTwice()

	/**
	 * A rule without a minimum has a minimum of zero.
	 *
	 * @return void
	 */
	public function testARuleWithoutAMinimumHasMinimumZero(): void {
		$plan = new GradePlan([[]], []);

		$this->assertTrue($plan->rulesMetBy(0.0, []));
		$this->assertFalse($plan->rulesMetBy(-0.1, []));
	}//end testARuleWithoutAMinimumHasMinimumZero()

	/**
	 * Every rule must be met.
	 *
	 * @return void
	 */
	public function testEveryRuleMustBeMet(): void {
		$plan = new GradePlan(
			[['minValue' => 5.5], ['componentId' => 'oral', 'minValue' => 6.0]],
			['oral' => []]
		);

		$this->assertTrue($plan->rulesMetBy(7.0, ['oral' => ['value' => 6.5]]));
		$this->assertFalse($plan->rulesMetBy(5.0, ['oral' => ['value' => 6.5]]));
		$this->assertFalse($plan->rulesMetBy(7.0, ['oral' => ['value' => 5.9]]));
	}//end testEveryRuleMustBeMet()
}//end class
