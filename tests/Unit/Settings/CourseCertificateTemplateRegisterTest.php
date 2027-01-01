<?php

/**
 * Unit tests for the certificate template a course names.
 *
 * Asserts what `lib/Settings/learniq_register.json` declares for the course's
 * `certificateTemplateSlug`, the field the schema-driven course form renders as
 * "Certificaatsjabloon", and that the retired file path is gone from the form.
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
 * @spec openspec/specs/certification/spec.md#requirement-a-course-names-the-template-its-certificates-are-printed-on
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the course's certificate template field in the register.
 */
class CourseCertificateTemplateRegisterTest extends TestCase {

	/**
	 * The properties of the Course schema.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $course;

	/**
	 * Load the Course schema once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse(condition: $raw, message: 'learniq_register.json must be readable');

		$decoded = json_decode(json: $raw, associative: true);
		$this->assertIsArray(actual: $decoded, message: 'learniq_register.json must be valid JSON');
		$this->course = $decoded['components']['schemas']['Course']['properties'];

	}//end setUp()

	/**
	 * A teacher sets the template: the course stores `certificateTemplateSlug`
	 * as a plain string, empty until set, under the label "Certificate template".
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-a-teacher-sets-the-template
	 */
	public function testATeacherSetsTheTemplate(): void {
		$this->assertArrayHasKey(key: 'certificateTemplateSlug', array: $this->course);
		$field = $this->course['certificateTemplateSlug'];

		$this->assertSame(expected: 'string', actual: $field['type']);
		$this->assertTrue(condition: $field['nullable'] ?? false, message: 'a course starts without a certificate template');
		$this->assertSame(expected: 'Certificate template', actual: $field['title']);
		$this->assertArrayNotHasKey(key: 'enum', array: $field, message: 'any filinq template slug, such as vca-basis, is accepted');

	}//end testATeacherSetsTheTemplate()

	/**
	 * The form label is "Certificaatsjabloon" in Dutch.
	 *
	 * @return void
	 */
	public function testTheLabelReadsCertificaatsjabloonInDutch(): void {
		$raw = file_get_contents(filename: __DIR__ . '/../../../l10n/source/nl.json');
		$this->assertNotFalse(condition: $raw);
		$nl = json_decode(json: $raw, associative: true);

		$this->assertSame(expected: 'Certificaatsjabloon', actual: $nl['translations']['Certificate template'] ?? null);

	}//end testTheLabelReadsCertificaatsjabloonInDutch()

	/**
	 * The retired file path no longer appears on the course form.
	 *
	 * @return void
	 */
	public function testTheRetiredPathIsNotOnTheCourseForm(): void {
		$this->assertArrayNotHasKey(key: 'certificateTemplate', array: $this->course);

	}//end testTheRetiredPathIsNotOnTheCourseForm()
}//end class
