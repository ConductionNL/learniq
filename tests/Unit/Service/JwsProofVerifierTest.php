<?php

/**
 * Learniq JwsProofVerifier tests.
 *
 * Pins that a proof whose protected header names no readable `kid` is
 * refused before any tenant key is looked up.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-the-europass-form-is-checkable-on-the-verification-route
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\JwsProofVerifier;
use OCA\Learniq\Service\KeyManagementService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The verifier over a key service that must not be asked for an unreadable kid.
 */
#[CoversClass(\OCA\Learniq\Service\JwsProofVerifier::class)]
#[UsesClass(\OCA\Learniq\Service\DetachedJws::class)]
#[UsesClass(\OCA\Learniq\Service\DetachedJwsCodec::class)]
class JwsProofVerifierTest extends TestCase {

	/**
	 * Base64url without padding.
	 *
	 * @param string $raw The bytes.
	 *
	 * @return string
	 */
	private static function b64(string $raw): string {
		return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
	}//end b64()

	/**
	 * Headers that name no kid.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unreadableKids(): array {
		return [
			'empty header'         => ['..c2ln'],
			'header not base64url' => ['!!!..c2ln'],
			'header not json'      => [self::b64('not json').'..c2ln'],
			'header without kid'   => [self::b64('{"alg":"RS256"}').'..c2ln'],
			'header with empty kid' => [self::b64('{"alg":"RS256","kid":""}').'..c2ln'],
		];
	}//end unreadableKids()

	/**
	 * A proof without a readable kid is false, and no key is looked up.
	 *
	 * @param string $jws The compact JWS.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('unreadableKids')]
	public function testAProofWithoutAReadableKidIsRefusedBeforeAnyKeyLookup(string $jws): void {
		$keys = $this->createMock(KeyManagementService::class);
		$keys->expects($this->never())->method('resolvePublicKeyByFingerprint');

		self::assertFalse((new JwsProofVerifier(keys: $keys))->verify(payload: ['proof' => ['jws' => $jws]], tenantId: 't1'));
	}//end testAProofWithoutAReadableKidIsRefusedBeforeAnyKeyLookup()

	/**
	 * A readable kid is looked up for the tenant; an unknown one is false.
	 *
	 * @return void
	 */
	public function testAReadableKidIsLookedUpForTheTenant(): void {
		$keys = $this->createMock(KeyManagementService::class);
		$keys->expects($this->once())
			->method('resolvePublicKeyByFingerprint')
			->with('t1', 'fp-1')
			->willReturn(null);

		$jws = self::b64('{"alg":"RS256","kid":"fp-1"}').'..c2ln';
		self::assertFalse((new JwsProofVerifier(keys: $keys))->verify(payload: ['proof' => ['jws' => $jws]], tenantId: 't1'));
	}//end testAReadableKidIsLookedUpForTheTenant()
}//end class
