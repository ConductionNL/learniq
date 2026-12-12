<?php

/**
 * Learniq Mentor Talk People
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Names who comes to a mentor talk: the pupil, and the parent who booked the
 * time, found through the pupil's own list of guardians.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

/**
 * Names the people of a mentor talk.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */
final class MentorTalkPeople {

	/**
	 * The name of the parent who booked the time, through the pupil's own list of guardians.
	 *
	 * @param array<string, mixed>                $slot     The slot.
	 * @param array<string, mixed>                $pupil    The pupil's profile.
	 * @param array<string, array<string, mixed>> $profiles Profiles by Nextcloud user id.
	 *
	 * @return string '' when the pupil booked it herself or the parent is unknown.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
	 */
	public function parentOf(array $slot, array $pupil, array $profiles): string {
		$guardianRef = (string)($slot['guardianRef'] ?? '');
		if ($guardianRef === '' || ($slot['bookedBy'] ?? '') === 'pupil') {
			return '';
		}

		$index = array_search($guardianRef, array_map('strval', (array)($pupil['guardianRefs'] ?? [])), true);
		if ($index === false) {
			return '';
		}

		$parentId = (string)(((array)($pupil['parentIds'] ?? []))[$index] ?? '');
		return $this->nameOf(profile: (array)($profiles[$parentId] ?? []), fallback: '');
	}//end parentOf()

	/**
	 * The parents of the pupils whose times the card names, to read their profiles with.
	 *
	 * @param list<array<string, mixed>>          $slots    Her talk slots.
	 * @param array<string, array<string, mixed>> $profiles Her pupils' profiles.
	 *
	 * @return list<string> Nextcloud user ids.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
	 */
	public function parentIdsOf(array $slots, array $profiles): array {
		$ids = [];
		foreach ($slots as $slot) {
			$pupil = (array)($profiles[(string)($slot['learnerId'] ?? '')] ?? []);
			$index = array_search((string)($slot['guardianRef'] ?? ''), array_map('strval', (array)($pupil['guardianRefs'] ?? [])), true);
			if ($index === false) {
				continue;
			}

			$id = (string)(((array)($pupil['parentIds'] ?? []))[$index] ?? '');
			if ($id !== '') {
				$ids[$id] = true;
			}
		}

		return array_keys($ids);
	}//end parentIdsOf()

	/**
	 * A profile's full name.
	 *
	 * @param array<string, mixed> $profile  The profile.
	 * @param string               $fallback When it has no name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
	 */
	public function nameOf(array $profile, string $fallback): string {
		$name = trim(trim((string)($profile['givenName'] ?? '')).' '.trim((string)($profile['familyName'] ?? '')));
		if ($name === '') {
			return $fallback;
		}

		return $name;
	}//end nameOf()
}//end class
