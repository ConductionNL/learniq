<?php

/**
 * Unit tests for the Staff and SubjectTeacherAssignment scenarios of school-structure that the register and the Dutch catalogue decide.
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
 * Staff role tags and per-subject teacher assignments are declared as the scenarios describe.
 */
class SchoolStructureStaffScenariosTest extends TestCase {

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
	 * Scenario: A VO class has a different teacher per subject.
	 *
	 * @return void
	 */
	public function testAnAssignmentNamesACohortACourseAndATeacher(): void {
		$assignment = $this->schemas['SubjectTeacherAssignment'];

		$this->assertSame('Cohort', $assignment['properties']['cohortId']['$ref']);
		$this->assertSame('Course', $assignment['properties']['courseId']['$ref']);
		$this->assertContains('teacherId', $assignment['required']);
		$this->assertArrayNotHasKey('teacherIds', $assignment['properties'], 'independent of Cohort.teacherIds');
		$this->assertArrayHasKey('teacherIds', $this->schemas['Cohort']['properties']);
	}//end testAnAssignmentNamesACohortACourseAndATeacher()

	/**
	 * Scenario: A school records its exam secretary and its decaan.
	 *
	 * @return void
	 */
	public function testAStaffMemberCanHoldSeveralCounsellorAndExamRoles(): void {
		$roles = $this->schemas['Staff']['properties']['roles'];

		$this->assertSame('array', $roles['type']);
		foreach (['teacher', 'career-counsellor', 'exam-secretary'] as $role) {
			$this->assertContains($role, $roles['items']['enum'], $role . ' must be a valid role tag');
		}
	}//end testAStaffMemberCanHoldSeveralCounsellorAndExamRoles()

	/**
	 * Scenario: The roles picker shows labels, not codes.
	 *
	 * @return void
	 */
	public function testTheDutchCatalogueLabelsTheCounsellorAndExamRoles(): void {
		$raw = file_get_contents(__DIR__ . '/../../../l10n/source/nl.json');
		$this->assertNotFalse($raw);

		$translations = json_decode($raw, true)['translations'];

		$this->assertSame('Examensecretaris', $translations['Exam secretary']);
		$this->assertSame('Vertrouwenspersoon', $translations['Confidential counsellor']);
	}//end testTheDutchCatalogueLabelsTheCounsellorAndExamRoles()
}//end class
