<?php

/**
 * An LtiToolPlacement carries its grade passback mapping as plain fields.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Pins the grade passback fields of the LtiToolPlacement schema.
 */
class LtiToolPlacementGradePassbackFieldsTest extends TestCase {

	/**
	 * The LtiToolPlacement schema from the shipped register.
	 *
	 * @return array<string, mixed>
	 */
	private static function placement(): array {
		$register = json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json'),
			associative: true
		);

		return $register['components']['schemas']['LtiToolPlacement'];
	}//end placement()

	/**
	 * The three mapping fields are stored on the placement, each pointing at its own
	 * record, and optional so a placement that feeds no grade stays valid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-a-placement-configured-for-grade-passback-names-its-curriculum-mapping
	 */
	public function testAPlacementConfiguredForGradePassbackNamesItsCurriculumMapping(): void {
		$schema     = self::placement();
		$properties = $schema['properties'];
		$required   = ($schema['required'] ?? []);

		$this->assertSame(expected: 'CurriculumPlan', actual: ($properties['curriculumPlanId']['$ref'] ?? null));
		$this->assertSame(expected: 'GradeScale', actual: ($properties['gradeScaleId']['$ref'] ?? null));
		$this->assertSame(expected: 'string', actual: ($properties['gradeEntryComponentId']['type'] ?? null));

		foreach (['curriculumPlanId', 'gradeEntryComponentId', 'gradeScaleId'] as $field) {
			$this->assertTrue(condition: ($properties[$field]['nullable'] ?? false), message: $field . ' must be nullable.');
			$this->assertNotContains(needle: $field, haystack: $required, message: $field . ' must not be required.');
		}
	}//end testAPlacementConfiguredForGradePassbackNamesItsCurriculumMapping()

	/**
	 * A placement requires its OpenConnector deployment and may name its lesson. This pins
	 * the schema half of the registration scenario only; the Lesson's contentType and
	 * contentRef are set by the importer and the authoring flow.
	 *
	 * @return void
	 */
	public function testAnLtiToolPlacementNamesItsOpenconnectorRegistration(): void {
		$schema     = self::placement();
		$properties = $schema['properties'];

		$this->assertSame(expected: 'uuid', actual: ($properties['openconnectorDeploymentId']['format'] ?? null));
		$this->assertContains(needle: 'openconnectorDeploymentId', haystack: $schema['required']);
		$this->assertSame(expected: 'Lesson', actual: ($properties['lessonId']['$ref'] ?? null));
		$this->assertNotContains(needle: 'lessonId', haystack: $schema['required']);
	}//end testAnLtiToolPlacementNamesItsOpenconnectorRegistration()
}//end class
