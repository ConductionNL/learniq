<?php

/**
 * The GradeEntry method-test declaration of the shipped register.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads `sourceKind`, `methodName` and `methodBlock` of the GradeEntry schema.
 */
#[CoversNothing]
class GradeEntryMethodTestMarkTest extends TestCase {

	/**
	 * The GradeEntry schema definition.
	 *
	 * @return array<string, mixed>
	 */
	private static function gradeEntry(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas']['GradeEntry'];
	}//end gradeEntry()

	/**
	 * A method-test mark is a valid source kind, and `methodName` and
	 * `methodBlock` are the optional string fields that tell it apart: both
	 * nullable, defaulting to null, never required.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-method-test-mark-carries-its-method-and-block
	 */
	public function testAMethodTestMarkCarriesItsMethodAndBlock(): void {
		$schema = self::gradeEntry();

		self::assertContains('method-test', $schema['properties']['sourceKind']['enum']);

		foreach (['methodName', 'methodBlock'] as $field) {
			$property = $schema['properties'][$field];
			self::assertSame('string', $property['type'], $field);
			self::assertTrue($property['nullable'], $field);
			self::assertNull($property['default'], $field);
			self::assertNotContains($field, $schema['required'], $field);
		}
	}//end testAMethodTestMarkCarriesItsMethodAndBlock()
}//end class
