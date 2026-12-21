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
		$nodes = $parent->childNodes;
		if ($deep === true && $parent instanceof DOMElement) {
			$nodes = $parent->getElementsByTagNameNS('*', $name);
		}

		foreach ($nodes as $node) {
			if ($node instanceof DOMElement && $node->localName === $name) {
				$found[] = $node;
			}
		}

		return $found;
	}//end elements()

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
