<?php

/**
 * Unit tests for the additive fields of Cohort, Session and Staff: rows stored before they existed stay valid.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://learniq.nl
 *
 * @spec openspec/specs/school-structure/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A row without a later-added field validates, because the field is optional and carries a safe default or null.
 */
class SchoolStructureAdditiveFieldsRegisterTest extends TestCase {

	/**
	 * The schemas of the register.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas;

	/**
	 * Load the register once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$config = json_decode($raw, true);
		$this->assertIsArray($config);
		$this->schemas = $config['components']['schemas'];
	}//end setUp()

	/**
	 * Scenario: An existing Cohort without a declared kind defaults to teaching.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-an-existing-cohort-without-a-declared-kind-defaults-to-teaching
	 */
	public function testACohortWithoutAKindDefaultsToTeaching(): void {
		$kind = $this->schemas['Cohort']['properties']['kind'];

		$this->assertSame('teaching', $kind['default']);
		$this->assertContains('teaching', $kind['enum']);
		$this->assertNotContains('kind', $this->schemas['Cohort']['required']);
	}//end testACohortWithoutAKindDefaultsToTeaching()

	/**
	 * Scenarios: a pre-existing Cohort without a location or notes resolves them to null.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-pre-existing-cohort-without-a-location-is-unaffected
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-pre-existing-cohort-without-notes-is-unaffected
	 */
	public function testACohortWithoutALocationOrNotesResolvesThemToNull(): void {
		foreach (['locationId', 'notes'] as $name) {
			$property = $this->schemas['Cohort']['properties'][$name];

			$this->assertTrue($property['nullable'], $name . ' must accept null');
			$this->assertNull($property['default'], $name . ' must default to null');
			$this->assertNotContains($name, $this->schemas['Cohort']['required'], $name . ' must be optional');
		}
	}//end testACohortWithoutALocationOrNotesResolvesThemToNull()

	/**
	 * Scenario: A pre-existing Cohort without teacherAssignments is unaffected.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-pre-existing-cohort-without-teacherassignments-is-unaffected
	 */
	public function testACohortWithoutTeacherAssignmentsResolvesToAnEmptyList(): void {
		$property = $this->schemas['Cohort']['properties']['teacherAssignments'];

		$this->assertSame('array', $property['type']);
		$this->assertSame([], $property['default']);
		$this->assertNotContains('teacherAssignments', $this->schemas['Cohort']['required']);
		$this->assertArrayHasKey('teacherIds', $this->schemas['Cohort']['properties'], 'teacherIds stays beside it');
	}//end testACohortWithoutTeacherAssignmentsResolvesToAnEmptyList()

	/**
	 * Scenario: An existing Session without any new field set continues to validate.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-an-existing-session-without-any-new-field-set-continues-to-validate
	 */
	public function testASessionWithoutTheLaterFieldsStillValidates(): void {
		$required = $this->schemas['Session']['required'];
		$later    = ['roomId', 'externalRef', 'substituteTeacherId', 'changeReasonKind', 'changeReason', 'affectedLearnerIds', 'affectedParentIds'];

		foreach ($later as $name) {
			$this->assertArrayHasKey($name, $this->schemas['Session']['properties'], $name . ' must be declared');
			$this->assertNotContains($name, $required, $name . ' must not be required');
		}
	}//end testASessionWithoutTheLaterFieldsStillValidates()

	/**
	 * Scenario: An existing Staff row stays valid.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-an-existing-staff-row-stays-valid
	 */
	public function testAStaffRowWithTheOriginalRolesStaysValid(): void {
		$roles = $this->schemas['Staff']['properties']['roles'];

		$this->assertSame('array', $roles['type']);
		$this->assertContains('teacher', $roles['items']['enum']);
		$this->assertContains('mentor', $roles['items']['enum']);
		$this->assertNotContains('roles', $this->schemas['Staff']['required']);
	}//end testAStaffRowWithTheOriginalRolesStaysValid()
}//end class
