<?php

/**
 * The course quality report template: where it reads, which columns it lists and which formats it renders.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/course-quality-report-template/specs/course-evaluation/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters -- PHPUnit assertion helpers take positional arguments.

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The shipped template, read as OpenRegister imports it.
 */
class CourseQualityReportTemplateTest extends TestCase {

	/**
	 * The course-quality seed object of the register configuration.
	 *
	 * @return array<string, mixed>
	 */
	private function template(): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/learniq_register.json';
		$base = json_decode((string)file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

		foreach (($base['components']['objects'] ?? []) as $object) {
			if (($object['@self']['slug'] ?? null) === 'course-quality') {
				return $object;
			}
		}

		$this->fail('No course quality report template is shipped.');
	}//end template()

	/**
	 * The template reads the quality scores of one course, every teacher's rows, and declares no optional parameter.
	 *
	 * @return void
	 */
	public function testItReadsTheScoresOfOneCourseWithNoOptionalParameter(): void {
		$template = $this->template();

		$this->assertSame('report-templates', $template['@self']['schema']);
		$this->assertSame('learniq', $template['app']);
		$this->assertSame('course-quality-score', $template['dataSource']['schema']);
		$this->assertSame(['$param' => 'course'], $template['dataSource']['filters']['courseId']);
		// An optional parameter used in a filter makes the engine refuse a render that omits it.
		$this->assertSame(['courseId'], array_keys($template['dataSource']['filters']));

		$required = [];
		foreach ($template['parameters'] as $parameter) {
			$required[$parameter['name']] = $parameter['required'];
		}

		$this->assertSame(['course' => true], $required);
	}//end testItReadsTheScoresOfOneCourseWithNoOptionalParameter()

	/**
	 * The trend lists the old report's five figures, oldest period first.
	 *
	 * @return void
	 */
	public function testTheTrendListsTheFiguresOldestFirst(): void {
		$template = $this->template();

		$this->assertCount(1, $template['sections']);
		$section = $template['sections'][0];
		$this->assertSame('rows', $section['type']);
		$this->assertSame(
			['academicYear', 'period', 'teacherId', 'averageOverallScore', 'responseCount', 'invitationCount', 'responseRate'],
			$section['columns']
		);
		$this->assertSame(['field' => 'academicYear', 'direction' => 'asc'], $section['sort']);
	}//end testTheTrendListsTheFiguresOldestFirst()

	/**
	 * Every column is a property of the quality score schema, and every format is one the engine writes.
	 *
	 * @return void
	 */
	public function testEveryColumnIsASchemaPropertyAndEveryFormatIsKnown(): void {
		$path   = dirname(__DIR__, 3) . '/lib/Settings/learniq_register.json';
		$base   = json_decode((string)file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
		$schema = $base['components']['schemas']['CourseQualityScore']['properties'];

		foreach ($this->template()['sections'][0]['columns'] as $column) {
			$this->assertArrayHasKey($column, $schema);
		}

		$this->assertSame(
			['json', 'csv', 'xlsx', 'ods', 'html', 'pdf'],
			$this->template()['formats']
		);
	}//end testEveryColumnIsASchemaPropertyAndEveryFormatIsKnown()
}//end class
