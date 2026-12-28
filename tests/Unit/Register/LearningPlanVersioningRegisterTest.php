<?php

/**
 * Learniq LearningPlan versioning and Signature assurance register unit tests.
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
 * @spec openspec/specs/learning-plan/spec.md#requirement-signing-assurance-level-is-declarative-config
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * What the register stores for a plan version and for the signature on it.
 */
final class LearningPlanVersioningRegisterTest extends TestCase {

	/**
	 * A schema of the register.
	 *
	 * @param string $name The schema name.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(string $name): array {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas'][$name];
	}//end schema()

	/**
	 * A new plan version counts up from 1 and points at the version it supersedes; a signature
	 * names the version it signs, so an earlier version and its signatures stay as they were.
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-new-version-supersedes-immutable-prior-version
	 *
	 * @return void
	 */
	public function testAPlanVersionPointsAtItsPredecessorAndASignatureAtItsVersion(): void {
		$plan = self::schema(name: 'LearningPlan')['properties'];

		self::assertSame('integer', $plan['version']['type']);
		self::assertSame(1, $plan['version']['default']);
		self::assertSame('uuid', $plan['supersedesId']['format']);
		self::assertSame('LearningPlan', $plan['supersedesId']['$ref']);
		self::assertTrue($plan['supersedesId']['nullable'], 'the first version supersedes nothing');

		$signature = self::schema(name: 'Signature');
		self::assertSame('integer', $signature['properties']['subjectVersion']['type']);
		self::assertContains('subjectVersion', $signature['required'], 'a signature always names the version it signs');
	}//end testAPlanVersionPointsAtItsPredecessorAndASignatureAtItsVersion()

	/**
	 * The assurance level of a signature is one of the four declared eIDAS levels and is required.
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-assurance-level-captured-as-declarative-config
	 *
	 * @return void
	 */
	public function testASignatureRecordsOneOfTheDeclaredAssuranceLevels(): void {
		$signature = self::schema(name: 'Signature');

		self::assertSame(['none', 'basic', 'substantial', 'high'], $signature['properties']['assuranceLevel']['enum']);
		self::assertContains('assuranceLevel', $signature['required']);
	}//end testASignatureRecordsOneOfTheDeclaredAssuranceLevels()
}//end class
