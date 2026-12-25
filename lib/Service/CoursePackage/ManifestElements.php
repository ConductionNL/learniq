<?php

/**
 * Learniq SCORM Manifest Parser
 *
 * Reads a SCORM package's `imsmanifest.xml`: which SCORM version it is (1.2 or
 * 2004), the SCOs of its default organization in the order a learner meets
 * them, each with its title and launch href, and every file the package's
 * resources name. Pure: it reads the manifest text and touches no storage, so
 * the import can decide what to create before anything is unpacked.
 *
 * @category Service
 * @package  OCA\Learniq\Service\CoursePackage
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CoursePackage;

use DOMElement;
use DOMNode;

/**
 * Namespace-blind child-element lookups over a DOM tree.
 *
 * @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md
 */
class ManifestElements {

	/**
	 * The child elements of a parent with this local name, namespace-blind.
	 *
	 * @param DOMNode|null $parent The parent.
	 * @param string       $name   The local name.
	 * @param bool         $deep   Whether to search all descendants.
	 *
	 * @return list<DOMElement>
	 *
	 * @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md
	 */
	public function elements(?DOMNode $parent, string $name, bool $deep): array {
		if ($parent === null) {
			return [];
		}

		$found = [];
		foreach ($this->candidates(parent: $parent, descendantsNamed: $this->descendantName(name: $name, deep: $deep)) as $node) {
			if ($node instanceof DOMElement && $node->localName === $name) {
				$found[] = $node;
			}
		}

		return $found;
	}//end elements()

	/**
	 * The name to look for among every descendant, or null when only the direct children count.
	 *
	 * @param string $name The local name.
	 * @param bool   $deep Whether to search all descendants.
	 *
	 * @return string|null
	 */
	private function descendantName(string $name, bool $deep): ?string {
		if ($deep === true) {
			return $name;
		}

		return null;
	}//end descendantName()

	/**
	 * The nodes to inspect: the direct children, or every descendant with the name when deep.
	 *
	 * @param DOMNode     $parent           The parent.
	 * @param string|null $descendantsNamed The local name to look for among every descendant, or null for the direct children.
	 *
	 * @return iterable<DOMNode> The nodes.
	 */
	private function candidates(DOMNode $parent, ?string $descendantsNamed): iterable {
		if ($descendantsNamed !== null && $parent instanceof DOMElement) {
			return $parent->getElementsByTagNameNS('*', $descendantsNamed);
		}

		return $parent->childNodes;
	}//end candidates()

	/**
	 * The first child element with this local name.
	 *
	 * @param DOMNode|null $parent The parent.
	 * @param string       $name   The local name.
	 *
	 * @return DOMElement|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md
	 */
	public function firstChild(?DOMNode $parent, string $name): ?DOMElement {
		return ($this->elements(parent: $parent, name: $name, deep: false)[0] ?? null);
	}//end firstChild()

	/**
	 * The trimmed text of the first child element with this name, or empty.
	 *
	 * @param DOMNode|null $parent The parent.
	 * @param string       $name   The local name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md
	 */
	public function childText(?DOMNode $parent, string $name): string {
		return trim((string)$this->firstChild(parent: $parent, name: $name)?->textContent);
	}//end childText()
}//end class
