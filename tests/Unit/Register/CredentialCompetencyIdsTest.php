<?php

/**
 * A certificate declares which competencies it attests.
 *
 * Reads the shipped Credential schema and checks the scenarios of the
 * requirement "Credential declares which competencies it attests": the field
 * holds uuid references to Competency, defaults to an empty array and is not
 * required, so existing rows and issuance are unaffected.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-credential-declares-which-competencies-it-attests
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * The Credential competencyIds field as the register declares it.
 *
 * @spec openspec/specs/certification/spec.md#requirement-credential-declares-which-competencies-it-attests
 */
class CredentialCompetencyIdsTest extends TestCase {
	/**
	 * The shipped Credential schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function credential(): array {
		$file    = dirname(__DIR__, 3).'/lib/Settings/learniq_register.json';
		$decoded = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

		return $decoded['components']['schemas']['Credential'];
	}//end credential()

	/**
	 * Scenario "A microcredential attests one leaf competency".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-a-microcredential-attests-one-leaf-competency
	 */
	public function testAMicrocredentialAttestsOneLeafCompetency(): void {
		$field = self::credential()['properties']['competencyIds'];

		$this->assertSame(expected: 'array', actual: $field['type']);
		$this->assertSame(expected: 'uuid', actual: $field['items']['format']);
		$this->assertSame(expected: 'Competency', actual: $field['items']['$ref']);
	}//end testAMicrocredentialAttestsOneLeafCompetency()

	/**
	 * Scenario "An existing credential without declared competencies is unaffected".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-an-existing-credential-without-declared-competencies-is-unaffected
	 */
	public function testAnExistingCredentialWithoutDeclaredCompetenciesIsUnaffected(): void {
		$schema = self::credential();

		$this->assertSame(expected: [], actual: $schema['properties']['competencyIds']['default']);
		$this->assertNotContains(needle: 'competencyIds', haystack: $schema['required']);
	}//end testAnExistingCredentialWithoutDeclaredCompetenciesIsUnaffected()
}//end class
