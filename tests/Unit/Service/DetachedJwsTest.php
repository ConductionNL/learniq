<?php

/**
 * Learniq DetachedJws unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portable-learning-record/spec.md#scenario-the-signature-verifies-against-the-tenant-s-existing-public-key
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\DetachedJws;
use OCA\Learniq\Service\DetachedJwsCodec;
use OCA\Learniq\Service\JcsCanonicaliser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a detached JWS verifies a payload only against the key that signed
 * its canonical form, and refuses everything it cannot read.
 */
#[CoversClass(DetachedJws::class)]
#[UsesClass(DetachedJwsCodec::class)]
#[UsesClass(JcsCanonicaliser::class)]
class DetachedJwsTest extends TestCase {

	/**
	 * The protected header every signature in these tests carries.
	 */
	private const HEADER = 'eyJhbGciOiJSUzI1NiIsImI2NCI6ZmFsc2UsImNyaXQiOlsiYjY0Il19';

	/**
	 * The private key that signs.
	 *
	 * @var \OpenSSLAsymmetricKey
	 */
	private \OpenSSLAsymmetricKey $privateKey;

	/**
	 * The public key of $privateKey, as PEM.
	 *
	 * @var string
	 */
	private string $publicPem;

	/**
	 * Generate a key pair for the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		$this->assertNotFalse(condition: $key);
		$this->privateKey = $key;
		$this->publicPem = openssl_pkey_get_details($key)['key'];
	}//end setUp()

	/**
	 * Sign a payload the way the issuer does: header, a dot, the canonical JSON without `proof`.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return DetachedJws The detached JWS over it.
	 */
	private function sign(array $payload): DetachedJws {
		unset($payload['proof']);
		$canonical = (new JcsCanonicaliser())->encode(payload: $payload);
		openssl_sign(self::HEADER . '.' . $canonical, $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

		return new DetachedJws(header: self::HEADER, signature: (new DetachedJwsCodec())->base64UrlEncode(bytes: $signature));
	}//end sign()

	/**
	 * The constructor keeps the header and the signature as given.
	 *
	 * @return void
	 */
	public function testKeepsHeaderAndSignature(): void {
		$jws = new DetachedJws(header: 'h', signature: 's');

		$this->assertSame(expected: 'h', actual: $jws->header);
		$this->assertSame(expected: 's', actual: $jws->signature);
	}//end testKeepsHeaderAndSignature()

	/**
	 * The signed payload verifies against the signer's public key.
	 *
	 * @return void
	 */
	public function testVerifiesTheSignedPayload(): void {
		$payload = ['learner' => 'a-1', 'credits' => 5, 'courses' => ['math', 'art']];

		$this->assertTrue(condition: $this->sign(payload: $payload)->verifies(payload: $payload, publicKeyPem: $this->publicPem));
	}//end testVerifiesTheSignedPayload()

	/**
	 * Key order does not matter: the payload is canonicalised before verifying.
	 *
	 * @return void
	 */
	public function testVerifiesThePayloadInAnotherKeyOrder(): void {
		$jws = $this->sign(payload: ['b' => 2, 'a' => 1]);

		$this->assertTrue(condition: $jws->verifies(payload: ['a' => 1, 'b' => 2], publicKeyPem: $this->publicPem));
	}//end testVerifiesThePayloadInAnotherKeyOrder()

	/**
	 * The `proof` member was never signed, so carrying it does not break verification.
	 *
	 * @return void
	 */
	public function testIgnoresTheProofMember(): void {
		$payload = ['learner' => 'a-1'];
		$jws = $this->sign(payload: $payload);

		$this->assertTrue(condition: $jws->verifies(payload: $payload + ['proof' => ['jws' => 'anything']], publicKeyPem: $this->publicPem));
	}//end testIgnoresTheProofMember()

	/**
	 * A changed payload does not verify.
	 *
	 * @return void
	 */
	public function testRefusesAChangedPayload(): void {
		$jws = $this->sign(payload: ['credits' => 5]);

		$this->assertFalse(condition: $jws->verifies(payload: ['credits' => 6], publicKeyPem: $this->publicPem));
	}//end testRefusesAChangedPayload()

	/**
	 * A changed header does not verify: it is part of the signing input.
	 *
	 * @return void
	 */
	public function testRefusesAChangedHeader(): void {
		$payload = ['credits' => 5];
		$signed = $this->sign(payload: $payload);
		$jws = new DetachedJws(header: 'eyJhbGciOiJub25lIn0', signature: $signed->signature);

		$this->assertFalse(condition: $jws->verifies(payload: $payload, publicKeyPem: $this->publicPem));
	}//end testRefusesAChangedHeader()

	/**
	 * Another key pair's public key does not verify the signature.
	 *
	 * @return void
	 */
	public function testRefusesAnotherKey(): void {
		$other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		$payload = ['credits' => 5];

		$this->assertFalse(condition: $this->sign(payload: $payload)->verifies(payload: $payload, publicKeyPem: openssl_pkey_get_details($other)['key']));
	}//end testRefusesAnotherKey()

	/**
	 * A key that is not a PEM public key is refused, not an error.
	 *
	 * @return void
	 */
	public function testRefusesAnUnreadableKey(): void {
		$payload = ['credits' => 5];

		$this->assertFalse(condition: $this->sign(payload: $payload)->verifies(payload: $payload, publicKeyPem: 'not a key'));
	}//end testRefusesAnUnreadableKey()

	/**
	 * A signature that is not base64url is refused.
	 *
	 * @return void
	 */
	public function testRefusesASignatureThatIsNotBase64Url(): void {
		$jws = new DetachedJws(header: self::HEADER, signature: 'not base64url!');

		$this->assertFalse(condition: $jws->verifies(payload: ['credits' => 5], publicKeyPem: $this->publicPem));
	}//end testRefusesASignatureThatIsNotBase64Url()

	/**
	 * A payload that cannot be encoded as JSON is refused.
	 *
	 * @return void
	 */
	public function testRefusesAPayloadThatCannotBeEncoded(): void {
		$payload = ['name' => "\xB1\x31"];
		$jws = new DetachedJws(header: self::HEADER, signature: 'c2ln');

		$this->assertFalse(condition: $jws->verifies(payload: $payload, publicKeyPem: $this->publicPem));
	}//end testRefusesAPayloadThatCannotBeEncoded()
}//end class
