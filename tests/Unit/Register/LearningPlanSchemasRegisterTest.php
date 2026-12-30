<?php

/**
 * Learniq learning-plan and support-chain schemas register unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/learning-plan/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * The learning-plan and support-chain schemas are registered as OpenRegister
 * objects with their declared lifecycle and relations.
 */
final class LearningPlanSchemasRegisterTest extends TestCase {

	/**
	 * The schemas of the register.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemas(): array {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas'];
	}//end schemas()

	/**
	 * LearningPlan, its evaluation and the signature are active, searchable and never hard-deleted;
	 * the plan and its evaluation carry a lifecycle, and the evaluation points at its plan.
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-learningplan-objects-persisted-in-openregister
	 *
	 * @return void
	 */
	public function testThePlanEvaluationAndSignatureArePersistedObjects(): void {
		$schemas = self::schemas();

		foreach (['LearningPlan', 'LearningPlanEvaluation', 'Signature'] as $name) {
			self::assertArrayHasKey($name, $schemas);
			self::assertTrue($schemas[$name]['x-openregister']['active'], $name . ' is active');
			self::assertFalse($schemas[$name]['x-openregister']['hardDelete'], $name . ' is never hard-deleted');
			self::assertTrue($schemas[$name]['x-openregister']['searchable'], $name . ' is searchable');
		}

		self::assertArrayHasKey('x-openregister-lifecycle', $schemas['LearningPlan']);
		self::assertArrayHasKey('x-openregister-lifecycle', $schemas['LearningPlanEvaluation']);
		self::assertSame('LearningPlan', $schemas['LearningPlanEvaluation']['properties']['learningPlanId']['$ref']);
		self::assertSame('LearningPlan', $schemas['LearningPlan']['properties']['supersedesId']['$ref']);
	}//end testThePlanEvaluationAndSignatureArePersistedObjects()

	/**
	 * The three support-chain schemas are persisted, lifecycle-bearing and linked to their parent,
	 * and the deliberation record is not append-only.
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-support-chain-objects-persisted-in-openregister
	 *
	 * @return void
	 */
	public function testTheSupportChainIsPersistedAndADeliberationRecordStaysEditable(): void {
		$schemas = self::schemas();

		foreach (['SupportRequest', 'TlvApplication', 'DeliberationRecord'] as $name) {
			self::assertArrayHasKey($name, $schemas);
			self::assertTrue($schemas[$name]['x-openregister']['active'], $name . ' is active');
			self::assertFalse($schemas[$name]['x-openregister']['hardDelete'], $name . ' is never hard-deleted');
			self::assertArrayHasKey('x-openregister-lifecycle', $schemas[$name], $name . ' declares a lifecycle');
		}

		self::assertSame('LearningPlan', $schemas['SupportRequest']['properties']['learningPlanId']['$ref']);
		self::assertSame('SupportRequest', $schemas['TlvApplication']['properties']['supportRequestId']['$ref']);
		self::assertSame('SupportRequest', $schemas['DeliberationRecord']['properties']['supportRequestId']['$ref']);
		self::assertArrayNotHasKey('appendOnly', $schemas['DeliberationRecord']['x-openregister'], 'OpenRegister would refuse every update of an append-only record');
		self::assertNotTrue($schemas['DeliberationRecord']['x-openregister-lifecycle']['appendOnly'] ?? false);
	}//end testTheSupportChainIsPersistedAndADeliberationRecordStaysEditable()
}//end class
