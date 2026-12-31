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
		$window = [$today->modify('-' . self::DAYS . ' days')->format('Y-m-d'), $today->format('Y-m-d')];
		$rows   = [];
		foreach ($notes as $note) {
			if (self::inWindow(note: $note, window: $window) === false || $this->shown(note: $note, staffRef: $staffRef) === false) {
				continue;
			}

			$author = (string)($note['authorId'] ?? '');
			$title  = self::titleOf(author: $author, authorNames: $authorNames, subjectNames: $subjectNames);
			$rows[] = self::rowOf(note: $note, heading: ['title' => $title, 'about' => ($pupilNames[(string)($note['learnerId'] ?? '')] ?? '')]);
		}

		return $rows;
	}//end rows()

	/**
	 * Whether a note dated in the window is on her Today: someone else wrote it and she may read it.
	 *
	 * @param array<string, mixed> $note     The note.
	 * @param string               $staffRef The mentor.
	 *
	 * @return bool
	 */
	private function shown(array $note, string $staffRef): bool {
		$author = (string)($note['authorId'] ?? '');
		if ($author === '' || $author === $staffRef) {
			return false;
		}

		return $this->readableBy(note: $note, staffRef: $staffRef);
	}//end shown()

	/**
	 * Whether a note is dated in the window.
	 *
	 * @param array<string, mixed>        $note   The note.
	 * @param array{0: string, 1: string} $window The first and last date, as Y-m-d.
	 *
	 * @return bool
	 */
	private static function inWindow(array $note, array $window): bool {
		$date = substr((string)($note['date'] ?? ''), 0, 10);

		return $date >= $window[0] && $date <= $window[1];
	}//end inWindow()

	/**
	 * One note's row.
	 *
	 * @param array<string, mixed>               $note    The note.
	 * @param array{title: string, about: string} $heading The colleague and their subject, and the pupil's name.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowOf(array $note, array $heading): array {
		return [
			'threadId' => self::idOf(row: $note),
			'kind'     => 'colleague',
			'title'    => $heading['title'],
			'about'    => $heading['about'],
			'line'     => (new ParentMessages())->line(body: (string)($note['body'] ?? '')),
			'sentAt'   => substr((string)($note['date'] ?? ''), 0, 10),
			'fromMe'   => false,
			'unread'   => false,
		];
	}//end rowOf()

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
