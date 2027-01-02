<?php

/**
 * ParsesQtiBodyTest
 *
 * @category Test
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
 * @spec exclude Test of an XML helper, not a behavioural requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DOMDocument;
use OCA\Learniq\Service\ParsesQtiBody;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * A QTI body is parsed into a document, and a body that is not well-formed XML gives null quietly.
 */
#[CoversTrait(ParsesQtiBody::class)]
final class ParsesQtiBodyTest extends TestCase {

	/**
	 * Parses a body through the trait's private helper.
	 *
	 * @param string $body The QTI body.
	 *
	 * @return DOMDocument|null
	 */
	private static function parse(string $body): ?DOMDocument {
		$parser = new class () {
			use ParsesQtiBody;

			/**
			 * Calls the trait's helper.
			 *
			 * @param string $body The QTI body.
			 *
			 * @return DOMDocument|null
			 */
			public function run(string $body): ?DOMDocument {
				return $this->parseQtiBody(qtiBody: $body);
			}//end run()
		};

		return $parser->run(body: $body);
	}//end parse()

	/**
	 * A well-formed body gives a document with its root element.
	 *
	 * @return void
	 */
	public function testAWellFormedBodyGivesADocument(): void {
		$doc = self::parse(body: '<assessmentItem identifier="q1"><itemBody><p>Hi</p></itemBody></assessmentItem>');

		self::assertNotNull(actual: $doc);
		self::assertSame(expected: 'assessmentItem', actual: $doc->documentElement->nodeName);
		self::assertSame(expected: 'q1', actual: $doc->documentElement->getAttribute('identifier'));
	}//end testAWellFormedBodyGivesADocument()

	/**
	 * A body that is not well-formed gives null.
	 *
	 * @return void
	 */
	public function testABodyThatIsNotWellFormedGivesNull(): void {
		self::assertNull(actual: self::parse(body: '<assessmentItem><itemBody></assessmentItem>'));
	}//end testABodyThatIsNotWellFormedGivesNull()

	/**
	 * An empty or blank body is refused quietly with null, and nothing is thrown.
	 *
	 * @return void
	 */
	public function testAnEmptyBodyGivesNullAndThrowsNothing(): void {
		self::assertNull(actual: self::parse(body: ''));
		self::assertNull(actual: self::parse(body: "  \n\t "));
	}//end testAnEmptyBodyGivesNullAndThrowsNothing()

	/**
	 * Parsing a bad body leaves the caller's libxml error setting as it was and collects no errors.
	 *
	 * @return void
	 */
	public function testTheCallersLibxmlSettingIsKept(): void {
		libxml_use_internal_errors(false);
		self::parse(body: '<broken');
		self::assertFalse(condition: libxml_use_internal_errors());
		self::assertSame(expected: [], actual: libxml_get_errors());

		libxml_use_internal_errors(true);
		self::parse(body: '<broken');
		self::assertTrue(condition: libxml_use_internal_errors());
		libxml_use_internal_errors(false);
	}//end testTheCallersLibxmlSettingIsKept()
}//end class
