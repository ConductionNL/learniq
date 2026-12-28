<?php

/**
 * ReadableCopies: the certificate's renewal line, a teacher availability
 * without a teacher and an exam sitting without rooms.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-certificate-names-its-holder-its-course-and-its-renewal
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ReadableCopies;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Copies that read a cohort's sessions or a Nextcloud user.
 */
#[CoversClass(\OCA\Learniq\Service\ReadableCopies::class)]
#[UsesClass(\OCA\Learniq\Service\CertificateCopies::class)]
#[UsesClass(\OCA\Learniq\Service\HourWeekCopies::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\CourseDayLines::class)]
#[UsesClass(\OCA\Learniq\Service\RoomNameList::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
class ReadableCopiesTest extends TestCase {

	/**
	 * The store the copies read.
	 *
	 * @var RegisterFaithfulStore
	 */
	private RegisterFaithfulStore $store;

	/**
	 * The user manager the copies name users with.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * The copies over a store with a course, a holder, two renewal enrolments and the sessions of one cohort.
	 *
	 * @return ReadableCopies
	 */
	private function copies(): ReadableCopies {
		$this->store = new RegisterFaithfulStore();
		$this->store->rows = [
			'learner-profile' => [['id' => 'lp-1', 'givenName' => 'Anna', 'familyName' => 'Bakker', 'organisationRef' => 'org-1']],
			'course'          => [['id' => 'c-1', 'name' => 'BHV']],
			'enrolment'       => [
				['id' => 'e-coming', 'lifecycle' => 'pending', 'cohortId' => 'coh-1'],
				['id' => 'e-nocohort', 'lifecycle' => 'active'],
			],
			'session'         => [
				['id' => 's-2', 'cohortId' => 'coh-1', 'startsAt' => '2026-10-15T09:00:00+02:00'],
				['id' => 's-1', 'cohortId' => 'coh-1', 'startsAt' => '2026-10-08T09:00:00+02:00'],
				['id' => 's-x', 'cohortId' => 'coh-2', 'startsAt' => '2026-09-01T09:00:00+02:00'],
			],
		];
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, $_rbac, $_multitenancy)
		);
		$this->users = $this->createMock(originalClassName: IUserManager::class);

		return new ReadableCopies(objectService: $objectService, users: $this->users);
	}//end copies()

	/**
	 * A certificate with a coming renewal names its first day, read from the cohort's sessions only.
	 *
	 * @return void
	 */
	public function testACertificateNamesTheFirstDayOfItsRenewal(): void {
		$copies = $this->copies()->derive(
			slug: 'credential',
			row: ['learnerId' => 'lp-1', 'courseId' => 'c-1', 'renewalEnrolmentId' => 'e-coming']
		);

		self::assertSame(expected: 'Herhaling op 8 oktober', actual: $copies['renewalLine']);
		self::assertSame(expected: 'Anna Bakker', actual: $copies['learnerName']);
		self::assertSame(expected: 'BHV', actual: $copies['courseName']);

		$sessionReads = array_values(
			array_filter($this->store->reads, static fn (array $read): bool => $read['config']['filters']['schema'] === 'session')
		);
		self::assertCount(expectedCount: 1, haystack: $sessionReads);
		self::assertSame(expected: 'coh-1', actual: $sessionReads[0]['config']['filters']['cohortId']);
		self::assertFalse(condition: $sessionReads[0]['rbac']);
		self::assertFalse(condition: $sessionReads[0]['multitenancy']);
	}//end testACertificateNamesTheFirstDayOfItsRenewal()

	/**
	 * A renewal enrolment without a cohort reads no sessions and has no line.
	 *
	 * @return void
	 */
	public function testARenewalWithoutACohortHasNoLine(): void {
		$copies = $this->copies()->derive(slug: 'credential', row: ['learnerId' => 'lp-1', 'courseId' => 'c-1', 'renewalEnrolmentId' => 'e-nocohort']);

		self::assertNull(actual: $copies['renewalLine']);
		foreach ($this->store->reads as $read) {
			self::assertNotSame(expected: 'session', actual: $read['config']['filters']['schema']);
		}
	}//end testARenewalWithoutACohortHasNoLine()

	/**
	 * An availability without a teacher id names nobody and asks no user manager.
	 *
	 * @return void
	 */
	public function testAnAvailabilityWithoutATeacherNamesNobody(): void {
		$copies = $this->copies();
		$this->users->expects($this->once())->method('getDisplayName')->with('jan')->willReturn(' Jan Smit ');

		self::assertSame(expected: ['teacherName' => null], actual: $copies->derive(slug: 'teacher-availability', row: ['teacherId' => '']));
		self::assertSame(expected: ['teacherName' => null], actual: $copies->derive(slug: 'teacher-availability', row: ['teacherId' => 42]));
		self::assertSame(expected: ['teacherName' => 'Jan Smit'], actual: $copies->derive(slug: 'teacher-availability', row: ['teacherId' => 'jan']));
	}//end testAnAvailabilityWithoutATeacherNamesNobody()

	/**
	 * A sitting whose rooms are not a list names no room.
	 *
	 * @return void
	 */
	public function testASittingWithoutARoomListNamesNoRoom(): void {
		$copies = $this->copies();
		$this->store->rows['exam-sitting'] = [['id' => 'sit-1', 'startsAt' => '2026-11-16T09:00:00+01:00', 'roomIds' => 'room-w2']];
		$this->store->rows['room'] = [['id' => 'room-w2', 'name' => 'Werkplaats W2']];

		$result = $copies->derive(slug: 'exam-assessor-assignment', row: ['examSittingId' => 'sit-1']);

		self::assertNull(actual: $result['sittingRoom']);
		self::assertSame(expected: '2026-11-16T09:00:00+01:00', actual: $result['sittingStartsAt']);
	}//end testASittingWithoutARoomListNamesNoRoom()

	/**
	 * A BPV hour week is stamped with its student's name and its days.
	 *
	 * @return void
	 */
	public function testAnHourWeekNamesItsStudentAndDays(): void {
		$copies = $this->copies();

		$result = $copies->derive(slug: 'bpv-hour-week', row: ['learnerRef' => 'lp-1', 'isoWeek' => '2026-W40']);

		self::assertSame(expected: 'Anna Bakker', actual: $result['learnerName']);
		self::assertNotNull(actual: $result['weekLabel']);
		self::assertSame(expected: [], actual: $copies->derive(slug: 'unknown-schema', row: []));
	}//end testAnHourWeekNamesItsStudentAndDays()
}//end class
