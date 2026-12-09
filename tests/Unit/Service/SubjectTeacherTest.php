<?php

/**
 * Who teaches a pupil one subject, written on her final grade.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ReadableCopies;
use OCA\Learniq\Service\SubjectTeacher;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * "Stuur Sander Bos een bericht" on Fenna's Wiskunde A.
 */
class SubjectTeacherTest extends TestCase {

	private const FENNA = 'ee02000a-0000-4000-8000-000000000534';

	private const WISKUNDE_A = 'course-wa';

	private RegisterFaithfulStore $store;

	/**
	 * The store: Fenna in 3HV-B (active) and 2HV-B (completed), the subject
	 * teacher of Wiskunde A in each group.
	 *
	 * @return ObjectService
	 */
	private function objects(): ObjectService {
		$this->store = new RegisterFaithfulStore();
		$this->store->rows = [
			'enrolment' => [
				['id' => 'e-old', 'learnerRef' => self::FENNA, 'cohortId' => '2hvb', 'lifecycle' => 'completed'],
				['id' => 'e-now', 'learnerRef' => self::FENNA, 'cohortId' => '3hvb', 'lifecycle' => 'active'],
			],
			'subjectteacherassignment' => [
				['id' => 'a-old', 'cohortId' => '2hvb', 'courseId' => self::WISKUNDE_A, 'teacherId' => 'vo-docent-09'],
				['id' => 'a-ne', 'cohortId' => '3hvb', 'courseId' => 'course-ne', 'teacherId' => 'vo-docent-01'],
				['id' => 'a-now', 'cohortId' => '3hvb', 'courseId' => self::WISKUNDE_A, 'teacherId' => 'vo-docent-07'],
			],
		];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, $_rbac, $_multitenancy)
		);
		return $objectService;
	}//end objects()

	/**
	 * A user manager that knows Sander Bos and Laura Hopgaard; everyone else reads as their uid.
	 *
	 * @return IUserManager
	 */
	private function users(): IUserManager {
		$names = ['vo-docent-07' => 'Sander Bos', 'vo-docent-09' => 'Laura Hopgaard'];
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): string => ($names[$uid] ?? $uid));
		return $users;
	}//end users()

	/**
	 * The teacher of the subject in her active group, not in last year's.
	 *
	 * @return void
	 */
	public function testTheTeacherOfHerActiveGroupTeachesTheSubject(): void {
		$teacher = new SubjectTeacher(objectService: $this->objects(), users: $this->users());

		self::assertSame(
			['teacherName' => 'Sander Bos', 'teacherRef' => 'vo-docent-07'],
			$teacher->ofGrade(row: ['learnerRef' => self::FENNA, 'courseId' => self::WISKUNDE_A])
		);
	}//end testTheTeacherOfHerActiveGroupTeachesTheSubject()

	/**
	 * No assignment, no pupil, no course, or a teacher without a display name gives neither.
	 *
	 * @return void
	 */
	public function testWithoutANamedTeacherTheGradeNamesNoOne(): void {
		$teacher = new SubjectTeacher(objectService: $this->objects(), users: $this->users());
		$none = ['teacherName' => null, 'teacherRef' => null];

		self::assertSame($none, $teacher->ofGrade(row: ['learnerRef' => self::FENNA, 'courseId' => 'course-ec']));
		self::assertSame($none, $teacher->ofGrade(row: ['courseId' => self::WISKUNDE_A]));
		self::assertSame($none, $teacher->ofGrade(row: ['learnerRef' => self::FENNA]));

		// Pieter Jansen's account has no display name of its own: never a user id on the page.
		self::assertSame($none, $teacher->ofGrade(row: ['learnerRef' => self::FENNA, 'courseId' => 'course-ne']));
	}//end testWithoutANamedTeacherTheGradeNamesNoOne()

	/**
	 * The readable copies of a final grade carry the teacher beside the subject's name.
	 *
	 * @return void
	 */
	public function testTheFinalGradeCopiesCarryTheTeacher(): void {
		$copies = new ReadableCopies(objectService: $this->objects(), users: $this->users());

		self::assertSame(['courseName', 'teacherName', 'teacherRef'], $copies->fields('final-grade'));
		self::assertSame(
			['courseName' => null, 'teacherName' => 'Sander Bos', 'teacherRef' => 'vo-docent-07'],
			$copies->derive('final-grade', ['learnerRef' => self::FENNA, 'courseId' => self::WISKUNDE_A])
		);
	}//end testTheFinalGradeCopiesCarryTheTeacher()

	/**
	 * Only a final grade gets teacher copies, and rows OpenRegister answers as plain arrays are read too.
	 *
	 * @return void
	 */
	public function testOnlyAFinalGradeGetsCopiesAndArrayRowsAreRead(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config): array => match ($config['filters']['schema']) {
				'enrolment' => [['learnerRef' => self::FENNA, 'cohortId' => '3hvb', 'lifecycle' => 'active']],
				default => [['cohortId' => '3hvb', 'courseId' => self::WISKUNDE_A, 'teacherId' => 'vo-docent-07']],
			}
		);
		$teacher = new SubjectTeacher(objectService: $objectService, users: $this->users());
		$row = ['learnerRef' => self::FENNA, 'courseId' => self::WISKUNDE_A];

		self::assertSame([], $teacher->copies(slug: 'homework', row: $row));
		self::assertSame(['teacherName' => 'Sander Bos', 'teacherRef' => 'vo-docent-07'], $teacher->copies(slug: 'final-grade', row: $row));
	}//end testOnlyAFinalGradeGetsCopiesAndArrayRowsAreRead()
}//end class
