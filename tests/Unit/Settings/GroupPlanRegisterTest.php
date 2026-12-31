<?php

/**
 * Unit tests for the group plan declarations in the register.
 *
 * Verifies that GroupPlan, GroupPlanSubgroup and GroupPlanEvaluation are declared with the
 * lifecycle, the per-subgroup outcomes and the version chain the learning-plan spec describes.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the group plan register declarations.
 */
class GroupPlanRegisterTest extends TestCase {

	/**
	 * Decoded register schemas.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas;

	/**
	 * Load the register schemas once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$path          = __DIR__ . '/../../../lib/Settings/learniq_register.json';
		$config        = json_decode((string)file_get_contents($path), true);
		$this->schemas = $config['components']['schemas'];

	}//end setUp()

	/**
	 * A group plan starts as a draft and follows draft, active, under evaluation, closed or superseded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-groupplan-objects-persisted-with-the-same-lifecycle-shape-as-learningplan
	 */
	public function testAGroupPlanFollowsTheDeclaredLifecycle(): void {
		foreach (['GroupPlan', 'GroupPlanSubgroup', 'GroupPlanEvaluation'] as $schema) {
			self::assertArrayHasKey(key: $schema, array: $this->schemas);
		}

		$lifecycle = $this->schemas['GroupPlan']['x-openregister-lifecycle'];
		self::assertSame(expected: 'lifecycle', actual: $lifecycle['field']);
		self::assertSame(expected: 'draft', actual: $lifecycle['initial']);
		self::assertSame(expected: ['draft'], actual: $lifecycle['transitions']['activate']['from']);
		self::assertSame(expected: 'active', actual: $lifecycle['transitions']['activate']['to']);
		self::assertSame(expected: 'under-evaluation', actual: $lifecycle['transitions']['startEvaluation']['to']);
		self::assertSame(expected: ['active', 'under-evaluation'], actual: $lifecycle['transitions']['close']['from']);
		self::assertSame(expected: 'closed', actual: $lifecycle['transitions']['close']['to']);
		self::assertSame(expected: 'superseded', actual: $lifecycle['transitions']['supersede']['to']);

	}//end testAGroupPlanFollowsTheDeclaredLifecycle()

	/**
	 * An evaluation records an outcome for each subgroup, and a plan under evaluation can be closed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-evaluating-a-groupplan-records-a-per-subgroup-outcome
	 */
	public function testAnEvaluationRecordsAnOutcomePerSubgroup(): void {
		$outcomes = $this->schemas['GroupPlanEvaluation']['properties']['outcomes'];
		self::assertSame(expected: 'array', actual: $outcomes['type']);
		self::assertSame(expected: ['subgroupId', 'outcome'], actual: $outcomes['items']['required']);
		self::assertSame(expected: 'GroupPlanSubgroup', actual: $outcomes['items']['properties']['subgroupId']['$ref']);
		self::assertSame(expected: ['met', 'partially-met', 'not-met'], actual: $outcomes['items']['properties']['outcome']['enum']);
		self::assertArrayHasKey(key: 'narrative', array: $this->schemas['GroupPlanEvaluation']['properties']);

		$transitions = $this->schemas['GroupPlan']['x-openregister-lifecycle']['transitions'];
		self::assertContains(needle: 'under-evaluation', haystack: $transitions['close']['from']);

	}//end testAnEvaluationRecordsAnOutcomePerSubgroup()

	/**
	 * The next period's plan points at the prior plan, and its analysis may cite the prior evaluation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-new-periods-groupplan-supersedes-the-prior-one-and-can-cite-its-evaluation-as-evidence
	 */
	public function testANewPeriodSupersedesThePriorPlanAndCitesItsEvaluation(): void {
		$properties = $this->schemas['GroupPlan']['properties'];
		self::assertSame(expected: 'GroupPlan', actual: $properties['supersedesId']['$ref']);
		self::assertSame(expected: 'uuid', actual: $properties['supersedesId']['format']);

		$evidence = $properties['resultsAnalysis']['properties']['evidenceRefs'];
		self::assertSame(expected: 'array', actual: $evidence['type']);
		self::assertSame(expected: 'uuid', actual: $evidence['items']['format']);
		self::assertStringContainsString(needle: 'prior GroupPlanEvaluation', haystack: $evidence['description']);

	}//end testANewPeriodSupersedesThePriorPlanAndCitesItsEvaluation()
}//end class
