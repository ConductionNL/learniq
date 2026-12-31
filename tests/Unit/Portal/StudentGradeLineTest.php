<?php

/**
 * StudentGradeLine test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupils-grade-shows-its-subject-and-weight
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalFieldWords;
use OCA\Learniq\Portal\StudentPortalCollections;
use PHPUnit\Framework\TestCase;

/**
 * A pupil's grade line reads its subject and test, the value, and how often
 * the grade counts.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupils-grade-shows-its-subject-and-weight
 */
class StudentGradeLineTest extends TestCase {

	/**
	 * The pupil's grade collection, with its words.
	 *
	 * @return array<string, mixed>
	 */
	private function gradesCollection(): array {
		$collection = (new StudentPortalCollections())->studentResultCollections()[0];
		$this->assertSame('studentGrades', $collection['id']);

		return (new PortalFieldWords())->collection(collection: $collection);
	}//end gradesCollection()

	/**
	 * The collection projects the subject, the test, the chapter and the weight.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupils-grade-shows-its-subject-and-weight
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-double-weight-grade
	 */
	public function testGradesProjectSubjectTestChapterAndWeight(): void {
		$fields = $this->gradesCollection()['fields'];

		foreach (['courseName', 'methodName', 'methodBlock', 'weight', 'value'] as $field) {
			$this->assertContains($field, $fields, $field . ' is projected on a pupil grade');
		}
	}//end testGradesProjectSubjectTestChapterAndWeight()

	/**
	 * The chapter and the weight carry their own label: "Chapter" and "Counts".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupils-grade-shows-its-subject-and-weight
	 */
	public function testChapterAndWeightHaveTheirOwnLabels(): void {
		$configs = $this->gradesCollection()['fieldConfigs'];

		$this->assertSame('Chapter', $configs['methodBlock']['label']);
		$this->assertSame('Counts', $configs['weight']['label']);
	}//end testChapterAndWeightHaveTheirOwnLabels()

	/**
	 * The words of the grade line have a Dutch entry, so a Dutch pupil reads them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupils-grade-shows-its-subject-and-weight
	 */
	public function testGradeLineWordsHaveADutchEntry(): void {
		$dutch = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/nl.json'), true)['translations'];
		$configs = $this->gradesCollection()['fieldConfigs'];

		foreach (['methodBlock', 'weight'] as $field) {
			$label = $configs[$field]['label'];
			$this->assertArrayHasKey($label, $dutch, $label . ' has a Dutch entry');
			$this->assertNotSame('', $dutch[$label]);
		}
	}//end testGradeLineWordsHaveADutchEntry()
}//end class
