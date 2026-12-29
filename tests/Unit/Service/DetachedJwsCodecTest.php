<?php

/**
 * Tests for DetachedJwsCodec: the compact detached JWS text and its base64url parts.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portable-learning-record/spec.md#scenario-the-signature-verifies-against-the-tenant-s-existing-public-key
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\DetachedJwsCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DetachedJwsCodec.
 */
#[CoversClass(\OCA\Learniq\Service\DetachedJwsCodec::class)]
class DetachedJwsCodecTest extends TestCase {

	/**
	 * A compact detached JWS splits into its header and signature.
	 *
	 * @return void
	 */
	public function testParseSplitsHeaderAndSignature(): void {
		$jws = (new DetachedJwsCodec())->parse('aGVhZGVy..c2ln');

		self::assertNotNull($jws);
		self::assertSame('aGVhZGVy', $jws->header);
		self::assertSame('c2ln', $jws->signature);
	}

	/**
	 * Text that is not `<header>..<signature>` with both parts present is refused.
	 *
	 * @return void
	 */
	public function testParseRefusesMalformedText(): void {
		$codec = new DetachedJwsCodec();

		self::assertNull($codec->parse('header.payload.signature'));
		self::assertNull($codec->parse('..sig'));
		self::assertNull($codec->parse('head..'));
		self::assertNull($codec->parse(''));
	}

	/**
	 * Encoding is URL safe and carries no padding.
	 *
	 * @return void
	 */
	public function testEncodeIsUrlSafeWithoutPadding(): void {
		$codec = new DetachedJwsCodec();

		self::assertSame('-_8', $codec->base64UrlEncode("\xfb\xff"));
		self::assertSame('YQ', $codec->base64UrlEncode('a'));
		self::assertSame('', $codec->base64UrlEncode(''));
	}

	/**
	 * Decoding restores the bytes, whatever the padding length, and refuses invalid text.
	 *
	 * @return void
	 */
	public function testDecodeRoundTripsAndRefusesInvalidText(): void {
		$codec = new DetachedJwsCodec();

		foreach (['a', 'ab', 'abc', "\xfb\xff\x00", 'a longer sentence of bytes'] as $bytes) {
			self::assertSame($bytes, $codec->base64UrlDecode($codec->base64UrlEncode($bytes)));
		}

		self::assertNull($codec->base64UrlDecode('not valid!'));
	}
}
