<?php

/**
 * Learniq Group Day Register Line
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The line a mentor reads under a lesson whose register is filled: how many
 * pupils were present and who was ill, late or absent. Split from
 * GroupDayToday so the row builder and the register wording stay small units.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCP\IL10N;

/**
 * Words a filled register as one line.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */
final class GroupDayRegisterLine {

	/**
	 * At most this many pupils are named on a filled register's line; with more, the line counts them.
	 *
	 * @var int
	 */
	public const MAX_NAMED = 3;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * A filled register's line: the pupils present, then who was ill, late or
	 * absent by given name ("25 present, Daan ill, Yusuf 12 minutes late").
	 * With more than MAX_NAMED such pupils the line counts them instead. ''
	 * when the register has no marks.
	 *
	 * @param array<string, array<string, mixed>> $marks    The lesson's saved marks by pupil.
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function line(array $marks, array $profiles): string {
		$tally = (new LessonFacts())->tally(marks: $marks);
		if ($tally['marks'] === 0) {
			return '';
		}

		$parts = [$this->l10n->t('%1$s present', [$tally['present']])];
		$named = $this->namedMarks(marks: $marks, profiles: $profiles);
		if (count($named) <= self::MAX_NAMED) {
			sort($named);
			return implode(', ', array_merge($parts, $named));
		}

		return implode(', ', array_merge($parts, $this->countedParts(tally: $tally)));
	}//end line()

	/**
	 * Each pupil that was not present, by given name and mark ("Daan ill").
	 *
	 * @param array<string, array<string, mixed>> $marks    The lesson's saved marks by pupil.
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles.
	 *
	 * @return list<string>
	 */
	private function namedMarks(array $marks, array $profiles): array {
		$named = [];
		foreach ($marks as $learnerId => $mark) {
			$mark   = (array)$mark;
			$status = (string)($mark['status'] ?? '');
			if ($status === '' || $status === 'present' || $status === 'left-early') {
				continue;
			}

			$named[] = $this->markText(mark: $mark, name: self::givenName(learnerId: (string)$learnerId, mark: $mark, profiles: $profiles));
		}

		return $named;
	}//end namedMarks()

	/**
	 * The ill, late and absent counts as text, the kinds that have any.
	 *
	 * @param array<string, mixed> $tally The register's tally.
	 *
	 * @return list<string>
	 */
	private function countedParts(array $tally): array {
		$counted = [
			'ill'    => $this->l10n->t('%1$s ill', [$tally['ill']]),
			'late'   => $this->l10n->t('%1$s late', [$tally['late']]),
			'absent' => $this->l10n->t('%1$s absent', [$tally['absent']]),
		];
		$parts   = [];
		foreach ($counted as $kind => $text) {
			if ($tally[$kind] > 0) {
				$parts[] = $text;
			}
		}

		return $parts;
	}//end countedParts()

	/**
	 * One pupil's mark in words: "Daan ill", "Yusuf 12 minutes late", "Lucas absent".
	 *
	 * @param array<string, mixed> $mark The mark.
	 * @param string               $name The pupil's given name.
	 *
	 * @return string
	 */
	private function markText(array $mark, string $name): string {
		if (($mark['status'] ?? null) === 'late') {
			$minutes = (int)($mark['lateMinutes'] ?? 0);
			if ($minutes > 0) {
				return $this->l10n->n('%1$s %n minute late', '%1$s %n minutes late', $minutes, [$name]);
			}

			return $this->l10n->t('%1$s late', [$name]);
		}

		if (($mark['absenceReasonKind'] ?? null) === 'illness') {
			return $this->l10n->t('%1$s ill', [$name]);
		}

		return $this->l10n->t('%1$s absent', [$name]);
	}//end markText()

	/**
	 * A pupil's given name from her profile, else her user id.
	 *
	 * @param string                              $learnerId The pupil's user id (the marks' key).
	 * @param array<string, mixed>                $mark      Her mark, whose learnerId wins over the key.
	 * @param array<string, array<string, mixed>> $profiles  The pupils' profiles.
	 *
	 * @return string
	 */
	private static function givenName(string $learnerId, array $mark, array $profiles): string {
		$uid     = (string)($mark['learnerId'] ?? $learnerId);
		$profile = (array)($profiles[$uid] ?? []);
		$given   = trim((string)($profile['givenName'] ?? ''));

		if ($given !== '') {
			return $given;
		}

		return $uid;
	}//end givenName()
}//end class
