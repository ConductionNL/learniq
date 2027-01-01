<?php

/**
 * Learniq group roster shows each pupil's leerjaar.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-sees-each-pupils-leerjaar-on-the-group-roster
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * The CohortDetail roster lists the group's enrolments with the enrolment's own leerjaar next to learner and course.
 */
class CohortRosterShowsLeerjaarTest extends TestCase {

	/**
	 * The roster widget of the CohortDetail page.
	 *
	 * @return array<string, mixed>
	 */
	private function roster(): array {
		$json  = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.d/learning.json'), true);
		$pages = array_values(array_filter((array)$json['pages'], static fn (array $page): bool => ($page['id'] ?? '') === 'CohortDetail'));

		$this->assertCount(expectedCount: 1, haystack: $pages, message: 'CohortDetail must be declared once');

		$widgets = array_values(
			array_filter(
				(array)($pages[0]['config']['widgets'] ?? []),
				static fn (array $widget): bool => ($widget['content']['schema'] ?? '') === 'Enrolment'
			)
		);

		$this->assertCount(expectedCount: 1, haystack: $widgets, message: 'CohortDetail lists its enrolments once');

		return $widgets[0];
	}//end roster()

	/**
	 * The roster reads the Enrolment rows of the group and shows learner, leerjaar and course in that order.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-sees-each-pupils-leerjaar-on-the-group-roster
	 */
	public function testTheGroupRosterShowsEachEnrolmentsLeerjaar(): void {
		$content = $this->roster()['content'];

		$this->assertSame(expected: ['cohortId' => '@objectId'], actual: $content['filter']);
		$this->assertSame(
			expected: ['learnerId', 'leerjaar', 'courseId'],
			actual: array_slice(array: array_column(array: $content['columns'], column_key: 'key'), offset: 0, length: 3)
		);
	}//end testTheGroupRosterShowsEachEnrolmentsLeerjaar()

	/**
	 * The leerjaar the roster shows is a property of the Enrolment schema, so the column reads a declared field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-sees-each-pupils-leerjaar-on-the-group-roster
	 */
	public function testTheLeerjaarColumnReadsADeclaredEnrolmentProperty(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		$this->assertArrayHasKey(key: 'leerjaar', array: $register['components']['schemas']['Enrolment']['properties']);
	}//end testTheLeerjaarColumnReadsADeclaredEnrolmentProperty()
}//end class
