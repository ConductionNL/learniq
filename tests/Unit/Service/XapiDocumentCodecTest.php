<?php

/**
 * Learniq XapiDocumentCodec tests.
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
 * @spec openspec/specs/course-management/spec.md#requirement-run-cmi5--xapi-natively-with-scorm-shim
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\XapiDocumentCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * How a stored xAPI document row reads back, whatever shape it was stored in.
 */
#[CoversClass(\OCA\Learniq\Service\XapiDocumentCodec::class)]
class XapiDocumentCodecTest extends TestCase {

	/**
	 * A base64 row round-trips; a row stored before base64, as text or decoded into an object, reads as its text.
	 *
	 * @return void
	 */
	public function testEveryStoredShapeDecodesToItsBody(): void {
		$codec = new XapiDocumentCodec();

		self::assertSame('{"a":1}', $codec->decode(row: $codec->encode(contents: '{"a":1}')));
		self::assertSame('plain text', $codec->decode(row: ['contents' => 'plain text']));
		self::assertSame('plain text', $codec->decode(row: ['contents' => 'plain text', 'contentEncoding' => 'utf-8']));
		self::assertSame('{"url":"https://x.test/a","naam":"Zoë"}', $codec->decode(row: ['contents' => ['url' => 'https://x.test/a', 'naam' => 'Zoë']]));
	}//end testEveryStoredShapeDecodesToItsBody()

	/**
	 * Only a body that decodes to a JSON object is one.
	 *
	 * @return void
	 */
	public function testOnlyAJsonObjectIsAnObject(): void {
		$codec = new XapiDocumentCodec();

		self::assertSame(['a' => 1], $codec->jsonObject(contents: '  {"a":1}'));
		self::assertNull($codec->jsonObject(contents: '[1,2]'));
		self::assertNull($codec->jsonObject(contents: '{not json'));
		self::assertSame('"' . sha1('x') . '"', $codec->etag(contents: 'x'));
	}//end testOnlyAJsonObjectIsAnObject()
}//end class
