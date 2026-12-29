<?php

/**
 * Unit tests for DetachedJws::verifies, the check of a detached RS256 signature over a canonicalised payload.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portable-learning-record/spec.md#scenario-the-signature-verifies-against-the-tenant-s-existing-public-key
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\DetachedJws;
use OCA\Learniq\Service\DetachedJwsCodec;
use OCA\Learniq\Service\JcsCanonicaliser;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DetachedJws.
 */
#[CoversClass(DetachedJws::class)]
class DetachedJwsTest extends TestCase {

	/**
	 * The protected header every signature in these tests uses.
	 */
	private const HEADER = 'eyJhbGciOiJSUzI1NiJ9';

	/**
	 * The signing key.
	 *
	 * @var OpenSSLAsymmetricKey
	 */
	private OpenSSLAsymmetricKey $key;

	/**
	 * A fresh RSA key for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		$this->assertNotFalse(condition: $key);
		$this->key = $key;
	}//end setUp()

	/**
	 * The PEM of a key's public half.
	 *
	 * @param OpenSSLAsymmetricKey $key The key.
	 *
	 * @return string
	 */
	private static function publicPem(OpenSSLAsymmetricKey $key): string {
		return (string)openssl_pkey_get_details($key)['key'];
	}//end publicPem()

	/**
	 * A detached JWS over the payload as the issuer signs it: header, a dot, the canonical payload.
	 *
	 * @param array<string, mixed> $payload The payload, without its proof.
	 *
	 * @return DetachedJws
	 */
	private function signed(array $payload): DetachedJws {
		$input = self::HEADER . '.' . (string)(new JcsCanonicaliser())->encode(payload: $payload);
		openssl_sign($input, $signature, $this->key, OPENSSL_ALGO_SHA256);

		return new DetachedJws(header: self::HEADER, signature: (new DetachedJwsCodec())->base64UrlEncode(bytes: $signature));
	}//end signed()

	/**
	 * A signature over the same payload verifies, whatever order its keys come in.
	 *
	 * @return void
	 */
	public function testASignatureOverTheSamePayloadVerifies(): void {
		$jws = $this->signed(payload: ['name' => 'Anna', 'course' => 'BHV']);

		$this->assertTrue(condition: $jws->verifies(payload: ['course' => 'BHV', 'name' => 'Anna'], publicKeyPem: self::publicPem(key: $this->key)));
	}//end testASignatureOverTheSamePayloadVerifies()

	/**
	 * The proof block is not part of the signed input, so carrying it does not break the check.
	 *
	 * @return void
	 */
	public function testTheProofIsLeftOutOfTheCheck(): void {
		$jws = $this->signed(payload: ['name' => 'Anna']);

		$payload = ['name' => 'Anna', 'proof' => ['jws' => 'whatever']];
		$this->assertTrue(condition: $jws->verifies(payload: $payload, publicKeyPem: self::publicPem(key: $this->key)));
	}//end testTheProofIsLeftOutOfTheCheck()

	/**
	 * A changed payload does not verify.
	 *
	 * @return void
	 */
	public function testAChangedPayloadDoesNotVerify(): void {
		$jws = $this->signed(payload: ['name' => 'Anna']);

		$this->assertFalse(condition: $jws->verifies(payload: ['name' => 'Bert'], publicKeyPem: self::publicPem(key: $this->key)));
	}//end testAChangedPayloadDoesNotVerify()

	/**
	 * Another key's public half does not verify the signature.
	 *
	 * @return void
	 */
	public function testAnotherKeyDoesNotVerify(): void {
		$jws = $this->signed(payload: ['name' => 'Anna']);
		$other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		$this->assertNotFalse(condition: $other);

		$this->assertFalse(condition: $jws->verifies(payload: ['name' => 'Anna'], publicKeyPem: self::publicPem(key: $other)));
	}//end testAnotherKeyDoesNotVerify()

	/**
	 * A signature signed under another header does not verify under this one.
	 *
	 * @return void
	 */
	public function testAnotherHeaderDoesNotVerify(): void {
		$jws = $this->signed(payload: ['name' => 'Anna']);
		$moved = new DetachedJws(header: 'eyJhbGciOiJub25lIn0', signature: $jws->signature);

		$this->assertFalse(condition: $moved->verifies(payload: ['name' => 'Anna'], publicKeyPem: self::publicPem(key: $this->key)));
	}//end testAnotherHeaderDoesNotVerify()

	/**
	 * A signature that is not base64url gives false instead of an error.
	 *
	 * @return void
	 */
	public function testASignatureThatIsNotBase64UrlIsFalse(): void {
		$jws = new DetachedJws(header: self::HEADER, signature: 'not*base64');

		$this->assertFalse(condition: $jws->verifies(payload: ['name' => 'Anna'], publicKeyPem: self::publicPem(key: $this->key)));
	}//end testASignatureThatIsNotBase64UrlIsFalse()

	/**
	 * A key that is not a PEM public key gives false.
	 *
	 * @return void
	 */
	public function testAKeyThatIsNotAPemIsFalse(): void {
		$jws = $this->signed(payload: ['name' => 'Anna']);

		$this->assertFalse(condition: $jws->verifies(payload: ['name' => 'Anna'], publicKeyPem: 'not a key'));
	}//end testAKeyThatIsNotAPemIsFalse()

	/**
	 * A payload that cannot be encoded as JSON gives false.
	 *
	 * @return void
	 */
	public function testAPayloadThatCannotBeEncodedIsFalse(): void {
		$jws = $this->signed(payload: ['name' => 'Anna']);

		$this->assertFalse(condition: $jws->verifies(payload: ['value' => NAN], publicKeyPem: self::publicPem(key: $this->key)));
	}//end testAPayloadThatCannotBeEncodedIsFalse()
}//end class
