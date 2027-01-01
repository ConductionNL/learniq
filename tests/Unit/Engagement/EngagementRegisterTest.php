<?php

/**
 * Learniq engagement register test.
 *
 * The engagement objects are stored in OpenRegister with the lifecycle and the
 * immutability the spec names: rules and leaderboards have a lifecycle, points
 * are append-only, and a learner's totals cannot be written directly.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Engagement
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/engagement/spec.md#requirement-persist-engagement-domain-objects-in-openregister
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Engagement;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the shipped engagement schemas.
 */
class EngagementRegisterTest extends TestCase {

	/**
	 * One schema of the shipped register.
	 *
	 * @param string $name The schema name.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $name): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas'][$name];
	}//end schema()

	/**
	 * Every engagement object is a registered OpenRegister schema.
	 *
	 * @return void
	 * @spec   openspec/specs/engagement/spec.md#scenario-engagement-objects-persist-in-openregister-with-the-correct-lifecycle-and-immutability
	 */
	public function testEveryEngagementObjectIsARegisteredSchema(): void {
		foreach (['PointRule', 'PointAward', 'EngagementLevel', 'LearnerEngagement', 'Leaderboard'] as $name) {
			self::assertTrue(
				condition: $this->schema(name: $name)['x-openregister']['active'],
				message: $name.' is not an active schema'
			);
		}
	}//end testEveryEngagementObjectIsARegisteredSchema()

	/**
	 * A rule and a leaderboard move draft, active, archived.
	 *
	 * @return void
	 */
	public function testRulesAndLeaderboardsHaveTheDraftActiveArchivedLifecycle(): void {
		foreach (['PointRule', 'Leaderboard'] as $name) {
			$lifecycle = $this->schema(name: $name)['x-openregister-lifecycle'];

			self::assertSame(expected: 'draft', actual: $lifecycle['initial'], message: $name);
			self::assertSame(
				expected: ['activate', 'archive', 'reactivate'],
				actual: array_keys($lifecycle['transitions']),
				message: $name
			);
			self::assertSame(expected: 'active', actual: $lifecycle['transitions']['activate']['to'], message: $name);
			self::assertSame(expected: 'archived', actual: $lifecycle['transitions']['archive']['to'], message: $name);
		}
	}//end testRulesAndLeaderboardsHaveTheDraftActiveArchivedLifecycle()

	/**
	 * A point award is append-only and has no lifecycle that would edit it.
	 *
	 * @return void
	 */
	public function testAPointAwardIsAppendOnly(): void {
		$schema = $this->schema(name: 'PointAward');

		self::assertTrue(condition: $schema['appendOnly']);
		self::assertArrayNotHasKey(key: 'x-openregister-lifecycle', array: $schema);
	}//end testAPointAwardIsAppendOnly()

	/**
	 * A learner's totals are read-only, and a level row has no lifecycle.
	 *
	 * @return void
	 */
	public function testLearnerEngagementIsReadOnlyAndALevelHasNoLifecycle(): void {
		self::assertTrue(condition: $this->schema(name: 'LearnerEngagement')['x-openregister']['readOnly']);
		self::assertArrayNotHasKey(key: 'x-openregister-lifecycle', array: $this->schema(name: 'EngagementLevel'));
		self::assertArrayNotHasKey(key: 'readOnly', array: $this->schema(name: 'EngagementLevel')['x-openregister']);
	}//end testLearnerEngagementIsReadOnlyAndALevelHasNoLifecycle()
}//end class
