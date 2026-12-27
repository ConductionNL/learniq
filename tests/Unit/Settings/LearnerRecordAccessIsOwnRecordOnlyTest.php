<?php

/**
 * A learner reaches only their own learner-attributed records (rbac-groups REQ-001).
 *
 * Enrolment and GradeEntry belong to a learner. The register cascade names no
 * role for the learners group, and a schema's own block opens a read only to
 * staff groups or to the learner the record names. These tests read the
 * shipped register, so a blanket learners grant fails them.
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
 * @spec openspec/specs/rbac-groups/spec.md#requirement-req-001-the-scholiq-register-declares-a-role-based-authorization-cascade-staff-only
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Learner-attributed schemas open to the learner's own record only.
 */
class LearnerRecordAccessIsOwnRecordOnlyTest extends TestCase {

	/**
	 * Decoded register.
	 *
	 * @var array<string, mixed>
	 */
	private array $register;

	/**
	 * Load the register once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->register = json_decode((string)$raw, true);

	}//end setUp()

	/**
	 * The literal group names of one action of a schema, conditional entries left out.
	 *
	 * @param string $schema Schema name.
	 * @param string $action Authorization action.
	 *
	 * @return array<int, string> The group names.
	 */
	private function literalGroups(string $schema, string $action): array {
		$block = $this->register['components']['schemas'][$schema]['authorization'];

		return array_values(array_filter($block[$action], 'is_string'));

	}//end groups()

	/**
	 * The conditional entries of one action of a schema.
	 *
	 * @param string $schema Schema name.
	 * @param string $action Authorization action.
	 *
	 * @return array<int, array<string, mixed>> The entries that carry a match.
	 */
	private function conditions(string $schema, string $action): array {
		$block = $this->register['components']['schemas'][$schema]['authorization'];

		return array_values(array_filter($block[$action], 'is_array'));

	}//end conditions()

	/**
	 * The register cascade grants the four staff groups and nobody else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-groups/spec.md#scenario-a-tier-2-learner-attributed-schema-with-no-block-inherits-the-register-cascade
	 */
	public function testTheRegisterCascadeGrantsTheFourStaffGroupsOnly(): void {
		$cascade = $this->register['components']['registers']['learniq']['authorization']['roles'];

		self::assertSame(['read-write'], array_keys($cascade));
		self::assertSame(['instructors', 'hr', 'compliance-officers', 'team-leads'], $cascade['read-write']);

		foreach (['Enrolment', 'GradeEntry'] as $schema) {
			foreach (['create', 'update'] as $action) {
				self::assertContains('instructors', $this->literalGroups($schema, $action), "$schema lets instructors $action");
			}
		}

	}//end testTheRegisterCascadeGrantsTheFourStaffGroupsOnly()

	/**
	 * A learner can neither create a learner-attributed record nor read one that is not theirs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-groups/spec.md#scenario-a-learner-is-refused-both-read-and-write-on-a-tier-2-schema-under-the-register-cascade
	 */
	public function testALearnerHasNoGroupGrantOnLearnerAttributedRecords(): void {
		$cascade = $this->register['components']['registers']['learniq']['authorization']['roles'];
		self::assertNotContains('learners', $cascade['read-write']);

		foreach (['Enrolment', 'GradeEntry'] as $schema) {
			foreach (['read', 'create', 'update'] as $action) {
				self::assertNotContains('learners', $this->literalGroups($schema, $action), "$schema.$action names no learners group");
			}

			// The only read open to a non-staff caller names that caller's own record.
			foreach ($this->conditions($schema, 'read') as $entry) {
				self::assertSame('authenticated', $entry['group']);
				self::assertSame('$userId', $entry['match']['learnerId'] ?? $entry['match']['managerId'] ?? null, "$schema opens a read only to the user the record names");
			}

			self::assertSame([], $this->conditions($schema, 'create'), "$schema opens no create to a non-staff caller");
		}

	}//end testALearnerHasNoGroupGrantOnLearnerAttributedRecords()

	/**
	 * The scope map holds no pseudo-principal, even though Tier-3 reads use `authenticated`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-groups/spec.md#scenario-a-ninth-group-authenticated-is-not-provisioned-it-is-a-reserved-pseudo-principal
	 */
	public function testTheScopeMapNamesNoPseudoPrincipalAsAGroup(): void {
		$scopes = array_keys($this->register['components']['securitySchemes']['oauth2']['flows']['authorizationCode']['scopes']);
		foreach (['authenticated', 'public', 'admin'] as $pseudo) {
			self::assertNotContains($pseudo, $scopes, "$pseudo is a pseudo-principal, never a provisioned group");
		}

		$catalogueRead = $this->register['components']['schemas']['Course']['authorization']['read'];
		self::assertSame('authenticated', $catalogueRead[count($catalogueRead) - 1]['group'], 'the catalogue read does use the pseudo-principal');

	}//end testTheScopeMapNamesNoPseudoPrincipalAsAGroup()

}//end class
