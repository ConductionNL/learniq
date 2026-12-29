<?php

/**
 * Learniq Programme required competencies register unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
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
 * @spec openspec/specs/school-structure/spec.md#requirement-programme-declares-its-required-competencies-for-the-skills-gap-view
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * The Programme schema declares requiredCompetencyIds as an optional list of
 * Competency uuids that defaults to empty.
 */
final class ProgrammeRequiredCompetenciesRegisterTest extends TestCase {

	/**
	 * The Programme schema as the register declares it.
	 *
	 * @return array<string, mixed>
	 */
	private static function programme(): array {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas']['Programme'];
	}//end programme()

	/**
	 * A programme declares its required competencies as a list of Competency uuids.
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-programme-declares-its-required-competencies
	 *
	 * @return void
	 */
	public function testAProgrammeDeclaresItsRequiredCompetencies(): void {
		$property = self::programme()['properties']['requiredCompetencyIds'] ?? null;

		self::assertIsArray($property, 'Programme carries requiredCompetencyIds');
		self::assertSame('array', $property['type']);
		self::assertSame('string', $property['items']['type']);
		self::assertSame('uuid', $property['items']['format']);
		self::assertSame('Competency', $property['items']['$ref'], 'every entry points at a Competency node');
	}//end testAProgrammeDeclaresItsRequiredCompetencies()

	/**
	 * An existing programme without declared competencies is unaffected: the field defaults to an
	 * empty list and a programme can be saved without it.
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-an-existing-programme-without-declared-required-competencies-is-unaffected
	 *
	 * @return void
	 */
	public function testAProgrammeWithoutRequiredCompetenciesIsUnaffected(): void {
		$programme = self::programme();

		self::assertSame([], $programme['properties']['requiredCompetencyIds']['default']);
		self::assertNotContains('requiredCompetencyIds', $programme['required'], 'the field is additive, never required');
	}//end testAProgrammeWithoutRequiredCompetenciesIsUnaffected()
}//end class
