<?php

/**
 * Learniq Colleague Notes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rule behind the colleagues' rows of "From parents and colleagues" on a
 * mentor's Today: what a colleague wrote lately in the dossier of a pupil of
 * her mentor class, as a row beside the parents' conversations. Rows already
 * read go in, so every case is a unit test.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-parents-and-colleagues-wrote-about-her-class
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;

/**
 * A colleague's recent dossier notes on the mentor's pupils, as message rows.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-parents-and-colleagues-wrote-about-her-class
 */
final class ColleagueNotes {
	use RowValues;

	/**
	 * How many days back a colleague's note still counts as news.
	 *
	 * @var int
	 */
	public const DAYS = 14;

	/**
	 * The confidentiality every member of the team may read.
	 *
	 * @var string
	 */
	private const TEAM_VISIBLE = 'team-visible';

	/**
	 * The notes as rows: written by someone else than the mentor, dated in the
	 * last DAYS days up to today, and readable by her (team-visible, or she is
	 * on the note's care team). The title names the colleague and the subject
	 * they teach the pupil's group ("Sander Bos, Wiskunde A"), the line is the
	 * note itself.
	 *
	 * @param list<array<string, mixed>> $notes        Dossier notes on her pupils.
	 * @param string                     $staffRef     The mentor's user id.
	 * @param DateTimeImmutable          $today        Today.
	 * @param array<string, string>      $pupilNames   Pupil user id => name.
	 * @param array<string, string>      $authorNames  Author user id => name.
	 * @param array<string, string>      $subjectNames Author user id => the subject they teach her class.
	 *
	 * @return list<array<string, mixed>> Rows: threadId, kind, title, about, line, sentAt, fromMe, unread.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-parents-and-colleagues-wrote-about-her-class
	 */
	public function rows(
		array $notes,
		string $staffRef,
		DateTimeImmutable $today,
		array $pupilNames,
		array $authorNames,
		array $subjectNames
	): array {
		$until = $today->format('Y-m-d');
		$since = $today->modify('-' . self::DAYS . ' days')->format('Y-m-d');
		$rows = [];
		foreach ($notes as $note) {
			$author = (string)($note['authorId'] ?? '');
			$date = substr((string)($note['date'] ?? ''), 0, 10);
			if ($author === '' || $author === $staffRef || $date < $since || $date > $until
				|| $this->readableBy(note: $note, staffRef: $staffRef) === false
			) {
				continue;
			}

			$rows[] = [
				'threadId' => self::idOf(row: $note),
				'kind' => 'colleague',
				'title' => self::titleOf(author: $author, authorNames: $authorNames, subjectNames: $subjectNames),
				'about' => ($pupilNames[(string)($note['learnerId'] ?? '')] ?? ''),
				'line' => (new ParentMessages())->line(body: (string)($note['body'] ?? '')),
				'sentAt' => $date,
				'fromMe' => false,
				'unread' => false,
			];
		}

		return $rows;
	}//end rows()

	/**
	 * The author's name, with the subject they teach her class when known.
	 *
	 * @param string                $author       The author's user id.
	 * @param array<string, string> $authorNames  Author user id => name.
	 * @param array<string, string> $subjectNames Author user id => subject.
	 *
	 * @return string "Sander Bos, Wiskunde A", or the name alone.
	 */
	private static function titleOf(string $author, array $authorNames, array $subjectNames): string {
		$title = ($authorNames[$author] ?? $author);
		if (($subjectNames[$author] ?? '') !== '') {
			$title .= ', '.$subjectNames[$author];
		}

		return $title;
	}//end titleOf()

	/**
	 * Whether the mentor may read the note on her Today.
	 *
	 * @param array<string, mixed> $note     The note.
	 * @param string               $staffRef The mentor.
	 *
	 * @return bool
	 */
	private function readableBy(array $note, string $staffRef): bool {
		if ((string)($note['confidentiality'] ?? '') === self::TEAM_VISIBLE) {
			return true;
		}

		return in_array($staffRef, array_map('strval', (array)($note['careTeamUserIds'] ?? [])), true);
	}//end readableBy()
}//end class
