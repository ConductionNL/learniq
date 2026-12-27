<?php

/**
 * The assessment fields that carry a level and a competency tag (assessment spec).
 *
 * An AssessmentResult records the referentieniveau a pupil reached, and an
 * Item carries competency ids beside its subject tags. These tests read the
 * shipped register, so a renamed value, a lost field or a tag field that
 * starts overwriting the other fails them.
 *
 * @category Test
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
 * @spec openspec/specs/assessment/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The AssessmentResult level field and the Item tag fields.
 */
class AssessmentResultAndItemFieldsTest extends TestCase {

	/**
	 * One schema of the shipped register.
	 *
	 * @param string $name Schema name.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $name): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas'][$name];

	}//end schema()

	/**
	 * The referentieniveau is stored on the attempt and holds the six statutory levels.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-an-assessmentresult-records-the-referentieniveau-achieved
	 */
	public function testAnAssessmentResultRecordsTheReferentieniveauAchieved(): void {
		$level = $this->schema('AssessmentResult')['properties']['referentieniveau'];

		self::assertSame('string', $level['type']);
		self::assertSame(['1F', '1S', '2F', '2S', '3F', '3S'], $level['enum']);
		self::assertTrue($level['nullable'], 'an attempt that is no taal or rekenen test leaves it empty');
		self::assertNull($level['default']);

	}//end testAnAssessmentResultRecordsTheReferentieniveauAchieved()

	/**
	 * A learner's levels over time come from the result history: each result names its learner and keeps its own level.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-learners-referentieniveau-history-is-visible-over-time
	 */
	public function testALearnersLevelHistoryNeedsNoSchemaBeyondTheResultsThemselves(): void {
		$result = $this->schema('AssessmentResult');

		self::assertArrayHasKey('learnerId', $result['properties'], 'results are queried by learnerId');
		self::assertArrayHasKey('referentieniveau', $result['properties']);

	}//end testALearnersLevelHistoryNeedsNoSchemaBeyondTheResultsThemselves()

	/**
	 * Competency ids and subject tags are two separate list fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-an-item-author-tags-items-by-competency-for-cross-bank-search-without-affecting-grading
	 */
	public function testAnItemCarriesCompetencyIdsBesideItsSubjectTags(): void {
		$properties = $this->schema('Item')['properties'];

		foreach (['competencyIds', 'subjectTags'] as $field) {
			self::assertSame('array', $properties[$field]['type'], "$field is a list");
			self::assertSame([], $properties[$field]['default'], "$field starts empty, so an existing item is unchanged");
		}

		self::assertSame('uuid', $properties['competencyIds']['items']['format'], 'competency ids are uuids');
		self::assertSame('string', $properties['subjectTags']['items']['type'], 'subject tags are free text');
		self::assertArrayNotHasKey('format', $properties['subjectTags']['items']);

	}//end testAnItemCarriesCompetencyIdsBesideItsSubjectTags()

}//end class
