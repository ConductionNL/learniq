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
			$this->assertArrayHasKey($field, $schema['properties'], $field.' is declared');
			$this->assertTrue($schema['properties'][$field]['nullable'], $field.' is nullable');
			$this->assertNotContains($field, $schema['required'], $field.' is not required');
		}

		$this->assertNull($schema['properties']['walletOfferStatus']['default']);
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

		$this->assertSame(['offered', 'claimed', 'revoked'], $properties['walletOfferStatus']['enum']);
		$this->assertSame('date-time', $properties['walletOfferedAt']['format']);
		$this->assertSame('date-time', $properties['walletClaimedAt']['format']);
		$this->assertSame('string', $properties['walletAttestationRef']['type']);
		$this->assertSame('string', $properties['walletOfferError']['type']);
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

		$this->assertSame(['issued', 'revoked', 'expired'], $lifecycle['enum']);
		$this->assertSame('issued', $lifecycle['default']);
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

		$this->assertSame(['issued'], $transition['from']);
		$this->assertSame('issued', $transition['to']);
		$this->assertSame('OCA\Learniq\Service\WalletOfferDelegationService', $transition['requires']);
	}//end testOfferToWalletIsASelfLoopOnIssuedThatRequiresTheDelegationService()
}//end class
