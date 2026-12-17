<?php

/**
 * Learniq PupilInitials
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A pupil's initials for the round avatar on her page.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

/**
 * Reads initials from a profile's name parts, or from its full name.
 *
 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
 */
class PupilInitials {

	/**
	 * The initials: the first letters of the given and the last family name part.
	 *
	 * @param array<string, mixed> $profile The profile.
	 * @param string               $name    The name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
	 */
	public function initials(array $profile, string $name): string {
		$given = trim((string)($profile['givenName'] ?? ''));
		$family = preg_split('/\s+/', trim((string)($profile['familyName'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
		if ($given === '' || $family === false || $family === []) {
			$parts = $this->nameParts(name: $name);
			if ($parts === null) {
				return '';
			}

			[$given, $family] = $parts;
		}

		$initials = mb_strtoupper(mb_substr($given, 0, 1));
		if ($family !== []) {
			$initials .= mb_strtoupper(mb_substr($family[count($family) - 1], 0, 1));
		}

		return $initials;
	}//end initials()

	/**
	 * The given name and last family name part read from a full name.
	 *
	 * @param string $name The name.
	 *
	 * @return array{0: string, 1: list<string>}|null The first word and the last one (none for one word); null for no words.
	 */
	private function nameParts(string $name): ?array {
		$parts = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY);
		if ($parts === false || $parts === []) {
			return null;
		}

		$family = [];
		if (count($parts) > 1) {
			$family = [$parts[count($parts) - 1]];
		}

		return [$parts[0], $family];
	}//end nameParts()
}//end class
