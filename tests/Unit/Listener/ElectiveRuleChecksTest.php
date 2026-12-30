<?php

/**
 * Learniq ElectiveRuleChecks unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\ElectiveRuleChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ElectiveRuleChecks.
 */
#[CoversClass(ElectiveRuleChecks::class)]
class ElectiveRuleChecksTest extends TestCase {

	/**
	 * Too few electives name the minimum and the number selected.
	 *
	 * @return void
	 */
	public function testMinMaxRefusesTooFewElectives(): void {
		$checks = new ElectiveRuleChecks();

		$this->assertSame(
			['At least 2 elective(s) required (selected 1).'],
			$checks->minMax(rules: ['minElectives' => 2], selected: ['a'])
		);
	}//end testMinMaxRefusesTooFewElectives()

	/**
	 * Too many electives name the maximum and the number selected.
	 *
	 * @return void
	 */
	public function testMinMaxRefusesTooManyElectives(): void {
		$checks = new ElectiveRuleChecks();

		$this->assertSame(
			['At most 1 elective(s) allowed (selected 3).'],
			$checks->minMax(rules: ['maxElectives' => 1], selected: ['a', 'b', 'c'])
		);
	}//end testMinMaxRefusesTooManyElectives()

	/**
	 * A count on the limit passes, and limits that are not integers are ignored.
	 *
	 * @return void
	 */
	public function testMinMaxAcceptsTheLimitsAndIgnoresNonIntegerRules(): void {
		$checks = new ElectiveRuleChecks();

		$this->assertSame([], $checks->minMax(rules: ['minElectives' => 2, 'maxElectives' => 2], selected: ['a', 'b']));
		$this->assertSame([], $checks->minMax(rules: ['minElectives' => '3', 'maxElectives' => '0'], selected: ['a']));
		$this->assertSame([], $checks->minMax(rules: [], selected: []));
	}//end testMinMaxAcceptsTheLimitsAndIgnoresNonIntegerRules()

	/**
	 * Each incomplete combination reports what is missing; complete and empty ones pass.
	 *
	 * @return void
	 */
	public function testMandatoryCombinationsNameTheMissingCourses(): void {
		$checks = new ElectiveRuleChecks();

		$rules = [
			'mandatoryCombinations' => [
				['math', 'physics'],
				['art'],
				['history', 'latin', 'greek'],
				[],
				'not-a-combination',
			],
		];

		$this->assertSame(
			[
				'Mandatory combination not fully selected: missing physics.',
				'Mandatory combination not fully selected: missing latin, greek.',
			],
			$checks->mandatoryCombinations(rules: $rules, selected: ['math', 'art', 'history'])
		);
	}//end testMandatoryCombinationsNameTheMissingCourses()

	/**
	 * Combinations that are absent or not a list add no errors.
	 *
	 * @return void
	 */
	public function testMandatoryCombinationsIgnoreAMissingOrMalformedRule(): void {
		$checks = new ElectiveRuleChecks();

		$this->assertSame([], $checks->mandatoryCombinations(rules: [], selected: ['a']));
		$this->assertSame([], $checks->mandatoryCombinations(rules: ['mandatoryCombinations' => 'math'], selected: []));
	}//end testMandatoryCombinationsIgnoreAMissingOrMalformedRule()

	/**
	 * A group with two or more selected courses is refused and lists the chosen ones in group order.
	 *
	 * @return void
	 */
	public function testMutuallyExclusiveNamesCoursesChosenTogether(): void {
		$checks = new ElectiveRuleChecks();

		$rules = [
			'mutuallyExclusive' => [
				['french', 'german', 'spanish'],
				['art', 'music'],
				'not-a-group',
			],
		];

		$this->assertSame(
			['Mutually exclusive courses selected together: french, spanish.'],
			$checks->mutuallyExclusive(rules: $rules, selected: ['spanish', 'art', 'french'])
		);
	}//end testMutuallyExclusiveNamesCoursesChosenTogether()

	/**
	 * One course per group, no rule, or a malformed rule add no errors.
	 *
	 * @return void
	 */
	public function testMutuallyExclusivePassesWithOneCoursePerGroupOrNoRule(): void {
		$checks = new ElectiveRuleChecks();

		$this->assertSame([], $checks->mutuallyExclusive(rules: ['mutuallyExclusive' => [['a', 'b']]], selected: ['a']));
		$this->assertSame([], $checks->mutuallyExclusive(rules: [], selected: ['a', 'b']));
		$this->assertSame([], $checks->mutuallyExclusive(rules: ['mutuallyExclusive' => 'a,b'], selected: ['a', 'b']));
	}//end testMutuallyExclusivePassesWithOneCoursePerGroupOrNoRule()
}//end class
