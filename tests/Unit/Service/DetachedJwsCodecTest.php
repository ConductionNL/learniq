<?php

/**
 * Learniq DetachedJwsCodec unit tests.
 *
 * The codec splits a detached JWS (`header..signature`) and converts bytes to and
 * from unpadded base64url. These tests pin what a malformed value and a round trip do.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\DetachedJwsCodec;
use PHPUnit\Framework\TestCase;

/**
 * A detached JWS has an empty payload part: `header..signature`.
 *
 * @covers \OCA\Learniq\Service\DetachedJwsCodec
 */
final class DetachedJwsCodecTest extends TestCase {

	/**
	 * A well-formed value gives the header and the signature as sent.
	 *
	 * @return void
	 */
	public function testParseSplitsHeaderAndSignature(): void {
		$parsed = (new DetachedJwsCodec())->parse(jws: 'aGVhZGVy..c2ln');

		$this->assertNotNull($parsed);
		$this->assertSame('aGVhZGVy', $parsed->header);
		$this->assertSame('c2ln', $parsed->signature);
	}//end testParseSplitsHeaderAndSignature()

	/**
	 * A value without the empty payload part is not a detached JWS.
	 *
	 * @return void
	 */
	public function testParseRefusesAValueWithoutTheDoubleDot(): void {
		$codec = new DetachedJwsCodec();

		$this->assertNull($codec->parse(jws: 'header.payload.signature'));
		$this->assertNull($codec->parse(jws: 'plain'));
		$this->assertNull($codec->parse(jws: ''));
	}//end testParseRefusesAValueWithoutTheDoubleDot()

	/**
	 * An empty header or an empty signature is refused.
	 *
	 * @return void
	 */
	public function testParseRefusesAnEmptyHeaderOrSignature(): void {
		$codec = new DetachedJwsCodec();

		$this->assertNull($codec->parse(jws: '..signature'));
		$this->assertNull($codec->parse(jws: 'header..'));
		$this->assertNull($codec->parse(jws: '..'));
	}//end testParseRefusesAnEmptyHeaderOrSignature()

	/**
	 * Encoding uses the URL alphabet and drops the padding.
	 *
	 * @return void
	 */
	public function testBase64UrlEncodeUsesTheUrlAlphabetWithoutPadding(): void {
		$codec = new DetachedJwsCodec();

		// "\xfb\xff" is "+/8=" in standard base64.
		$this->assertSame('-_8', $codec->base64UrlEncode(bytes: "\xfb\xff"));
		$this->assertSame('YQ', $codec->base64UrlEncode(bytes: 'a'));
		$this->assertSame('', $codec->base64UrlEncode(bytes: ''));
	}//end testBase64UrlEncodeUsesTheUrlAlphabetWithoutPadding()

	/**
	 * Decoding restores the padding and the standard alphabet.
	 *
	 * @return void
	 */
	public function testBase64UrlDecodeRestoresTheBytes(): void {
		$codec = new DetachedJwsCodec();

		$this->assertSame("\xfb\xff", $codec->base64UrlDecode(encoded: '-_8'));
		$this->assertSame('a', $codec->base64UrlDecode(encoded: 'YQ'));
		$this->assertSame('hello', $codec->base64UrlDecode(encoded: 'aGVsbG8'));
	}//end testBase64UrlDecodeRestoresTheBytes()

	/**
	 * Characters outside the alphabet make decoding fail, not guess.
	 *
	 * @return void
	 */
	public function testBase64UrlDecodeRefusesInvalidInput(): void {
		$this->assertNull((new DetachedJwsCodec())->base64UrlDecode(encoded: 'not valid!'));
	}//end testBase64UrlDecodeRefusesInvalidInput()

	/**
	 * Encoding then decoding gives back any bytes.
	 *
	 * @return void
	 */
	public function testEncodeThenDecodeRoundTrips(): void {
		$codec = new DetachedJwsCodec();

		foreach (['', 'a', 'ab', 'abc', "\x00\x01\xfe\xff", random_bytes(33)] as $bytes) {
			$this->assertSame($bytes, $codec->base64UrlDecode(encoded: $codec->base64UrlEncode(bytes: $bytes)));
		}
	}//end testEncodeThenDecodeRoundTrips()
}//end class
