<?php

/**
 * Unit tests for the lifecycle and processing metadata the register declares
 * on the parent-conferences and exam-board schemas.
 *
 * OpenRegister stores each object with the lifecycle state and the GDPR
 * processing record its schema declares in `lib/Settings/learniq_register.json`;
 * these tests assert those declarations.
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
 * @spec openspec/specs/parent-conferences/spec.md
 * @spec openspec/specs/exam-board/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the declared lifecycles and processing records of two domains.
 */
class DomainSchemaPersistenceTest extends TestCase {

	/**
	 * Decoded schemas of the register.
	 *
	 * @var array<string, mixed>
	 */
	private array $schemas;

	/**
	 * Load the register schemas once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$decoded = json_decode($raw, true);
		$this->assertIsArray($decoded, 'learniq_register.json must be valid JSON');
		$this->schemas = $decoded['components']['schemas'];
	}//end setUp()

	/**
	 * The state a new object of a schema is stored in, read from its lifecycle.
	 *
	 * @param string $schema Schema name.
	 *
	 * @return string The initial state, which the lifecycle property defaults to.
	 */
	private function initialState(string $schema): string {
		$lifecycle = $this->schemas[$schema]['x-openregister-lifecycle'] ?? null;
		$this->assertIsArray($lifecycle, "$schema MUST declare x-openregister-lifecycle");
		$property = $lifecycle['property'];
		$this->assertArrayHasKey($property, $this->schemas[$schema]['properties'], "$schema MUST store its lifecycle property");
		$this->assertSame($lifecycle['initial'], $this->schemas[$schema]['properties'][$property]['default'] ?? null, "$schema MUST default its lifecycle property to the initial state");

		return $lifecycle['initial'];
	}//end initialState()

	/**
	 * Each of the five parent-conference schemas is stored with its declared
	 * lifecycle state, and ConferenceReport is not append-only so its
	 * `record` transition runs.
	 *
	 * @return void
	 * @spec   openspec/specs/parent-conferences/spec.md#scenario-all-five-schemas-persist-with-their-declared-lifecycles
	 */
	public function testTheFiveConferenceSchemasCarryTheirLifecycle(): void {
		$expected = [
			'ConferenceRound'     => 'draft',
			'TeacherAvailability' => 'draft',
			'ConferenceSignup'    => 'draft',
			'ConferenceSlot'      => 'proposed',
			'ConferenceReport'    => 'draft',
		];
		foreach ($expected as $schema => $state) {
			self::assertSame($state, $this->initialState(schema: $schema), $schema);
		}

		$report = $this->schemas['ConferenceReport'];
		self::assertNotTrue($report['appendOnly'] ?? false, 'ConferenceReport must not be appendOnly');
		self::assertArrayHasKey('record', $report['x-openregister-lifecycle']['transitions']);
	}//end testTheFiveConferenceSchemasCarryTheirLifecycle()

	/**
	 * ExemptionCase and FraudCase are stored with their declared lifecycle
	 * state and a GDPR processing record.
	 *
	 * @return void
	 * @spec   openspec/specs/exam-board/spec.md#scenario-exam-board-objects-persisted-in-openregister
	 */
	public function testExamBoardCasesCarryLifecycleAndProcessing(): void {
		self::assertSame('submitted', $this->initialState(schema: 'ExemptionCase'));
		self::assertSame('reported', $this->initialState(schema: 'FraudCase'));

		foreach (['ExemptionCase', 'FraudCase'] as $schema) {
			$processing = $this->schemas[$schema]['x-openregister-processing'] ?? null;
			self::assertIsArray($processing, "$schema MUST declare x-openregister-processing");
			self::assertNotEmpty($processing['code'] ?? null, "$schema processing record needs a code");
			self::assertNotEmpty($processing['doelbinding'] ?? null, "$schema processing record needs a purpose");
		}
	}//end testExamBoardCasesCarryLifecycleAndProcessing()
}//end class
