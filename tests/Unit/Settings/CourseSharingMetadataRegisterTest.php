<?php

/**
 * Unit tests for the sharing metadata of Course and Lesson: four optional properties, so older rows stay valid.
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
 * @spec openspec/specs/course-management/spec.md#requirement-courses-and-lessons-carry-sharing-metadata-aligned-to-nl-lom
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Course and Lesson declare license, author, subject and educationalLevels, and none of them is required.
 */
class CourseSharingMetadataRegisterTest extends TestCase {

	private const FIELDS = ['license', 'author', 'subject', 'educationalLevels'];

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
	 * Scenario: An existing course without metadata stays valid.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-an-existing-course-without-metadata-stays-valid
	 */
	public function testACourseAndALessonWithoutTheFourFieldsStayValid(): void {
		foreach (['Course', 'Lesson'] as $schema) {
			foreach (self::FIELDS as $field) {
				$this->assertArrayHasKey($field, $this->schemas[$schema]['properties'], $schema . '.' . $field . ' must be declared');
				$this->assertNotContains($field, $this->schemas[$schema]['required'] ?? [], $schema . '.' . $field . ' must stay optional');
			}
		}
	}//end testACourseAndALessonWithoutTheFourFieldsStayValid()

	/**
	 * Scenario: A teacher marks a course as openly licensed (the values the schema accepts).
	 *
	 * @return void
	 */
	public function testTheLicenceIsOneOfTheNamedLicences(): void {
		$enum = $this->schemas['Course']['properties']['license']['enum'];

		$this->assertContains('CC-BY-SA-4.0', $enum);
		$this->assertContains('all-rights-reserved', $enum);
		$this->assertCount(8, $enum);
		$this->assertSame($enum, $this->schemas['Lesson']['properties']['license']['enum'], 'a lesson accepts the same licences');
		$this->assertSame('array', $this->schemas['Course']['properties']['educationalLevels']['type']);
	}//end testTheLicenceIsOneOfTheNamedLicences()
}//end class
