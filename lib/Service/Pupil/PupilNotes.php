<?php

/**
 * Learniq Pupil Notes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The teachers' notes on a pupil's page (board vaartveld/LqDetail "Notities
 * van docenten, alleen zichtbaar voor het team"): the pupil's dossier notes
 * the team may read (confidentiality team-visible) plus the reader's own,
 * the newest few in the order they were written, each with the author's
 * initials, a line naming the author with the subject they teach the group
 * (or "You" for the reader's own) and the day, and the note itself.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use OCP\IL10N;
use Throwable;

/**
 * Picks and words the teachers' notes of a pupil's page.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
final class PupilNotes {

	/**
	 * The confidentiality of a note the whole team reads.
	 */
	public const TEAM_VISIBLE = 'team-visible';

	/**
	 * How many notes the card shows: the newest ones.
	 */
	public const SHOWN = 3;

	/**
	 * The notes for the card.
	 *
	 * @param list<array<string, mixed>> $notes    The pupil's dossier notes.
	 * @param string                     $readerId The reader's Nextcloud user id.
	 * @param array<string, string>      $names    Display name per author user id.
	 * @param array<string, string>      $subjects The subject an author teaches the pupil's group, per user id.
	 * @param IL10N                      $l10n     The reader's language.
	 * @param DateTimeZone               $zone     The school's zone.
	 *
	 * @return list<array{id: string, author: string, initials: string, line: string, body: string, date: string}>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function notesOf(array $notes, string $readerId, array $names, array $subjects, IL10N $l10n, DateTimeZone $zone): array {
		$context = ['readerId' => $readerId, 'names' => $names, 'subjects' => $subjects, 'l10n' => $l10n, 'zone' => $zone];
		$rows    = [];
		foreach ($this->latestReadable(notes: $notes, readerId: $readerId) as $note) {
			$rows[] = $this->rowOf(note: $note, context: $context);
		}

		return $rows;
	}//end notesOf()

	/**
	 * The last SHOWN notes the reader may see, oldest first.
	 *
	 * @param list<array<string, mixed>> $notes    The pupil's dossier notes.
	 * @param string                     $readerId The reader's Nextcloud user id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function latestReadable(array $notes, string $readerId): array {
		$readable = array_values(
			array_filter(
				$notes,
				fn (array $note): bool => $this->readable(note: $note, readerId: $readerId)
			)
		);

		usort(
			$readable,
			static fn (array $one, array $other): int => strcmp((string)($one['date'] ?? ''), (string)($other['date'] ?? ''))
		);

		return array_slice($readable, -self::SHOWN);
	}//end latestReadable()

	/**
	 * One note's row on the card.
	 *
	 * @param array<string, mixed> $note    The note.
	 * @param array<string, mixed> $context `readerId`, `names`, `subjects`, `l10n` and `zone` as notesOf() takes them.
	 *
	 * @return array{id: string, author: string, initials: string, line: string, body: string, date: string}
	 */
	private function rowOf(array $note, array $context): array {
		$name = self::nameOf(note: $note, context: $context);

		return [
			'id'       => (string)($note['id'] ?? ($note['uuid'] ?? '')),
			'author'   => $name,
			'initials' => $this->initialsOf(name: $name),
			'line'     => $this->lineOf(note: $note, context: $context),
			'body'     => trim((string)($note['body'] ?? '')),
			'date'     => (string)($note['date'] ?? ''),
		];
	}//end rowOf()

	/**
	 * The line under a note: who wrote it (the reader's own say "You"), then the short day.
	 *
	 * @param array<string, mixed> $note    The note.
	 * @param array<string, mixed> $context `readerId`, `names`, `subjects`, `l10n` and `zone` as notesOf() takes them.
	 *
	 * @return string
	 */
	private function lineOf(array $note, array $context): string {
		$authorId = (string)($note['authorId'] ?? '');
		$line     = $this->authorOf(name: self::nameOf(note: $note, context: $context), subject: ($context['subjects'][$authorId] ?? ''));
		if ($authorId === $context['readerId']) {
			$line = $context['l10n']->t('You');
		}

		$day = $this->shortDay(date: (string)($note['date'] ?? ''), l10n: $context['l10n'], zone: $context['zone']);
		if ($day !== '') {
			$line .= ' · ' . $day;
		}

		return $line;
	}//end lineOf()

	/**
	 * The name of a note's author, or the author's user id when the name is not known.
	 *
	 * @param array<string, mixed> $note    The note.
	 * @param array<string, mixed> $context `names` as notesOf() takes them.
	 *
	 * @return string
	 */
	private static function nameOf(array $note, array $context): string {
		$authorId = (string)($note['authorId'] ?? '');

		return (string)($context['names'][$authorId] ?? $authorId);
	}//end nameOf()

	/**
	 * Whether the reader sees the note on the card: the team's notes and her own, never an empty one.
	 *
	 * @param array<string, mixed> $note     The note.
	 * @param string               $readerId The reader.
	 *
	 * @return bool
	 */
	private function readable(array $note, string $readerId): bool {
		if (trim((string)($note['body'] ?? '')) === '') {
			return false;
		}

		if (($note['confidentiality'] ?? null) === self::TEAM_VISIBLE) {
			return true;
		}

		return $readerId !== '' && ($note['authorId'] ?? null) === $readerId;
	}//end readable()

	/**
	 * "Mehmet Demir, Wiskunde A", or the name alone for an author who teaches the group no subject.
	 *
	 * @param string $name    The author's name.
	 * @param string $subject The subject.
	 *
	 * @return string
	 */
	private function authorOf(string $name, string $subject): string {
		if ($subject === '') {
			return $name;
		}

		return $name . ', ' . $subject;
	}//end authorOf()

	/**
	 * The first letters of the first and the last word of a name.
	 *
	 * @param string $name The name.
	 *
	 * @return string
	 */
	private function initialsOf(string $name): string {
		$parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
		if ($parts === false || $parts === []) {
			return '';
		}

		$initials = mb_strtoupper(mb_substr($parts[0], 0, 1));
		if (count($parts) > 1) {
			$initials .= mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1));
		}

		return $initials;
	}//end initialsOf()

	/**
	 * A Y-m-d day as "do 1 okt" in the reader's language; '' for no day.
	 *
	 * @param string       $date The day.
	 * @param IL10N        $l10n The reader's language.
	 * @param DateTimeZone $zone The school's zone.
	 *
	 * @return string
	 */
	private function shortDay(string $date, IL10N $l10n, DateTimeZone $zone): string {
		if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date) !== 1) {
			return '';
		}

		try {
			$day = new DateTimeImmutable(substr($date, 0, 10), $zone);
		} catch (Throwable) {
			return '';
		}

		$formatter = new IntlDateFormatter($l10n->getLocaleCode(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, null, 'EEE d MMM');
		$text      = $formatter->format($day);
		if ($text === false) {
			return $day->format('Y-m-d');
		}

		return str_replace('.', '', $text);
	}//end shortDay()
}//end class
