<?php

/**
 * Unit tests for the authorization data model the register declares.
 *
 * Asserts the declared `authorization` blocks and the OAuth2 scope map of
 * `lib/Settings/learniq_register.json`, the file OpenRegister reads to enforce
 * RBAC and to provision groups. Enforcement itself runs in OpenRegister core.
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
 *
 * @spec openspec/specs/rbac-groups/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the declared RBAC blocks and the group scope map.
 */
class RbacGroupsRegisterTest extends TestCase {

	/**
	 * Decoded register configuration.
	 *
	 * @var array<string, mixed>
	 */
	private array $config;

	/**
	 * Load the register configuration once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$decoded = json_decode($raw, true);
		$this->assertIsArray($decoded, 'learniq_register.json must be valid JSON');
		$this->config = $decoded;

	}//end setUp()

	/**
	 * Return the literal group names of one authorization action.
	 *
	 * @param string $schema Schema name.
	 * @param string $action Authorization action.
	 *
	 * @return array<int, string> The string entries, conditional entries left out.
	 */
	private function literalGroups(string $schema, string $action): array {
		$block = $this->config['components']['schemas'][$schema]['authorization'] ?? null;
		$this->assertIsArray($block, "$schema MUST declare an authorization block");
		$this->assertArrayHasKey($action, $block, "$schema.authorization MUST declare $action");

		return array_values(array_filter($block[$action], 'is_string'));
	}//end literalGroups()

	/**
	 * A read-only group of a profile is admitted by a literal entry.
	 *
	 * @return void
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-a-member-of-the-assigned-profile-is-admitted
	 */
	public function testProfileBMembersAreAdmittedToBsaDecision(): void {
		$read = $this->literalGroups('BsaDecision', 'read');
		$this->assertContains('compliance-officers', $read);
		$this->assertContains('team-leads', $read);

	}//end testProfileBMembersAreAdmittedToBsaDecision()

	/**
	 * A staff group the profile does not name is not admitted.
	 *
	 * @return void
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-a-user-in-a-tier-1-schemas-non-assigned-staff-group-is-still-refused
	 */
	public function testCredentialRefusesInstructorsAndNamesOnlyItsProfile(): void {
		$read = $this->literalGroups('Credential', 'read');
		$this->assertNotContains('instructors', $read);
		$this->assertContains('hr', $read);
		$this->assertContains('compliance-officers', $read);

	}//end testCredentialRefusesInstructorsAndNamesOnlyItsProfile()

	/**
	 * A Tier-1 schema names no learner group, so a non-member is refused.
	 *
	 * @return void
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-a-non-member-is-refused-read-on-a-tier-1-schema-the-exposure-this-change-closes
	 */
	public function testDossierNoteReadIsLimitedToNamedStaffGroups(): void {
		$read = $this->literalGroups('DossierNote', 'read');
		$this->assertEqualsCanonicalizing(['instructors', 'compliance-officers'], $read);
		$this->assertNotContains('learners', $read);
		$this->assertNotContains('authenticated', $read);

	}//end testDossierNoteReadIsLimitedToNamedStaffGroups()

	/**
	 * The register cascade grants read, create and update to four staff groups
	 * and nothing else: no `delete` key on the authorization block, no `delete`
	 * action on the one role, and neither `admin` nor `learners` named. A schema
	 * on the cascade therefore leaves delete to OpenRegister's default for an
	 * unlisted action once the block is non-empty (admin or owner only).
	 *
	 * @return void
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-delete-is-admin-only-by-omission-not-by-an-explicit-rule
	 */
	public function testTheRegisterCascadeGrantsNoDeleteAndNamesNoLearnerGroup(): void {
		$register = $this->config['components']['registers']['learniq'];

		$this->assertSame(['roles'], array_keys($register['authorization']));
		$this->assertSame(['read-write'], array_keys($register['authorization']['roles']));
		$this->assertEqualsCanonicalizing(
			['instructors', 'hr', 'compliance-officers', 'team-leads'],
			$register['authorization']['roles']['read-write']
		);

		$roles = $register['configuration']['roles'];
		$this->assertCount(1, $roles);
		$this->assertSame(['read', 'create', 'update'], $roles[0]['actions']);
		$this->assertNotContains('delete', $roles[0]['actions']);
		$this->assertNotContains('admin', $register['authorization']['roles']['read-write']);
		$this->assertNotContains('learners', $register['authorization']['roles']['read-write']);

	}//end testTheRegisterCascadeGrantsNoDeleteAndNamesNoLearnerGroup()

	/**
	 * Profile 3a excludes instructors from write, profile 3b includes them.
	 *
	 * @return void
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-write-is-staff-only-in-both-profiles-but-which-staff-differs
	 */
	public function testWriteStaffDiffersBetweenGradeScaleAndLesson(): void {
		$scale = $this->literalGroups('GradeScale', 'update');
		$lesson = $this->literalGroups('Lesson', 'update');

		$this->assertEqualsCanonicalizing(['compliance-officers', 'team-leads'], $scale);
		$this->assertNotContains('instructors', $scale);
		$this->assertEqualsCanonicalizing(['instructors', 'hr', 'compliance-officers', 'team-leads'], $lesson);

	}//end testWriteStaffDiffersBetweenGradeScaleAndLesson()

	/**
	 * The scope map alone lists the eight canonical groups and no reserved principal.
	 *
	 * @return void
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-the-scope-map-alone-yields-every-group-this-register-depends-on
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-a-group-declared-only-in-the-scope-map-referenced-by-no-authorization-block-is-still-provisioned
	 */
	public function testScopeMapListsTheEightCanonicalGroupsAndNoReservedPrincipal(): void {
		$scopes = $this->config['components']['securitySchemes']['oauth2']['flows']['authorizationCode']['scopes'] ?? null;
		$this->assertIsArray($scopes);

		$groups = array_keys($scopes);
		foreach (['instructors', 'hr', 'compliance-officers', 'team-leads', 'learners', 'coordinators', 'guardians', 'administration-managers'] as $group) {
			$this->assertContains($group, $groups, "scope map MUST list $group");
		}

		$this->assertNotContains('admin', $groups);
		$this->assertNotContains('public', $groups);

	}//end testScopeMapListsTheEightCanonicalGroupsAndNoReservedPrincipal()

	/**
	 * `learners` is in the scope map although no schema grants it a literal entry on Tier-1 care records.
	 *
	 * @return void
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-a-group-declared-only-in-the-scope-map-referenced-by-no-authorization-block-is-still-provisioned
	 */
	public function testLearnersIsProvisionedFromTheScopeMapOnly(): void {
		$scopes = $this->config['components']['securitySchemes']['oauth2']['flows']['authorizationCode']['scopes'];
		$this->assertArrayHasKey('learners', $scopes);

		foreach (['DossierNote', 'BsaDecision', 'Credential', 'LearnerProfile'] as $schema) {
			$this->assertNotContains('learners', $this->literalGroups($schema, 'read'), "$schema MUST NOT grant learners a literal read entry");
		}

	}//end testLearnersIsProvisionedFromTheScopeMapOnly()

	/**
	 * No schema carries the unread decoy key, so DossierNote and every other schema show one authorization key.
	 *
	 * @return void
	 * @spec   openspec/specs/rbac-groups/spec.md#scenario-a-schema-that-gets-a-real-block-has-the-decoy-key-removed-not-merely-superseded
	 */
	public function testNoSchemaCarriesTheDecoyAuthorizationKey(): void {
		foreach ($this->config['components']['schemas'] as $name => $schema) {
			$this->assertArrayNotHasKey('x-openregister-authorization', $schema, "$name MUST NOT carry the decoy key");
		}

		$this->assertArrayHasKey('authorization', $this->config['components']['schemas']['DossierNote']);

	}//end testNoSchemaCarriesTheDecoyAuthorizationKey()
}//end class
