<?php

/**
 * PupilPagePeopleTest
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude Test of a lookup helper of the pupil page, not a behavioural requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use DateTimeZone;
use OCA\Learniq\Service\Pupil\NextStep;
use OCA\Learniq\Service\Pupil\PupilPagePeople;
use OCA\Learniq\Service\Pupil\PupilPageReader;
use OCA\Learniq\Service\Pupil\PupilWorkReader;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The people around a pupil: guardian profiles, guardian names on conference slots, and dossier notes.
 */
#[CoversClass(PupilPagePeople::class)]
final class PupilPagePeopleTest extends TestCase {

	/**
	 * The page reader double.
	 *
	 * @var PupilPageReader&MockObject
	 */
	private PupilPageReader&MockObject $reader;

	/**
	 * The user manager double.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader = $this->createMock(type: PupilPageReader::class);
		$this->users  = $this->createMock(type: IUserManager::class);
	}//end setUp()

	/**
	 * The service over the doubles.
	 *
	 * @return PupilPagePeople
	 */
	private function people(): PupilPagePeople {
		$time = $this->createStub(type: ITimeFactory::class);
		$time->method('getTime')->willReturn(1767088800);

		return new PupilPagePeople(
			reader: $this->reader,
			work: $this->createStub(type: PupilWorkReader::class),
			nextStep: new NextStep(),
			userManager: $this->users,
			time: $time,
			l10n: $this->createStub(type: IL10N::class),
		);
	}//end people()

	/**
	 * Each guardian reference is read once; references that are not strings or not found give no profile.
	 *
	 * @return void
	 */
	public function testGuardianProfilesReadsEachReferenceOnce(): void {
		$this->reader->expects($this->exactly(2))->method('profileById')
			->willReturnCallback(callback: static fn (string $profileId): ?array => $profileId === 'g1' ? ['id' => 'g1', 'fullName' => 'Anna de Boer'] : null);

		$profiles = $this->people()->guardianProfiles(profile: ['guardianRefs' => ['g1', 'g1', 7, 'gone']]);

		self::assertSame(expected: [['id' => 'g1', 'fullName' => 'Anna de Boer']], actual: $profiles);
	}//end testGuardianProfilesReadsEachReferenceOnce()

	/**
	 * A profile without guardian references gives no profiles and reads nothing.
	 *
	 * @return void
	 */
	public function testAProfileWithoutGuardiansGivesNone(): void {
		$this->reader->expects($this->never())->method('profileById');

		self::assertSame(expected: [], actual: $this->people()->guardianProfiles(profile: []));
		self::assertSame(expected: [], actual: $this->people()->guardianProfiles(profile: ['guardianRefs' => []]));
	}//end testAProfileWithoutGuardiansGivesNone()

	/**
	 * A single reference stored as text is read like a list of one.
	 *
	 * @return void
	 */
	public function testASingleReferenceAsTextIsRead(): void {
		$this->reader->expects($this->once())->method('profileById')->with('g1')->willReturn(['id' => 'g1']);

		self::assertSame(expected: [['id' => 'g1']], actual: $this->people()->guardianProfiles(profile: ['guardianRefs' => 'g1']));
	}//end testASingleReferenceAsTextIsRead()

	/**
	 * A pupil without dossier notes gives no notes, without looking up any author or subject.
	 *
	 * @return void
	 */
	public function testNoNotesMeansNoLookups(): void {
		$this->reader->method('ofPupil')->willReturn([]);
		$this->reader->expects($this->never())->method('ofPupils');
		$this->users->expects($this->never())->method('getDisplayName');
		$user = $this->createStub(type: IUser::class);

		$notes = $this->people()->notesOf(user: $user, learnerId: 'l1', cohort: ['id' => 'c1'], zone: new DateTimeZone('Europe/Amsterdam'));

		self::assertSame(expected: [], actual: $notes);
	}//end testNoNotesMeansNoLookups()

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

		$this->people()->nextStepOf(learnerId: 'l1', placements: [], flags: [], zone: new DateTimeZone('Europe/Amsterdam'));
	}//end testConferenceSlotsGetTheGuardiansNameOncePerGuardian()
}//end class
