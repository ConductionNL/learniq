<?php

/**
 * Learniq DetachedJwsCodec unit tests.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests how a compact detached JWS is split and how its base64url parts are
 * encoded and decoded.
 */
#[CoversClass(DetachedJwsCodec::class)]
class DetachedJwsCodecTest extends TestCase {

	/**
	 * The codec under test.
	 *
	 * @var DetachedJwsCodec
	 */
	private DetachedJwsCodec $codec;

	/**
	 * Set up the codec.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->codec = new DetachedJwsCodec();
	}//end setUp()

	/**
	 * A detached JWS splits into its header and its signature.
	 *
	 * @return void
	 */
	public function testParseSplitsHeaderAndSignature(): void {
		$jws = $this->codec->parse('eyJhbGciOiJSUzI1NiJ9..c2lnbmF0dXJl');

		$this->assertInstanceOf(DetachedJws::class, $jws);
		$this->assertSame('eyJhbGciOiJSUzI1NiJ9', $jws->header);
		$this->assertSame('c2lnbmF0dXJl', $jws->signature);
	}//end testParseSplitsHeaderAndSignature()

	/**
	 * Only the first double dot separates: the rest belongs to the signature.
	 *
	 * @return void
	 */
	public function testParseSplitsOnTheFirstDoubleDotOnly(): void {
		$jws = $this->codec->parse('aGVhZA..c2ln..bW9yZQ');

		$this->assertInstanceOf(DetachedJws::class, $jws);
		$this->assertSame('aGVhZA', $jws->header);
		$this->assertSame('c2ln..bW9yZQ', $jws->signature);
	}//end testParseSplitsOnTheFirstDoubleDotOnly()

	/**
	 * Text that is not `<header>..<signature>` with both parts is refused.
	 *
	 * @param string $jws The text to parse.
	 *
	 * @return void
	 */
	#[DataProvider('malformedJwsProvider')]
	public function testParseRefusesMalformedText(string $jws): void {
		$this->assertNull($this->codec->parse($jws));
	}//end testParseRefusesMalformedText()

	/**
	 * Texts that are not a compact detached JWS.
	 *
	 * @return array<string,array{string}>
	 */
	public static function malformedJwsProvider(): array {
		return [
			'empty'                   => [''],
			'no separator'            => ['aGVhZGVyc2lnbmF0dXJl'],
			'attached payload'        => ['aGVhZA.cGF5bG9hZA.c2ln'],
			'header missing'          => ['..c2lnbmF0dXJl'],
			'signature missing'       => ['aGVhZA..'],
			'only the separator'      => ['..'],
		];
	}//end malformedJwsProvider()

	/**
	 * Encoding uses the URL-safe alphabet and drops the padding.
	 *
	 * @return void
	 */
	public function testBase64UrlEncodeIsUrlSafeAndUnpadded(): void {
		// "\xfb\xff" is "+/8=" in standard base64.
		$this->assertSame('-_8', $this->codec->base64UrlEncode("\xfb\xff"));
		$this->assertSame('YQ', $this->codec->base64UrlEncode('a'));
		$this->assertSame('YWJj', $this->codec->base64UrlEncode('abc'));
		$this->assertSame('', $this->codec->base64UrlEncode(''));
	}//end testBase64UrlEncodeIsUrlSafeAndUnpadded()

	/**
	 * Decoding accepts unpadded URL-safe text and gives back the raw bytes.
	 *
	 * @return void
	 */
	public function testBase64UrlDecodeReadsUnpaddedUrlSafeText(): void {
		$this->assertSame("\xfb\xff", $this->codec->base64UrlDecode('-_8'));
		$this->assertSame('a', $this->codec->base64UrlDecode('YQ'));
		$this->assertSame('abc', $this->codec->base64UrlDecode('YWJj'));
	}//end testBase64UrlDecodeReadsUnpaddedUrlSafeText()

	/**
	 * Any byte string survives an encode and decode unchanged.
	 *
	 * @return void
	 */
	public function testEncodeThenDecodeRoundTrips(): void {
		$bytes = '';
		for ($i = 0; $i < 256; $i++) {
			$bytes .= chr($i);
		}

		foreach ([$bytes, substr($bytes, 0, 1), substr($bytes, 0, 2), substr($bytes, 0, 3)] as $raw) {
			$this->assertSame($raw, $this->codec->base64UrlDecode($this->codec->base64UrlEncode($raw)));
		}
	}//end testEncodeThenDecodeRoundTrips()

	/**
	 * Text outside the base64url alphabet is refused, not read loosely.
	 *
	 * @param string $encoded The text to decode.
	 *
	 * @return void
	 */
	#[DataProvider('invalidBase64UrlProvider')]
	public function testBase64UrlDecodeRefusesInvalidText(string $encoded): void {
		$this->assertNull($this->codec->base64UrlDecode($encoded));
	}//end testBase64UrlDecodeRefusesInvalidText()

	/**
	 * Texts that are not valid base64url.
	 *
	 * @return array<string,array{string}>
	 */
	public static function invalidBase64UrlProvider(): array {
		return [
			'space inside'   => ['YW Jj'],
			'not in alphabet' => ['YW*j'],
			'dot inside'     => ['YW.j'],
		];
	}//end invalidBase64UrlProvider()
}//end class
