<?php

/**
 * The teachers' notes on a pupil's page (board vaartveld/LqDetail).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use DateTimeZone;
use OCA\Learniq\Service\Pupil\PupilNotes;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Pupil\PupilNotes::class)]
class PupilNotesTest extends TestCase {

	/**
	 * Dutch words: "You" reads "U".
	 *
	 * @return IL10N
	 */
	private function words(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]): string {
				if ($text === 'You') {
					return 'U';
				}

				return vsprintf($text, $parameters);
			}
		);
		$l10n->method('getLocaleCode')->willReturn('nl_NL');
		return $l10n;
	}//end words()

	/**
	 * A dossier note.
	 *
	 * @param string $authorId        The author.
	 * @param string $date            The day.
	 * @param string $confidentiality The tier.
	 * @param string $body            The note.
	 *
	 * @return array<string, mixed>
	 */
	private static function note(string $authorId, string $date, string $confidentiality, string $body): array {
		return [
			'id' => 'note-' . $date . '-' . $authorId,
			'learnerId' => 'vo-leerling-121',
			'authorId' => $authorId,
			'date' => $date,
			'confidentiality' => $confidentiality,
			'body' => $body,
		];
	}//end note()

	/**
	 * The board's two notes for the mentor: the subject teacher's with her subject, the mentor's own as "U", oldest first.
	 *
	 * @return void
	 */
	public function testTheMentorReadsTheTeamsNotesAndHerOwnInTheOrderWritten(): void {
		$rows = (new PupilNotes())->notesOf(
			notes: [
				self::note(authorId: 'vo-docent-01', date: '2026-10-02', confidentiality: 'team-visible', body: 'Na de les met Fenna gesproken.'),
				self::note(authorId: 'vo-docent-07', date: '2026-10-01', confidentiality: 'team-visible', body: 'Fenna werkt hard.'),
			],
			readerId: 'vo-docent-01',
			names: ['vo-docent-01' => 'Pieter Jansen', 'vo-docent-07' => 'Mehmet Demir'],
			subjects: ['vo-docent-07' => 'Wiskunde A', 'vo-docent-01' => 'Nederlands'],
			l10n: $this->words(),
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		$this->assertSame(expected: ['Mehmet Demir, Wiskunde A · do 1 okt', 'U · vr 2 okt'], actual: array_column($rows, 'line'));
		$this->assertSame(expected: ['MD', 'PJ'], actual: array_column($rows, 'initials'));
		$this->assertSame(expected: ['Fenna werkt hard.', 'Na de les met Fenna gesproken.'], actual: array_column($rows, 'body'));
	}//end testTheMentorReadsTheTeamsNotesAndHerOwnInTheOrderWritten()

	/**
	 * A care-team note of someone else stays off the card; one of the reader's own shows; an empty note never does.
	 *
	 * @return void
	 */
	public function testACareTeamNoteShowsOnlyToItsAuthor(): void {
		$notes = [
			self::note(authorId: 'vo-zorgcoordinator-01', date: '2026-09-20', confidentiality: 'care-team-only', body: 'Vertrouwelijk.'),
			self::note(authorId: 'vo-docent-01', date: '2026-09-21', confidentiality: 'private-to-author', body: 'Eigen notitie.'),
			self::note(authorId: 'vo-docent-07', date: '2026-09-22', confidentiality: 'team-visible', body: '  '),
		];

		$rows = (new PupilNotes())->notesOf(
			notes: $notes,
			readerId: 'vo-docent-01',
			names: [],
			subjects: [],
			l10n: $this->words(),
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		$this->assertSame(expected: ['Eigen notitie.'], actual: array_column($rows, 'body'));
		$this->assertSame(expected: 'U · ma 21 sep', actual: $rows[0]['line']);
	}//end testACareTeamNoteShowsOnlyToItsAuthor()

	/**
	 * Only the newest three show; an author teaching the group nothing is named alone.
	 *
	 * @return void
	 */
	public function testTheCardKeepsTheNewestThree(): void {
		$notes = [];
		foreach (['2026-09-01', '2026-09-08', '2026-09-15', '2026-09-22'] as $date) {
			$notes[] = self::note(authorId: 'vo-decaan-01', date: $date, confidentiality: 'team-visible', body: 'Notitie ' . $date);
		}

		$rows = (new PupilNotes())->notesOf(
			notes: $notes,
			readerId: 'vo-docent-01',
			names: ['vo-decaan-01' => 'Ilse Smit'],
			subjects: [],
			l10n: $this->words(),
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		$this->assertSame(expected: ['2026-09-08', '2026-09-15', '2026-09-22'], actual: array_column($rows, 'date'));
		$this->assertSame(expected: 'Ilse Smit · di 22 sep', actual: $rows[2]['line']);
		$this->assertSame(expected: PupilNotes::SHOWN, actual: count($rows));
	}//end testTheCardKeepsTheNewestThree()

	/**
	 * A note without an author name has no initials, and a note without a usable
	 * date shows the author alone on its line.
	 *
	 * @return void
	 */
	public function testANoteWithoutAuthorNameOrUsableDateStillReads(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$rows = (new PupilNotes())->notesOf(
			notes: [
				self::note(authorId: '', date: '', confidentiality: 'team-visible', body: 'Zonder auteur.'),
				self::note(authorId: 'vo-docent-07', date: '2026-13-45', confidentiality: 'team-visible', body: 'Datum bestaat niet.'),
				self::note(authorId: 'vo-docent-09', date: 'gisteren', confidentiality: 'team-visible', body: 'Datum is geen dag.'),
			],
			readerId: 'vo-docent-01',
			names: ['vo-docent-07' => 'Mehmet', 'vo-docent-09' => 'Fenna de Vries'],
			subjects: [],
			l10n: $this->words(),
			zone: $zone,
		);

		$this->assertCount(expectedCount: 3, haystack: $rows);
		$byBody = array_column($rows, null, 'body');
		$this->assertSame(expected: '', actual: $byBody['Zonder auteur.']['initials']);
		$this->assertSame(expected: '', actual: $byBody['Zonder auteur.']['line']);
		$this->assertSame(expected: 'M', actual: $byBody['Datum bestaat niet.']['initials']);
		$this->assertSame(expected: 'Mehmet', actual: $byBody['Datum bestaat niet.']['line']);
		$this->assertSame(expected: 'FV', actual: $byBody['Datum is geen dag.']['initials']);
		$this->assertSame(expected: 'Fenna de Vries', actual: $byBody['Datum is geen dag.']['line']);
	}//end testANoteWithoutAuthorNameOrUsableDateStillReads()
}//end class
