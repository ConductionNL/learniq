<?php

/**
 * Judges whether a SCORM zip entry name stays inside the package root.
 *
 * @category Service
 * @package  OCA\Learniq\Service\CoursePackage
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
 * @spec openspec/specs/course-management/spec.md#requirement-the-import-report-is-honest-about-what-does-not-play
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CoursePackage;

/**
 * Judges whether a SCORM zip entry name stays inside the package root.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-the-import-report-is-honest-about-what-does-not-play
 */
final class ScormEntryName {

	/**
	 * Whether a zip entry name stays inside the package root.
	 *
	 * @param string $name The entry name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-the-import-report-is-honest-about-what-does-not-play
	 */
	public function staysInside(string $name): bool {
		$normalised = str_replace('\\', '/', $name);
		if ($normalised === '' || $normalised[0] === '/' || preg_match('#^[A-Za-z]:#', $normalised) === 1) {
			return false;
		}

		return str_contains($normalised, "\0") === false && in_array('..', explode('/', $normalised), true) === false;
	}//end staysInside()
}//end class
