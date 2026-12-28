<?php

/**
 * The engagement schemas are declared the way the engagement spec says.
 *
 * Reads the register file and asserts what the spec fixes in schema form:
 * the rule kinds, the append-only award that keeps its own points, and the
 * read-only learner totals.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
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
 * @spec openspec/specs/engagement/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The engagement schemas as the register declares them.
 */
class EngagementRegisterShapeTest extends TestCase {

	/**
	 * The schemas of the register.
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
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$decoded = json_decode($raw, true);
		$this->assertIsArray($decoded);
		$this->schemas = $decoded['components']['schemas'];

	}//end setUp()

	/**
	 * A rule kind is one of the four built ones, and there is none for peer review.
	 *
	 * @return void
	 * @spec   openspec/specs/engagement/spec.md#scenario-no-pointrulekind-exists-for-peer-review
	 */
	public function testNoRuleKindExistsForPeerReview(): void {
		$kinds = $this->schemas['PointRule']['properties']['kind']['enum'];

		$this->assertSame(['enrolment-completed', 'submission-on-time', 'finalgrade-passed', 'streak-milestone'], $kinds);

	}//end testNoRuleKindExistsForPeerReview()

	/**
	 * An award carries its own points and cannot be edited, so a rule edit cannot reprice it.
	 *
	 * @return void
	 * @spec   openspec/specs/engagement/spec.md#scenario-editing-a-pointrules-points-value-does-not-reprice-existing-awards
	 */
	public function testAnAwardKeepsItsOwnPointsAndIsAppendOnly(): void {
		$award = $this->schemas['PointAward'];

		$this->assertTrue($award['appendOnly']);
		$this->assertSame('number', $award['properties']['points']['type']);
		$this->assertArrayNotHasKey('$ref', $award['properties']['points'], 'points are a stored value, not a reference to the rule');

	}//end testAnAwardKeepsItsOwnPointsAndIsAppendOnly()

	/**
	 * The learner totals are read-only and each schema declares its lifecycle or storage.
	 *
	 * @return void
	 * @spec   openspec/specs/engagement/spec.md#scenario-engagement-objects-persist-in-openregister-with-the-correct-lifecycle-and-immutability
	 */
	public function testEngagementObjectsAreDeclaredWithTheirImmutability(): void {
		foreach (['PointRule', 'PointAward', 'EngagementLevel', 'LearnerEngagement', 'Leaderboard'] as $name) {
			$this->assertArrayHasKey($name, $this->schemas, "$name must be a register schema");
		}

		$this->assertSame('draft', $this->schemas['PointRule']['x-openregister-lifecycle']['initial']);
		$this->assertTrue($this->schemas['PointAward']['appendOnly']);
		$this->assertTrue($this->schemas['LearnerEngagement']['x-openregister']['readOnly']);

	}//end testEngagementObjectsAreDeclaredWithTheirImmutability()
}//end class
