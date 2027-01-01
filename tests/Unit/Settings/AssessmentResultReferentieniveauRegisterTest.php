<?php

/**
 * Learniq assessment result referentieniveau tests.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/assessment/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Tests\Support\RegisterSchemaPayloads;
use PHPUnit\Framework\TestCase;

/**
 * The referentieniveau property of the AssessmentResult schema.
 */
class AssessmentResultReferentieniveauRegisterTest extends TestCase {
	use RegisterSchemaPayloads;

	/**
	 * A result payload with the given referentieniveau.
	 *
	 * @param string|null $level The level to write.
	 *
	 * @return array<string, mixed>
	 */
	private static function payload(?string $level): array {
		$payload = [
			'assessmentId' => '11111111-1111-4111-8111-111111111111',
			'learnerId'    => '22222222-2222-4222-8222-222222222222',
			'tenant_id'    => '33333333-3333-4333-8333-333333333333',
		];
		if ($level !== null) {
			$payload['referentieniveau'] = $level;
		}

		return $payload;
	}//end payload()

	/**
	 * Every statutory level is accepted, and a level outside the six is refused.
	 *
	 * @return void
	 * @spec   openspec/specs/assessment/spec.md#scenario-an-assessmentresult-records-the-referentieniveau-achieved
	 */
	public function testEveryStatutoryLevelIsAcceptedAndNoOtherOne(): void {
		foreach (['1F', '1S', '2F', '2S', '3F', '3S'] as $level) {
			$this->assertNull(self::schemaError(slug: 'assessment-result', payload: self::payload($level)), $level);
		}

		$this->assertNotNull(self::schemaError(slug: 'assessment-result', payload: self::payload('4F')));
	}//end testEveryStatutoryLevelIsAcceptedAndNoOtherOne()

	/**
	 * A result without a level is still valid, so an assessment that is not taal or rekenen needs none.
	 *
	 * @return void
	 */
	public function testAResultWithoutALevelIsValid(): void {
		$this->assertNull(self::schemaError(slug: 'assessment-result', payload: self::payload(null)));

		$schema = self::shippedSchema(slug: 'assessment-result');
		$this->assertNotContains('referentieniveau', $schema['required']);
	}//end testAResultWithoutALevelIsValid()

	/**
	 * The level sits on the result next to the learner, so a learner's results read as a history by learner id.
	 *
	 * @return void
	 * @spec   openspec/specs/assessment/spec.md#scenario-a-learners-referentieniveau-history-is-visible-over-time
	 */
	public function testTheLevelSitsOnTheResultNextToTheLearner(): void {
		$schema = self::shippedSchema(slug: 'assessment-result');

		$this->assertContains('learnerId', $schema['required']);
		$this->assertArrayHasKey('referentieniveau', $schema['properties']);
		$this->assertArrayHasKey('submittedAt', $schema['properties']);
	}//end testTheLevelSitsOnTheResultNextToTheLearner()
}//end class
