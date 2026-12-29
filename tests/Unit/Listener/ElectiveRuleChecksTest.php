<?php

/**
 * Unit tests for ElectiveRuleChecks
 *
 * @category Test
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
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\ElectiveRuleChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The elective rules of a plan applied to a pupil's chosen courses.
 */
#[CoversClass(ElectiveRuleChecks::class)]
class ElectiveRuleChecksTest extends TestCase {

	/**
	 * Fewer or more electives than the plan allows are each reported with the counts.
	 *
	 * @return void
	 */
	public function testMinMaxReportsBothBounds(): void {
		$checks = new ElectiveRuleChecks();
		$rules = ['minElectives' => 2, 'maxElectives' => 3];

		self::assertSame(['At least 2 elective(s) required (selected 1).'], $checks->minMax(rules: $rules, selected: ['a']));
		self::assertSame(['At most 3 elective(s) allowed (selected 4).'], $checks->minMax(rules: $rules, selected: ['a', 'b', 'c', 'd']));
		self::assertSame([], $checks->minMax(rules: $rules, selected: ['a', 'b']));
		self::assertSame([], $checks->minMax(rules: $rules, selected: ['a', 'b', 'c']));
	}//end testMinMaxReportsBothBounds()

	/**
	 * A bound that is absent or not a whole number is not enforced.
	 *
	 * @return void
	 */
	public function testMinMaxIgnoresMissingOrNonIntegerBounds(): void {
		$checks = new ElectiveRuleChecks();

		self::assertSame([], $checks->minMax(rules: [], selected: []));
		self::assertSame([], $checks->minMax(rules: ['minElectives' => '2', 'maxElectives' => '0'], selected: ['a']));
	}//end testMinMaxIgnoresMissingOrNonIntegerBounds()

	/**
	 * Every combination that is not fully chosen is reported with what is missing.
	 *
	 * @return void
	 */
	public function testMandatoryCombinationsNameMissingCourses(): void {
		$checks = new ElectiveRuleChecks();
		$rules = ['mandatoryCombinations' => [['nat', 'wis'], ['eco', 'bio', 'che']]];

		self::assertSame(
			['Mandatory combination not fully selected: missing wis.', 'Mandatory combination not fully selected: missing bio, che.'],
			$checks->mandatoryCombinations(rules: $rules, selected: ['nat', 'eco'])
		);
		self::assertSame([], $checks->mandatoryCombinations(rules: $rules, selected: ['nat', 'wis', 'eco', 'bio', 'che']));
	}//end testMandatoryCombinationsNameMissingCourses()

	/**
	 * Empty, malformed or absent combination rules never produce an error.
	 *
	 * @return void
	 */
	public function testMandatoryCombinationsIgnoreMalformedRules(): void {
		$checks = new ElectiveRuleChecks();

		self::assertSame([], $checks->mandatoryCombinations(rules: [], selected: ['a']));
		self::assertSame([], $checks->mandatoryCombinations(rules: ['mandatoryCombinations' => 'nat'], selected: ['a']));
		self::assertSame([], $checks->mandatoryCombinations(rules: ['mandatoryCombinations' => [[], 'nat']], selected: []));
	}//end testMandatoryCombinationsIgnoreMalformedRules()

	/**
	 * Two or more courses of one exclusive group are reported, one is fine.
	 *
	 * @return void
	 */
	public function testMutuallyExclusiveReportsGroupsChosenTogether(): void {
		$checks = new ElectiveRuleChecks();
		$rules = ['mutuallyExclusive' => [['fra', 'dui'], ['kun', 'mus', 'dra'], 'broken']];

		self::assertSame(
			['Mutually exclusive courses selected together: fra, dui.'],
			$checks->mutuallyExclusive(rules: $rules, selected: ['dui', 'fra', 'kun'])
		);
		self::assertSame([], $checks->mutuallyExclusive(rules: $rules, selected: ['fra', 'mus']));
		self::assertSame([], $checks->mutuallyExclusive(rules: ['mutuallyExclusive' => 'fra'], selected: ['fra']));
		self::assertSame([], $checks->mutuallyExclusive(rules: [], selected: ['fra']));
	}//end testMutuallyExclusiveReportsGroupsChosenTogether()
}//end class
