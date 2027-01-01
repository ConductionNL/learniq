<?php

/**
 * Learniq assessment item reference tests.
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
 * How the assessment schema (slug exam) refers to items and holds a timed test with a pass mark.
 */
class AssessmentItemReferencesRegisterTest extends TestCase {
	use RegisterSchemaPayloads;

	private const TENANT = '33333333-3333-4333-8333-333333333333';

	private const ITEM = '44444444-4444-4444-8444-444444444444';

	/**
	 * A test payload that refers to the one item.
	 *
	 * @param string $title The title of the test.
	 *
	 * @return array<string, mixed>
	 */
	private static function testWithTheItem(string $title): array {
		return [
			'title'     => $title,
			'tenant_id' => self::TENANT,
			'itemRefs'  => [['itemId' => self::ITEM, 'points' => 1]],
		];
	}//end testWithTheItem()

	/**
	 * Two tests refer to the same item by its id, so the item is held once and not copied into either test.
	 *
	 * @return void
	 * @spec   openspec/specs/assessment/spec.md#scenario-two-tests-use-the-same-item
	 */
	public function testTwoTestsReferToTheSameItemById(): void {
		$this->assertNull(self::schemaError(slug: 'exam', payload: self::testWithTheItem('Toets blok 3')));
		$this->assertNull(self::schemaError(slug: 'exam', payload: self::testWithTheItem('Herkansing blok 3')));

		$ref = self::shippedSchema(slug: 'exam')['properties']['itemRefs']['items'];
		$this->assertEqualsCanonicalizing(['itemId', 'points'], array_keys($ref['properties']));
		$this->assertSame('uuid', $ref['properties']['itemId']['format']);
	}//end testTwoTestsReferToTheSameItemById()

	/**
	 * A reference that carries no item id is refused.
	 *
	 * @return void
	 */
	public function testAReferenceWithoutAnItemIdIsRefused(): void {
		$payload             = self::testWithTheItem('Toets blok 3');
		$payload['itemRefs'] = [['points' => 1]];

		$this->assertNotNull(self::schemaError(slug: 'exam', payload: $payload));
	}//end testAReferenceWithoutAnItemIdIsRefused()

	/**
	 * A timed test with a pass mark stores its time limit, its scoring scheme and its pass mark.
	 *
	 * @return void
	 * @spec   openspec/specs/assessment/spec.md#scenario-a-teacher-builds-a-timed-test-with-a-pass-mark
	 */
	public function testATimedTestKeepsItsTimeLimitAndPassMark(): void {
		$payload                     = self::testWithTheItem('Toets blok 3');
		$payload['timeLimitMinutes'] = 45;
		$payload['scoringScheme']    = 'passMark';
		$payload['passMark']         = 5.5;

		$this->assertNull(self::schemaError(slug: 'exam', payload: $payload));

		$properties = self::shippedSchema(slug: 'exam')['properties'];
		$this->assertContains('passMark', $properties['scoringScheme']['enum']);
		$this->assertContains($properties['passMark']['type'], ['number', 'integer']);
	}//end testATimedTestKeepsItsTimeLimitAndPassMark()
}//end class
