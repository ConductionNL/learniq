<?php

/**
 * Learniq LessonCompletion schema test.
 *
 * A LessonCompletion is one OpenRegister object per learner and lesson. It has no
 * lifecycle, because a completion fact has no workflow states, and only the
 * learner themself, an admin and a teacher can read it.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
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
 * @spec openspec/specs/progress-tracking/spec.md#scenario-lessoncompletion-objects-persist-in-openregister
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the stored shape and the read audience of LessonCompletion.
 */
class LessonCompletionSchemaTest extends TestCase {

	/**
	 * The LessonCompletion schema as shipped.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas']['LessonCompletion'];
	}//end schema()

	/**
	 * The row carries the fields the spec names, and the identifying ones are required.
	 *
	 * @return void
	 */
	public function testTheRowCarriesTheSpecifiedFields(): void {
		$schema = $this->schema();

		foreach (['learnerId', 'learnerRef', 'lessonId', 'courseId', 'enrolmentId', 'source', 'verb', 'score', 'completedAt', 'tenant_id'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $schema['properties'], message: $field);
		}

		foreach (['learnerId', 'lessonId', 'courseId', 'source', 'completedAt', 'tenant_id'] as $field) {
			$this->assertContains(needle: $field, haystack: $schema['required'], message: $field);
		}

		foreach (['learnerRef', 'enrolmentId', 'verb', 'score'] as $field) {
			$this->assertNotContains(needle: $field, haystack: $schema['required'], message: $field);
			$this->assertTrue(condition: $schema['properties'][$field]['nullable'], message: $field);
		}

		$this->assertSame(expected: ['xapi', 'manual'], actual: $schema['properties']['source']['enum']);
		$this->assertSame(expected: 'Lesson', actual: $schema['properties']['lessonId']['$ref']);
		$this->assertSame(expected: 'Course', actual: $schema['properties']['courseId']['$ref']);
		$this->assertSame(expected: 'Enrolment', actual: $schema['properties']['enrolmentId']['$ref']);
	}//end testTheRowCarriesTheSpecifiedFields()

	/**
	 * A completion fact has no workflow states, so the schema declares no lifecycle.
	 *
	 * @return void
	 */
	public function testThereIsNoLifecycle(): void {
		$this->assertArrayNotHasKey(key: 'x-openregister-lifecycle', array: $this->schema());
	}//end testThereIsNoLifecycle()

	/**
	 * Only admin, teacher and the learner's own rows can be read, never a broad audience.
	 *
	 * @return void
	 */
	public function testOnlyTheLearnerAnAdminAndATeacherCanRead(): void {
		$read = ($this->schema()['x-property-rbac']['read'] ?? []);

		$this->assertSame(
			expected: [
				['role' => 'admin'],
				['role' => 'teacher'],
				['match' => ['field' => 'learnerId', 'operator' => 'eq', 'value' => '$userId']],
			],
			actual: $read['anyOf']
		);

		$encoded = json_encode($read);
		$this->assertStringNotContainsString(needle: 'authenticated', haystack: $encoded);
		$this->assertStringNotContainsString(needle: 'public', haystack: $encoded);
	}//end testOnlyTheLearnerAnAdminAndATeacherCanRead()
}//end class
