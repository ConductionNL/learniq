<?php

/**
 * Unit tests for where an exam-board case keeps its evidence.
 *
 * Asserts that `lib/Settings/learniq_register.json` declares no property on
 * ExemptionCase or FraudCase that stores files itself, so evidence lives in
 * the object's OpenRegister attachment list (`@self.files`).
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
 *
 * @spec openspec/specs/exam-board/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies that exam-board cases keep evidence as attachments, not properties.
 */
class ExamCaseEvidenceRegisterTest extends TestCase {

	/**
	 * The two case schemas.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function caseSchemas(): array {
		return [
			'exemption case' => ['ExemptionCase'],
			'fraud case'     => ['FraudCase'],
		];

	}//end caseSchemas()

	/**
	 * No property of the case is a file, a file list or an evidence store.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return void
	 * @spec   openspec/specs/exam-board/spec.md#scenario-evidence-attachments-are-read-via-the-or-attachment-list
	 */
	#[DataProvider('caseSchemas')]
	public function testEvidenceIsNotAPropertyOfTheCase(string $schema): void {
		$raw = file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse(condition: $raw, message: 'learniq_register.json must be readable');
		$decoded = json_decode(json: $raw, associative: true);
		$this->assertIsArray(actual: $decoded, message: 'learniq_register.json must be valid JSON');

		$properties = $decoded['components']['schemas'][$schema]['properties'];
		$this->assertNotEmpty(actual: $properties);

		foreach ($properties as $name => $property) {
			$this->assertDoesNotMatchRegularExpression(pattern: '/evidence|attachment|^files?$|document(s)?$/i', string: (string) $name, message: $schema . '.' . $name);
			$this->assertNotSame(expected: 'file', actual: $property['format'] ?? null, message: $schema . '.' . $name);
			$this->assertNotSame(expected: 'file', actual: $property['items']['format'] ?? null, message: $schema . '.' . $name);
		}

	}//end testEvidenceIsNotAPropertyOfTheCase()
}//end class
