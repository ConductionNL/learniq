<?php

/**
 * A certificate carries its wallet-offer state.
 *
 * Reads the shipped Credential schema and checks the scenario "A Credential
 * without a wallet offer has null wallet-offer fields": the five wallet fields
 * are nullable with a null default, none is required, and the lifecycle enum
 * stays the certificate's own validity. It also checks the offerToWallet
 * transition is a self-loop on issued that requires the delegation service.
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
 * @spec openspec/specs/certification/spec.md#requirement-credential-schema-carries-wallet-offer-state
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * The Credential wallet-offer fields as the register declares them.
 *
 * @spec openspec/specs/certification/spec.md#requirement-credential-schema-carries-wallet-offer-state
 */
class CredentialWalletOfferFieldsTest extends TestCase {
	private const WALLET_FIELDS = [
		'walletOfferStatus',
		'walletOfferedAt',
		'walletClaimedAt',
		'walletAttestationRef',
		'walletOfferError',
	];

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
	 * Scenario "A Credential without a wallet offer has null wallet-offer fields".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-a-credential-without-a-wallet-offer-has-null-wallet-offer-fields
	 */
	public function testAWalletFieldIsNullableWithANullDefaultAndNeverRequired(): void {
		$schema = self::credential();

		foreach (self::WALLET_FIELDS as $field) {
			$this->assertArrayHasKey(key: $field, array: $schema['properties'], message: $field.' is declared');
			$this->assertTrue(condition: $schema['properties'][$field]['nullable'], message: $field.' is nullable');
			$this->assertNotContains(needle: $field, haystack: $schema['required'], message: $field.' is not required');
		}

		$this->assertNull(actual: $schema['properties']['walletOfferStatus']['default']);
	}//end testAWalletFieldIsNullableWithANullDefaultAndNeverRequired()

	/**
	 * The wallet status and timestamps have the declared types.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-credential-schema-carries-wallet-offer-state
	 */
	public function testTheWalletStatusIsAnEnumAndTheTimestampsAreDateTimes(): void {
		$properties = self::credential()['properties'];

		$this->assertSame(expected: ['offered', 'claimed', 'revoked'], actual: $properties['walletOfferStatus']['enum']);
		$this->assertSame(expected: 'date-time', actual: $properties['walletOfferedAt']['format']);
		$this->assertSame(expected: 'date-time', actual: $properties['walletClaimedAt']['format']);
		$this->assertSame(expected: 'string', actual: $properties['walletAttestationRef']['type']);
		$this->assertSame(expected: 'string', actual: $properties['walletOfferError']['type']);
	}//end testTheWalletStatusIsAnEnumAndTheTimestampsAreDateTimes()

	/**
	 * The lifecycle keeps describing the certificate's own validity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-a-credential-without-a-wallet-offer-has-null-wallet-offer-fields
	 */
	public function testTheLifecycleIsNotAWalletState(): void {
		$lifecycle = self::credential()['properties']['lifecycle'];

		$this->assertSame(expected: ['issued', 'revoked', 'expired'], actual: $lifecycle['enum']);
		$this->assertSame(expected: 'issued', actual: $lifecycle['default']);
	}//end testTheLifecycleIsNotAWalletState()

	/**
	 * Offering to the wallet leaves a certificate issued.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
	 */
	public function testOfferToWalletIsASelfLoopOnIssuedThatRequiresTheDelegationService(): void {
		$transition = self::credential()['x-openregister-lifecycle']['transitions']['offerToWallet'];

		$this->assertSame(expected: ['issued'], actual: $transition['from']);
		$this->assertSame(expected: 'issued', actual: $transition['to']);
		$this->assertSame(expected: 'OCA\Learniq\Service\WalletOfferDelegationService', actual: $transition['requires']);
	}//end testOfferToWalletIsASelfLoopOnIssuedThatRequiresTheDelegationService()
}//end class
