<?php

/**
 * Unit tests for the `course-quality` report template fragment.
 *
 * The template is declarative, so the enforceable surface is its shape: one
 * data source on the CourseQualityScore roll-ups, every filter bound to a
 * declared parameter, and every grouped field a real property of that schema.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/course-quality-engine-template/specs
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the course-quality report template against the register schema.
 */
#[CoversNothing]
class CourseQualityReportTemplateTest extends TestCase {

	/**
	 * The shipped template.
	 *
	 * @var array<string, mixed>
	 */
	private array $template;

	/**
	 * The CourseQualityScore schema properties.
	 *
	 * @var array<string, mixed>
	 */
	private array $properties;

	/**
	 * Load the fragment and the register schema.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/30-course-quality-template.json'), true, 512, JSON_THROW_ON_ERROR);
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$this->template = $fragment['components']['objects'][0];
		$this->properties = $register['components']['schemas']['CourseQualityScore']['properties'];
	}//end setUp()

	/**
	 * The template is owned by learniq and sits in the report-templates register.
	 *
	 * @return void
	 */
	public function testTemplateIsOwnedByLearniq(): void {
		$this->assertSame('course-quality', $this->template['slug']);
		$this->assertSame('learniq', $this->template['app']);
		$this->assertSame('report-templates', $this->template['@self']['register']);
		$this->assertSame('report-templates', $this->template['@self']['schema']);
	}//end testTemplateIsOwnedByLearniq()

	/**
	 * Every filter of the single data source is bound to a declared parameter on a real property.
	 *
	 * @return void
	 */
	public function testDataSourceFiltersAreDeclaredParameters(): void {
		$source = $this->template['dataSource'];
		$this->assertSame('CourseQualityScore', $source['schema']);
		$parameters = array_column($this->template['parameters'], 'name');
		foreach ($source['filters'] as $property => $filter) {
			$this->assertArrayHasKey($property, $this->properties);
			$this->assertContains($filter['$param'], $parameters);
		}

		$required = array_column(array_filter($this->template['parameters'], static fn (array $p): bool => $p['required']), 'name');
		$this->assertSame(['courseId'], array_values($required));
	}//end testDataSourceFiltersAreDeclaredParameters()

	/**
	 * Each section groups and measures properties the schema really has.
	 *
	 * @return void
	 */
	public function testSectionsUseRealProperties(): void {
		$keys = [];
		foreach ($this->template['sections'] as $section) {
			$keys[] = $section['key'];
			$this->assertSame('grouped', $section['type']);
			$this->assertArrayHasKey($section['groupBy'], $this->properties);
			$this->assertArrayNotHasKey('register', $section, 'A template has one data source.');
			$columns = ($section['metrics'] ?? [$section]);
			foreach ($columns as $column) {
				if (isset($column['expression']) === true) {
					preg_match_all('/(?:SUM|AVG)\(([A-Za-z]+)\)/', $column['expression'], $named);
					foreach ($named[1] as $field) {
						$this->assertArrayHasKey($field, $this->properties);
					}
					continue;
				}
				$this->assertArrayHasKey($column['field'], $this->properties);
				$this->assertContains($this->properties[$column['field']]['type'], ['integer', 'number']);
			}
		}

		$this->assertSame(['score-per-year', 'trend-per-period'], $keys);
	}//end testSectionsUseRealProperties()
}//end class
