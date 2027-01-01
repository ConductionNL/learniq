<?php

/**
 * ColleagueNotes: which colleagues' dossier notes reach a mentor's Today, and how they read.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-parents-and-colleagues-wrote-about-her-class
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\ColleagueNotes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Today\ColleagueNotes::class)]
#[UsesClass(\OCA\Learniq\Service\Today\ParentMessages::class)]
final class ColleagueNotesTest extends TestCase {

	private const MENTOR = 'mentor-1';

	/**
	 * Rows for these notes, today 2026-12-14.
	 *
	 * @param list<array<string, mixed>> $notes        The notes.
	 * @param array<string, string>      $subjectNames Author => subject.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(array $notes, array $subjectNames = []): array {
		return (new ColleagueNotes())->rows(
			notes: $notes,
			staffRef: self::MENTOR,
			today: new DateTimeImmutable('2026-12-14'),
			pupilNames: ['kid-1' => 'Noor de Wit'],
			authorNames: ['sander' => 'Sander Bos'],
			subjectNames: $subjectNames
		);
	}//end rows()

	/**
	 * A team-visible note from a colleague in the window becomes one row.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-3hv-b-on-monday-mentors-today-lists-what-parents-and-colleagues-wrote-about
	 */
	public function testATeamVisibleNoteBecomesARow(): void {
		$rows = $this->rows(
			notes: [[
				'id' => 'n1',
				'authorId' => 'sander',
				'date' => '2026-12-10T09:30:00+01:00',
				'confidentiality' => 'team-visible',
				'learnerId' => 'kid-1',
				'body' => "Noor  struggled\nwith the test.",
			]],
			subjectNames: ['sander' => 'Wiskunde A']
		);

		self::assertSame(
			[[
				'threadId' => 'n1',
				'kind' => 'colleague',
				'title' => 'Sander Bos, Wiskunde A',
				'about' => 'Noor de Wit',
				'line' => 'Noor struggled with the test.',
				'sentAt' => '2026-12-10',
				'fromMe' => false,
				'unread' => false,
			]],
			$rows
		);
	}//end testATeamVisibleNoteBecomesARow()

	/**
	 * Without a subject the title is the name; without a name, the author id.
	 *
	 * @return void
	 */
	public function testTitleFallsBackToNameThenId(): void {
		$rows = $this->rows(
			notes: [
				['id' => 'n1', 'authorId' => 'sander', 'date' => '2026-12-14', 'confidentiality' => 'team-visible'],
				['id' => 'n2', 'authorId' => 'anna', 'date' => '2026-12-14', 'confidentiality' => 'team-visible'],
			]
		);

		self::assertSame(['Sander Bos', 'anna'], array_column($rows, 'title'));
		self::assertSame(['', ''], array_column($rows, 'about'));
	}//end testTitleFallsBackToNameThenId()

	/**
	 * The window is the last 14 days up to today, both ends included.
	 *
	 * @return void
	 */
	public function testOnlyNotesInTheWindowCount(): void {
		$note = fn (string $id, string $date): array => ['id' => $id, 'authorId' => 'sander', 'date' => $date, 'confidentiality' => 'team-visible'];
		$rows = $this->rows(
			notes: [
				$note('too-old', '2026-11-29'),
				$note('first-day', '2026-11-30'),
				$note('today', '2026-12-14T23:59:00'),
				$note('tomorrow', '2026-12-15'),
				$note('no-date', ''),
			]
		);

		self::assertSame(['first-day', 'today'], array_column($rows, 'threadId'));
	}//end testOnlyNotesInTheWindowCount()

	/**
	 * The mentor's own notes and notes without an author are left out.
	 *
	 * @return void
	 */
	public function testOwnAndAuthorlessNotesAreLeftOut(): void {
		$rows = $this->rows(
			notes: [
				['id' => 'mine', 'authorId' => self::MENTOR, 'date' => '2026-12-14', 'confidentiality' => 'team-visible'],
				['id' => 'nobody', 'date' => '2026-12-14', 'confidentiality' => 'team-visible'],
			]
		);

		self::assertSame([], $rows);
	}//end testOwnAndAuthorlessNotesAreLeftOut()

	/**
	 * A confidential note reaches her only when she is on its care team.
	 *
	 * @return void
	 */
	public function testConfidentialNotesNeedTheCareTeam(): void {
		$rows = $this->rows(
			notes: [
				['id' => 'care', 'authorId' => 'sander', 'date' => '2026-12-14', 'confidentiality' => 'care-team', 'careTeamUserIds' => ['x', self::MENTOR]],
				['id' => 'not-on-team', 'authorId' => 'sander', 'date' => '2026-12-14', 'confidentiality' => 'care-team', 'careTeamUserIds' => ['x']],
				['id' => 'no-level', 'authorId' => 'sander', 'date' => '2026-12-14'],
			]
		);

		self::assertSame(['care'], array_column($rows, 'threadId'));
	}//end testConfidentialNotesNeedTheCareTeam()
}//end class
