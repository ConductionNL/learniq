<?php

/**
 * Unit tests for EmployerActionForms: each employer form is internally consistent.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Declarative form configuration for the portal, no functional requirement of its own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\EmployerActionForms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The three employer forms (enrol, add a participant, supply a birth date).
 */
class EmployerActionFormsTest extends TestCase {

	/**
	 * The form methods.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function forms(): array {
		return [
			'enrol' => ['enrol'],
			'addParticipant' => ['addParticipant'],
			'birthDate' => ['birthDate'],
		];
	}

	/**
	 * A required field is configured, marked required, and every options provider has a field.
	 *
	 * @param string $method The form method.
	 *
	 * @return void
	 */
	#[DataProvider('forms')]
	public function testFormIsConsistent(string $method): void {
		$form = (new EmployerActionForms())->$method();

		$this->assertNotEmpty($form['requiredFields']);
		foreach ($form['requiredFields'] as $field) {
			$this->assertArrayHasKey($field, $form['fieldConfigs'], "$field has no field config");
			$this->assertTrue($form['fieldConfigs'][$field]['required'], "$field is not marked required");
		}

		foreach (array_keys($form['optionsProviders']) as $field) {
			$this->assertArrayHasKey($field, $form['fieldConfigs'], "$field has an options provider but no field");
		}

		$this->assertNotSame('', $form['submitLabel']);
		$this->assertNotSame('', $form['successMessage']);
	}

	/**
	 * The enrol form limits the participant count to 1..12 and reads its options from cohorts.
	 *
	 * @return void
	 */
	public function testEnrolLimitsTheParticipantCount(): void {
		$form = (new EmployerActionForms())->enrol();

		$this->assertSame(1, $form['fieldConfigs']['participantCount']['min']);
		$this->assertSame(12, $form['fieldConfigs']['participantCount']['max']);
		$this->assertSame('cohort', $form['optionsProviders']['cohortId']['schema']);
	}

	/**
	 * Options name the learniq register and the schema, and keep the label and value fields.
	 *
	 * @return void
	 */
	public function testOptionsNameRegisterSchemaAndFields(): void {
		$options = (new EmployerActionForms())->options('booking', ['labelField' => 'l', 'valueField' => 'v']);

		$this->assertSame(
			['type' => 'collection', 'register' => 'learniq', 'schema' => 'booking', 'labelField' => 'l', 'valueField' => 'v'],
			$options
		);
	}
}//end class
