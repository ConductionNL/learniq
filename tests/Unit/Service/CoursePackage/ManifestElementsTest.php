<?php

/**
 * Unit tests for ManifestElements.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\CoursePackage
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use DOMDocument;
use OCA\Learniq\Service\CoursePackage\ManifestElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Namespace-blind child lookups, shallow and deep, over a small manifest.
 */
#[CoversClass(ManifestElements::class)]
class ManifestElementsTest extends TestCase {

	/**
	 * A manifest whose elements sit in two XML namespaces.
	 *
	 * @return DOMDocument
	 */
	private function manifest(): DOMDocument {
		$document = new DOMDocument();
		$document->loadXML(
			'<manifest xmlns="urn:a" xmlns:b="urn:b">'
			. '<title> Course </title>'
			. '<b:item id="one"><title>Nested</title></b:item>'
			. '<item id="two"/>'
			. '</manifest>'
		);

		return $document;
	}//end manifest()

	/**
	 * Without a parent there is nothing to find.
	 *
	 * @return void
	 */
	public function testNoParentFindsNothing(): void {
		$lookup = new ManifestElements();

		$this->assertSame(expected: [], actual: $lookup->elements(parent: null, name: 'item', deep: true));
		$this->assertNull(actual: $lookup->firstChild(parent: null, name: 'item'));
		$this->assertSame(expected: '', actual: $lookup->childText(parent: null, name: 'title'));
	}//end testNoParentFindsNothing()

	/**
	 * A shallow lookup returns the direct children of that local name in either namespace.
	 *
	 * @return void
	 */
	public function testShallowLookupIgnoresNamespacesAndNesting(): void {
		$root = $this->manifest()->documentElement;

		$items = (new ManifestElements())->elements(parent: $root, name: 'item', deep: false);

		$this->assertSame(expected: ['one', 'two'], actual: array_map(static fn ($node) => $node->getAttribute('id'), $items));
		$this->assertCount(expectedCount: 1, haystack: (new ManifestElements())->elements(parent: $root, name: 'title', deep: false));
	}//end testShallowLookupIgnoresNamespacesAndNesting()

	/**
	 * A deep lookup also returns the elements below the children.
	 *
	 * @return void
	 */
	public function testDeepLookupFindsDescendants(): void {
		$root = $this->manifest()->documentElement;

		$this->assertCount(expectedCount: 2, haystack: (new ManifestElements())->elements(parent: $root, name: 'title', deep: true));
	}//end testDeepLookupFindsDescendants()

	/**
	 * The first child is the first in document order, and a missing name gives null.
	 *
	 * @return void
	 */
	public function testFirstChildIsTheFirstInDocumentOrder(): void {
		$root = $this->manifest()->documentElement;
		$lookup = new ManifestElements();

		$this->assertSame(expected: 'one', actual: $lookup->firstChild(parent: $root, name: 'item')?->getAttribute('id'));
		$this->assertNull(actual: $lookup->firstChild(parent: $root, name: 'organizations'));
	}//end testFirstChildIsTheFirstInDocumentOrder()

	/**
	 * The child text is trimmed, and empty when the child is missing.
	 *
	 * @return void
	 */
	public function testChildTextIsTrimmedOrEmpty(): void {
		$root = $this->manifest()->documentElement;
		$lookup = new ManifestElements();

		$this->assertSame(expected: 'Course', actual: $lookup->childText(parent: $root, name: 'title'));
		$this->assertSame(expected: '', actual: $lookup->childText(parent: $root, name: 'description'));
	}//end testChildTextIsTrimmedOrEmpty()
}//end class
