<?php

/**
 * Unit tests for XmlChildText.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-management/spec.md#requirement-the-import-report-is-honest-about-what-does-not-play
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DOMDocument;
use DOMElement;
use OCA\Learniq\Service\XmlChildText;
use PHPUnit\Framework\TestCase;

/**
 * The text of an element's first direct child with a tag.
 */
final class XmlChildTextTest extends TestCase {

	private function root(string $xml): DOMElement {
		$doc = new DOMDocument();
		$doc->loadXML($xml);

		return $doc->documentElement;
	}//end root()

	public function testItReturnsTheTrimmedTextOfTheFirstDirectChild(): void {
		$root = $this->root('<item><title>  Intro  </title><title>Second</title></item>');

		$this->assertSame('Intro', (new XmlChildText())->firstOf(element: $root, tagName: 'title'));
	}//end testItReturnsTheTrimmedTextOfTheFirstDirectChild()

	public function testABlankFirstChildGivesNullEvenWhenALaterOneHasText(): void {
		$root = $this->root('<item><title>   </title><title>Second</title></item>');

		$this->assertNull((new XmlChildText())->firstOf(element: $root, tagName: 'title'));
	}//end testABlankFirstChildGivesNullEvenWhenALaterOneHasText()

	public function testAMissingChildAndANestedChildGiveNull(): void {
		$root = $this->root('<item><wrap><title>Deep</title></wrap></item>');
		$reader = new XmlChildText();

		$this->assertNull($reader->firstOf(element: $root, tagName: 'title'));
		$this->assertNull($reader->firstOf(element: $root, tagName: 'missing'));
	}//end testAMissingChildAndANestedChildGiveNull()
}//end class
