<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use DateTimeZone;
use OCA\Learniq\Service\Pupil\NextStep;
use OCA\Learniq\Service\Pupil\PupilNotes;
use OCA\Learniq\Service\Pupil\PupilPagePeople;
use OCA\Learniq\Service\Pupil\PupilPageReader;
use OCA\Learniq\Service\Pupil\PupilWorkReader;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The people side of a pupil's page: notes with named authors, guardians and display names.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilPagePeopleTest extends TestCase {

	private PupilPageReader&MockObject $reader;

	private IUserManager&MockObject $userManager;

	private PupilPagePeople $people;

	/**
	 * Build the service over mocked readers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader      = $this->createMock(type: PupilPageReader::class);
		$this->userManager = $this->createMock(type: IUserManager::class);
		$l10n              = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters));
		$l10n->method('getLocaleCode')->willReturn('nl_NL');

		$this->people = new PupilPagePeople(
			reader: $this->reader,
			work: $this->createMock(type: PupilWorkReader::class),
			nextStep: new NextStep(),
			userManager: $this->userManager,
			time: $this->createMock(type: ITimeFactory::class),
			l10n: $l10n
		);
	}//end setUp()

	/**
	 * A Nextcloud user among the people gets their display name; a person without a user keeps their own name.
	 *
	 * @return void
	 */
	public function testNamedFillsTheDisplayNameOfEachNextcloudUser(): void {
		$this->userManager->method('getDisplayName')->willReturnMap([['mehmet', 'Mehmet Demir'], ['gone', null]]);

		$named = $this->people->named(people: [
			['role' => 'teacher', 'userId' => 'mehmet'],
			['role' => 'workplace', 'name' => 'Praktijkopleider Jansen'],
			['role' => 'teacher', 'userId' => 'gone', 'name' => 'Old name'],
		]);

		self::assertSame('Mehmet Demir', $named[0]['name']);
		self::assertSame('Praktijkopleider Jansen', $named[1]['name']);
		self::assertSame('', $named[2]['name']);
		self::assertSame('workplace', $named[1]['role']);
	}//end testNamedFillsTheDisplayNameOfEachNextcloudUser()

	/**
	 * A person without a name or a user gets an empty name, not a missing key.
	 *
	 * @return void
	 */
	public function testNamedLeavesAnEmptyNameWhenThereIsNoSource(): void {
		self::assertSame([['role' => 'x', 'name' => '']], $this->people->named(people: [['role' => 'x']]));
		self::assertSame([], $this->people->named(people: []));
	}//end testNamedLeavesAnEmptyNameWhenThereIsNoSource()

	/**
	 * Guardian profiles come in guardianRefs order, without duplicates, non-strings and unreadable ones.
	 *
	 * @return void
	 */
	public function testGuardianProfilesSkipDuplicatesAndUnreadableOnes(): void {
		$this->reader->method('profileById')->willReturnCallback(
			static fn (string $profileId): ?array => $profileId === 'gone' ? null : ['id' => $profileId]
		);

		$profiles = $this->people->guardianProfiles(profile: ['guardianRefs' => ['b', 'a', 'b', 7, 'gone']]);

		self::assertSame([['id' => 'b'], ['id' => 'a']], $profiles);
		self::assertSame([], $this->people->guardianProfiles(profile: []));
	}//end testGuardianProfilesSkipDuplicatesAndUnreadableOnes()

	/**
	 * A pupil without dossier notes has an empty card and no author is looked up.
	 *
	 * @return void
	 */
	public function testNotesOfWithoutNotesIsEmpty(): void {
		$this->reader->method('ofPupil')->willReturn([]);
		$this->userManager->expects(self::never())->method('getDisplayName');

		$user = $this->createMock(type: IUser::class);
		self::assertSame([], $this->people->notesOf(user: $user, learnerId: 'pupil', cohort: [], zone: new DateTimeZone('Europe/Amsterdam')));
	}//end testNotesOfWithoutNotesIsEmpty()

	/**
	 * A note shows its author's display name, and the subject that author teaches the group.
	 *
	 * @return void
	 */
	public function testNotesOfNamesTheAuthorWithTheirSubject(): void {
		$team = PupilNotes::TEAM_VISIBLE;
		$this->reader->method('ofPupil')->willReturn(
			[['id' => 'n1', 'authorId' => 'mehmet', 'body' => 'Goed bezig', 'date' => '2026-12-01', 'confidentiality' => $team]]
		);
		$this->reader->method('idOf')->willReturn('cohort-1');
		$this->reader->method('ofPupils')->willReturn(
			['cohort-1' => [
				['teacherId' => '', 'courseId' => 'c0'],
				['teacherId' => 'mehmet', 'courseId' => 'c1'],
				['teacherId' => 'mehmet', 'courseId' => 'c2'],
			]]
		);
		$this->reader->method('byId')->willReturnCallback(
			static fn (string $schema, string $id): ?array => ['name' => $id === 'c1' ? ' Wiskunde A ' : 'Nederlands']
		);
		$this->userManager->method('getDisplayName')->with('mehmet')->willReturn('Mehmet Demir');

		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('someone-else');

		$rows = $this->people->notesOf(user: $user, learnerId: 'pupil', cohort: ['id' => 'cohort-1'], zone: new DateTimeZone('Europe/Amsterdam'));

		self::assertCount(1, $rows);
		self::assertSame('Mehmet Demir', $rows[0]['author']);
		self::assertSame('Goed bezig', $rows[0]['body']);
		self::assertStringStartsWith('Mehmet Demir, Wiskunde A', $rows[0]['line']);
	}//end testNotesOfNamesTheAuthorWithTheirSubject()

	/**
	 * An author without a user record is shown by their id.
	 *
	 * @return void
	 */
	public function testNotesOfFallsBackToTheAuthorIdWhenTheUserIsUnknown(): void {
		$this->reader->method('ofPupil')->willReturn(
			[['id' => 'n1', 'authorId' => 'ghost', 'body' => 'Note', 'date' => '2026-12-01', 'confidentiality' => PupilNotes::TEAM_VISIBLE]]
		);
		$this->reader->method('idOf')->willReturn('cohort-1');
		$this->reader->method('ofPupils')->willReturn([]);
		$this->userManager->method('getDisplayName')->willReturn(null);

		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('reader');

		$rows = $this->people->notesOf(user: $user, learnerId: 'pupil', cohort: [], zone: new DateTimeZone('Europe/Amsterdam'));

		self::assertSame('ghost', $rows[0]['author']);
	}//end testNotesOfFallsBackToTheAuthorIdWhenTheUserIsUnknown()

	/**
	 * The service over the doubles, with a clock fixed at the old test's moment.
	 *
	 * @return PupilPagePeople
	 */
	private function peopleAtFixedTime(): PupilPagePeople {
		$time = $this->createStub(type: ITimeFactory::class);
		$time->method('getTime')->willReturn(1767088800);
		$l10n = $this->createStub(type: IL10N::class);

		return new PupilPagePeople(
			reader: $this->reader,
			work: $this->createStub(type: PupilWorkReader::class),
			nextStep: new NextStep(),
			userManager: $this->userManager,
			time: $time,
			l10n: $l10n
		);
	}//end peopleAtFixedTime()

	/**
	 * Each guardian reference is read once; references that are not strings or not found give no profile.
	 *
	 * @return void
	 */
	public function testGuardianProfilesReadsEachReferenceOnce(): void {
		$this->reader->expects($this->exactly(count: 2))->method('profileById')
			->willReturnMap(valueMap: [['g1', ['id' => 'g1', 'fullName' => 'Anna de Boer']], ['gone', null]]);

		$profiles = $this->peopleAtFixedTime()->guardianProfiles(profile: ['guardianRefs' => ['g1', 'g1', 7, 'gone']]);

		self::assertSame(expected: [['id' => 'g1', 'fullName' => 'Anna de Boer']], actual: $profiles);
	}//end testGuardianProfilesReadsEachReferenceOnce()

	/**
	 * A profile without guardian references gives no profiles and reads nothing.
	 *
	 * @return void
	 */
	public function testAProfileWithoutGuardiansGivesNone(): void {
		$this->reader->expects($this->never())->method('profileById');

		self::assertSame(expected: [], actual: $this->peopleAtFixedTime()->guardianProfiles(profile: []));
		self::assertSame(expected: [], actual: $this->peopleAtFixedTime()->guardianProfiles(profile: ['guardianRefs' => []]));
	}//end testAProfileWithoutGuardiansGivesNone()

	/**
	 * A single reference stored as text is read like a list of one.
	 *
	 * @return void
	 */
	public function testASingleReferenceAsTextIsRead(): void {
		$this->reader->expects($this->once())->method('profileById')->with('g1')->willReturn(['id' => 'g1']);

		self::assertSame(expected: [['id' => 'g1']], actual: $this->peopleAtFixedTime()->guardianProfiles(profile: ['guardianRefs' => 'g1']));
	}//end testASingleReferenceAsTextIsRead()

	/**
	 * A conference slot without a guardian name gets the guardian's name, read once per guardian;
	 * a slot that already has a name is not looked up.
	 *
	 * @return void
	 */
	public function testConferenceSlotsGetTheGuardiansNameOncePerGuardian(): void {
		$this->reader->method('idOf')->willReturnCallback(callback: static fn (array $row): string => (string)($row['id'] ?? ''));
		$this->reader->method('ofPupil')->willReturn([
			['id' => 's1', 'guardianRef' => 'g1'],
			['id' => 's2', 'guardianRef' => 'g1'],
			['id' => 's3', 'guardianRef' => 'g2', 'guardianName' => 'Named already'],
		]);
		$this->reader->expects($this->once())->method('profileById')->with('g1')
			->willReturn(['givenName' => 'Piet', 'familyName' => 'Jansen']);

		$this->peopleAtFixedTime()->nextStepOf(learnerId: 'l1', placements: [], flags: [], zone: new DateTimeZone('Europe/Amsterdam'));
	}//end testConferenceSlotsGetTheGuardiansNameOncePerGuardian()
}//end class
