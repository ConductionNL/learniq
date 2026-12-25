<?php

/**
 * Reads and writes the compact detached JWS text and its base64url parts.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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

namespace OCA\Learniq\Service;

/**
 * Reads and writes the compact detached JWS text and its base64url parts.
 *
 * @spec openspec/specs/portable-learning-record/spec.md#scenario-the-signature-verifies-against-the-tenant-s-existing-public-key
 */
final class DetachedJwsCodec {

	/**
	 * Split a compact JWS into its header and signature.
	 *
	 * @param string $jws Compact JWS string.
	 *
	 * @return DetachedJws|null Null when it is not `<header>..<signature>` with both parts present.
	 *
	 * @spec openspec/specs/portable-learning-record/spec.md#scenario-the-signature-verifies-against-the-tenant-s-existing-public-key
	 */
	public function parse(string $jws): ?DetachedJws {
		$parts = explode('..', $jws, 2);
		if (count($parts) !== 2) {
			return null;
		}

		[$headerB64, $sigB64] = $parts;
		if ($headerB64 === '' || $sigB64 === '') {
			return null;
		}

		return new DetachedJws(header: $headerB64, signature: $sigB64);
	}//end parse()

	/**
	 * Base64url-encode bytes without padding (RFC 7515).
	 *
	 * @param string $bytes Raw bytes.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portable-learning-record/spec.md#scenario-the-signature-verifies-against-the-tenant-s-existing-public-key
	 */
	public function base64UrlEncode(string $bytes): string {
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}//end base64UrlEncode()

	/**
	 * Strictly decode an unpadded base64url string.
	 *
	 * @param string $encoded Base64url text.
	 *
	 * @return string|null Raw bytes, or null when it is not valid base64url.
	 *
	 * @spec openspec/specs/portable-learning-record/spec.md#scenario-the-signature-verifies-against-the-tenant-s-existing-public-key
	 */
	public function base64UrlDecode(string $encoded): ?string {
		$padded = str_pad($encoded, (int)ceil(strlen($encoded) / 4) * 4, '=');
		$decoded = base64_decode(strtr($padded, '-_', '+/'), strict: true);
		if ($decoded === false) {
			return null;
		}

		return $decoded;
	}//end base64UrlDecode()
}//end class
