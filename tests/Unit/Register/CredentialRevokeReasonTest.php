<?php

/**
 * Revoking a certificate requires a reason.
 *
 * Reads the shipped Credential lifecycle and checks the two scenarios of the
 * requirement "Revoking a certificate requires a reason": the revoke
 * transition takes an issued certificate to revoked and demands a
 * revocationReason input (so a revoke without one is refused), and the
 * schema has the property that stores it.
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
 * @spec openspec/specs/certification/spec.md#requirement-revoking-a-certificate-requires-a-reason
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * The Credential revoke transition as the register declares it.
 *
 * @spec openspec/specs/certification/spec.md#requirement-revoking-a-certificate-requires-a-reason
 */
class CredentialRevokeReasonTest extends TestCase {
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
	 * Scenario "An HR officer revokes with a reason".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-an-hr-officer-revokes-with-a-reason
	 */
	public function testAnHrOfficerRevokesWithAReason(): void {
		$schema     = self::credential();
		$transition = $schema['x-openregister-lifecycle']['transitions']['revoke'];

		$this->assertSame(expected: 'issued', actual: $transition['from']);
		$this->assertSame(expected: 'revoked', actual: $transition['to']);
		$this->assertSame(expected: 'lifecycle', actual: $schema['x-openregister-lifecycle']['property']);
		// The reason has a field to be stored on.
		$this->assertArrayHasKey(key: 'revocationReason', array: $schema['properties']);
		$this->assertSame(expected: 'string', actual: $schema['properties']['revocationReason']['type']);
	}//end testAnHrOfficerRevokesWithAReason()

	/**
	 * Scenario "A revoke without a reason is refused".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-a-revoke-without-a-reason-is-refused
	 */
	public function testARevokeWithoutAReasonIsRefused(): void {
		$transition = self::credential()['x-openregister-lifecycle']['transitions']['revoke'];

		$required = [];
		foreach ($transition['inputs'] as $input) {
			if (($input['required'] ?? false) === true) {
				$required[] = $input['field'];
			}
		}

		$this->assertContains(needle: 'revocationReason', haystack: $required);
		// Only an issued certificate can be revoked, so a refused revoke leaves it issued.
		$this->assertSame(expected: 'issued', actual: $transition['from']);
	}//end testARevokeWithoutAReasonIsRefused()
}//end class
