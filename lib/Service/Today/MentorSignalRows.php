<?php

/**
 * Learniq Mentor Signal Rows
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Words the signals of a mentor's pupils (MentorSignals::signals()) as the
 * rows of Signals in my class: the pupil's name and initials, the pill of the
 * kind and a line on what it is, in the reader's language.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCP\IL10N;

/**
 * Words the rows of Signals in my class.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */
final class MentorSignalRows {

	/**
	 * The rows of Signals in my class, worded in the reader's language.
	 *
	 * @param list<array<string, mixed>>          $signals  The signals (signals()).
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles by user id.
	 * @param array<string, array<string, mixed>> $staff    Staff rows by user id, for the author of a note.
	 * @param IL10N                               $l10n     The reader's language.
	 *
	 * @return list<array<string, mixed>> Each `{learnerId, name, initials, kind, kindLabel, what}`.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 */
	public function rows(array $signals, array $profiles, array $staff, IL10N $l10n): array {
		$rows = [];
		foreach ($signals as $signal) {
			$learnerId = (string)$signal['learnerId'];
			$name      = self::nameOf(profile: (array)($profiles[$learnerId] ?? []), fallback: $learnerId);
			$rows[]    = [
				'learnerId' => $learnerId,
				'name' => $name,
				'initials' => self::initialsOf(profile: (array)($profiles[$learnerId] ?? []), name: $name),
				'kind' => $signal['kind'],
				'kindLabel' => $this->kindLabel(kind: (string)$signal['kind'], l10n: $l10n),
				'what' => $this->what(signal: $signal, staff: $staff, l10n: $l10n),
			];
		}

		return $rows;
	}//end rows()

	/**
	 * The line under the pupil's name.
	 *
	 * @param array<string, mixed>                $signal The signal.
	 * @param array<string, array<string, mixed>> $staff  Staff rows by user id.
	 * @param IL10N                               $l10n   The reader's language.
	 *
	 * @return string
	 */
	private function what(array $signal, array $staff, IL10N $l10n): string {
		return match ($signal['kind']) {
			'attendance' => $this->attendanceText(signal: $signal, l10n: $l10n),
			'grades'     => $this->gradesText(signal: $signal, l10n: $l10n),
			'illness'    => $l10n->n('Ill today. %n day ill since the summer', 'Ill today. %n days ill since the summer', (int)$signal['days']),
			default      => $this->careText(signal: self::withAuthorName(signal: $signal, staff: $staff), l10n: $l10n),
		};
	}//end what()

	/**
	 * The line of an attendance signal: the hours absent without notice, or that a flag is open.
	 *
	 * @param array<string, mixed> $signal The signal.
	 * @param IL10N                $l10n   The reader's language.
	 *
	 * @return string
	 */
	private function attendanceText(array $signal, IL10N $l10n): string {
		$hours = (int)($signal['hours'] ?? 0);
		if ($hours === 0) {
			return $l10n->t('An attendance flag is open');
		}

		return $l10n->n('%n lesson hour absent without notice', '%n lesson hours absent without notice', $hours);
	}//end attendanceText()

	/**
	 * The line of a grades signal: the one failing subject with its mark, or how many are below a pass.
	 *
	 * @param array<string, mixed> $signal The signal.
	 * @param IL10N                $l10n   The reader's language.
	 *
	 * @return string
	 */
	private function gradesText(array $signal, IL10N $l10n): string {
		$failing = (array)$signal['failing'];
		if (count($failing) === 1) {
			return $l10n->t(
				'%1$s stands at %2$s',
				[(string)$failing[0]['course'], self::decimal(value: (float)$failing[0]['value'], l10n: $l10n)]
			);
		}

		return $l10n->n(
			'%n subject below a pass, average %1$s',
			'%n subjects below a pass, average %1$s',
			count($failing),
			[self::decimal(value: (float)$signal['average'], l10n: $l10n)]
		);
	}//end gradesText()

	/**
	 * The line of a care signal: a new note and who wrote it, else the support request's domain.
	 *
	 * @param array<string, mixed> $signal The signal, with `authorName` when a note has an author.
	 * @param IL10N                $l10n   The reader's language.
	 *
	 * @return string
	 */
	private function careText(array $signal, IL10N $l10n): string {
		if (isset($signal['authorName']) === true) {
			return $l10n->t('New note from %1$s', [$signal['authorName']]);
		}

		return $l10n->t('Support request: %1$s', [(string)($signal['domain'] ?? '')]);
	}//end careText()

	/**
	 * The signal with the display name of its note's author, when it has one.
	 *
	 * @param array<string, mixed>                $signal The signal.
	 * @param array<string, array<string, mixed>> $staff  Staff rows by user id.
	 *
	 * @return array<string, mixed>
	 */
	private static function withAuthorName(array $signal, array $staff): array {
		if (isset($signal['authorId']) === true) {
			$signal['authorName'] = self::staffName(staff: $staff, uid: (string)$signal['authorId']);
		}

		return $signal;
	}//end withAuthorName()

	/**
	 * The pill of a kind.
	 *
	 * @param string $kind A kind of KINDS.
	 * @param IL10N  $l10n The reader's language.
	 *
	 * @return string
	 */
	private function kindLabel(string $kind, IL10N $l10n): string {
		return match ($kind) {
			'attendance' => $l10n->t('Absence'),
			'grades' => $l10n->t('Grades'),
			'illness' => $l10n->t('Illness'),
			default => $l10n->t('Care'),
		};
	}//end kindLabel()

	/**
	 * A number with one decimal, a comma in every language but English.
	 *
	 * @param float $value The number.
	 * @param IL10N $l10n  The reader's language.
	 *
	 * @return string
	 */
	private static function decimal(float $value, IL10N $l10n): string {
		if (str_starts_with($l10n->getLanguageCode(), 'en') === true) {
			return number_format($value, 1, '.', '');
		}

		return number_format($value, 1, ',', '');
	}//end decimal()

	/**
	 * A staff member's name and, after a comma, her first qualification ("Anouk Visser, zorgcoördinator").
	 *
	 * @param array<string, array<string, mixed>> $staff Staff rows by user id.
	 * @param string                              $uid   The user.
	 *
	 * @return string
	 */
	private static function staffName(array $staff, string $uid): string {
		$row  = (array)($staff[$uid] ?? []);
		$name = trim((string)($row['name'] ?? ''));
		if ($name === '') {
			return $uid;
		}

		$what = (array)($row['qualifications'] ?? []);
		if (isset($what[0]) === true && is_string($what[0]) === true && $what[0] !== '') {
			return $name.', '.$what[0];
		}

		return $name;
	}//end staffName()

	/**
	 * A pupil's full name.
	 *
	 * @param array<string, mixed> $profile  Her profile.
	 * @param string               $fallback What to show without one.
	 *
	 * @return string
	 */
	private static function nameOf(array $profile, string $fallback): string {
		$name = trim(trim((string)($profile['givenName'] ?? '')).' '.trim((string)($profile['familyName'] ?? '')));
		if ($name === '') {
			return $fallback;
		}

		return $name;
	}//end nameOf()

	/**
	 * A pupil's initials: her given name's and her family name's last part ("Lisa van Dijk": LD).
	 *
	 * @param array<string, mixed> $profile Her profile.
	 * @param string               $name    Her name as shown.
	 *
	 * @return string
	 */
	private static function initialsOf(array $profile, string $name): string {
		$given  = trim((string)($profile['givenName'] ?? ''));
		$parts  = explode(' ', trim((string)($profile['familyName'] ?? '')));
		$last   = (string)end($parts);
		if ($given === '' && $last === '') {
			return mb_strtoupper(mb_substr($name, 0, 2));
		}

		return mb_strtoupper(mb_substr($given, 0, 1).mb_substr($last, 0, 1));
	}//end initialsOf()
}//end class
