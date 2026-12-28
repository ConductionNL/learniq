<?php

/**
 * The reads behind the First today card: own groups only, a refused register, and rows with the caller's rights.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Attendance\RollCallAccess;
use OCA\Learniq\Service\Attendance\RollCallException;
use OCA\Learniq\Service\Attendance\RollCallReader;
use OCA\Learniq\Service\Today\FirstTodayPupilNames;
use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\FirstTodaySignalSources;
use OCA\Learniq\Service\Today\TodayContext;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Today\FirstTodayReader::class)]
#[UsesClass(\OCA\Learniq\Service\Attendance\RollCallException::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayContext::class)]
#[UsesClass(\OCA\Learniq\Service\Today\LessonsToday::class)]
#[UsesClass(\OCA\Learniq\Service\Today\LessonFacts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\FirstTodayPupilNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\FirstTodaySignalSources::class)]
#[UsesClass(\OCA\Learniq\Service\Attendance\RollCallPagedRows::class)]
#[UsesClass(\OCA\Learniq\Service\Attendance\RollCallSessionMarks::class)]
class FirstTodayReaderTest extends TestCase {

	/**
	 * A user signed in as daan.
	 *
	 * @return IUser
	 */
	private function daan(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('daan');
		return $user;
	}//end daan()

	/**
	 * Daan on Monday 5 October 2026 at 8.40, Amsterdam.
	 *
	 * @return TodayContext
	 */
	private function monday(): TodayContext {
		return new TodayContext(user: $this->daan(), now: new DateTimeImmutable('2026-10-05T08:40:00', new DateTimeZone('Europe/Amsterdam')));
	}//end monday()

	/**
	 * The context carries now in the caller's time zone.
	 *
	 * @return void
	 */
	public function testTheContextIsNowInTheCallersZone(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('zone')->willReturn(new DateTimeZone('Europe/Amsterdam'));
		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('getTime')->willReturn((new DateTimeImmutable('2026-10-04T22:30:00Z'))->getTimestamp());

		$context = (new FirstTodayReader(
			objectService: $this->createMock(originalClassName: ObjectService::class),
			access: $access,
			reader: $this->createMock(originalClassName: RollCallReader::class),
			time: $clock
		))
			->contextFor(user: $this->daan());

		self::assertSame(expected: '2026-10-05', actual: $context->today());
		self::assertSame(expected: 'daan', actual: $context->uid());
		self::assertSame(expected: 'Europe/Amsterdam', actual: $context->zone()->getName());
	}//end testTheContextIsNowInTheCallersZone()

	/**
	 * A teacher's own groups carry today's lessons, the marks per lesson and the parent reports.
	 *
	 * @return void
	 */
	public function testOwnGroupsCarryLessonsMarksAndReports(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willReturn([
			['id' => 'groep-7', 'name' => 'Groep 7', 'learnerIds' => ['vera', 'sami', '']],
			['id' => 'groep-3', 'name' => 'Groep 3', 'learnerIds' => ['x']],
		]);
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->method('teachersOf')->willReturnMap(
			[
				[['id' => 'groep-7', 'name' => 'Groep 7', 'learnerIds' => ['vera', 'sami', '']], ['daan']],
				[['id' => 'groep-3', 'name' => 'Groep 3', 'learnerIds' => ['x']], ['anne']],
			]
		);
		$reader->expects(self::once())->method('sessionsWithCancelledOnMany')->with(['groep-7'], '2026-10-05', self::anything())
			->willReturn(['groep-7' => [['id' => 's-1'], ['id' => 's-0', 'lifecycle' => 'cancelled']]]);
		$reader->expects(self::never())->method('recordsOf');
		$reader->expects(self::once())->method('reportsOn')->with(['vera', 'sami'], '2026-10-05')->willReturn(['vera' => []]);

		$groups = (new FirstTodayReader(
			objectService: $this->markRows(
				sessionIds: ['s-1'],
				rows: [['id' => 'm-1', 'sessionId' => 's-1', 'learnerId' => 'vera'], ['id' => 'm-2', 'sessionId' => 's-1', 'learnerId' => 'sami']]
			),
			access: $access,
			reader: $reader,
			time: $this->createMock(originalClassName: ITimeFactory::class)
		))
			->groupsToday(context: $this->monday(), own: true, withCancelled: false, withMarks: true);

		self::assertCount(expectedCount: 1, haystack: $groups);
		self::assertSame(expected: 'Groep 7', actual: $groups[0]['cohort']['name']);
		self::assertSame(expected: ['s-1' => 2], actual: $groups[0]['records']);
		self::assertSame(expected: 1, actual: $groups[0]['reports']);
	}//end testOwnGroupsCarryLessonsMarksAndReports()

	/**
	 * Someone who may open no register gets no groups.
	 *
	 * @return void
	 */
	public function testACallerWhoMayOpenNoRegisterGetsNoGroups(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willThrowException(new RollCallException(message: 'no', status: RollCallException::FORBIDDEN));

		$reader = new FirstTodayReader(
			objectService: $this->createMock(originalClassName: ObjectService::class),
			access: $access,
			reader: $this->createMock(originalClassName: RollCallReader::class),
			time: $this->createMock(originalClassName: ITimeFactory::class)
		);

		self::assertSame(expected: [], actual: $reader->groupsToday(context: $this->monday(), own: false, withCancelled: false, withMarks: true));
	}//end testACallerWhoMayOpenNoRegisterGetsNoGroups()

	/**
	 * Rows are read in learniq's register with the caller's rights, entities as their serialisation.
	 *
	 * @return void
	 */
	public function testRowsAreReadWithTheCallersRights(): void {
		$entity = new class {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'b'];
			}
		};
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'leave-request', 'lifecycle' => 'submitted'], 'limit' => 500])
			->willReturn([['id' => 'a'], $entity, 'junk']);

		$reader = new FirstTodayReader(
			objectService: $objects,
			access: $this->createMock(originalClassName: RollCallAccess::class),
			reader: $this->createMock(originalClassName: RollCallReader::class),
			time: $this->createMock(originalClassName: ITimeFactory::class)
		);

		self::assertSame(
			expected: [['id' => 'a'], ['id' => 'b']],
			actual: $reader->rows(schema: 'leave-request', filters: ['lifecycle' => 'submitted'])
		);
	}//end testRowsAreReadWithTheCallersRights()
	/**
	 * A staff row without a name (the staff schema declares none) is named by the account's display name.
	 *
	 * @return void
	 */
	public function testAStaffRowWithoutANameTakesTheDisplayName(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturn(
			[
				['ncUserId' => 'vo-docent-07', 'qualifications' => []],
				['ncUserId' => 'zorg', 'name' => 'Anouk Visser'],
				['name' => 'no account'],
			]
		);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['vo-docent-07', 'Sander Bos']]);

		$reader = new FirstTodayReader(
			objectService: $objects,
			access: $this->createMock(originalClassName: RollCallAccess::class),
			reader: $this->createMock(originalClassName: RollCallReader::class),
			time: $this->createMock(originalClassName: ITimeFactory::class),
			users: $users
		);

		$staff = $reader->staffByUser();
		self::assertSame(expected: ['vo-docent-07', 'zorg'], actual: array_keys($staff));
		self::assertSame(expected: 'Sander Bos', actual: $staff['vo-docent-07']['name']);
		self::assertSame(expected: 'Anouk Visser', actual: $staff['zorg']['name']);
	}//end testAStaffRowWithoutANameTakesTheDisplayName()

	/**
	 * An ObjectService that answers the one attendance-record read for the given lessons with the given rows.
	 *
	 * @param list<string>                     $sessionIds The lessons the read must ask for.
	 * @param list<array<string, mixed>>       $rows       The marks it answers.
	 *
	 * @return ObjectService
	 */
	private function markRows(array $sessionIds, array $rows): ObjectService {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'attendance-record', 'sessionId' => $sessionIds], 'limit' => 1000], false, false)
			->willReturn($rows);

		return $objects;
	}//end markRows()

	/**
	 * A reader over these doubles.
	 *
	 * @param ObjectService|null  $objects The object service.
	 * @param RollCallAccess|null $access  The roll-call access.
	 * @param RollCallReader|null $reader  The roll-call reader.
	 *
	 * @return FirstTodayReader
	 */
	private function reader(?ObjectService $objects=null, ?RollCallAccess $access=null, ?RollCallReader $reader=null): FirstTodayReader {
		return new FirstTodayReader(
			objectService: ($objects ?? $this->createMock(originalClassName: ObjectService::class)),
			access: ($access ?? $this->createMock(originalClassName: RollCallAccess::class)),
			reader: ($reader ?? $this->createMock(originalClassName: RollCallReader::class)),
			time: $this->createMock(originalClassName: ITimeFactory::class)
		);
	}//end reader()

	/**
	 * An entity that serialises to a row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return object
	 */
	private function entity(array $row): object {
		return new class($row) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $row The row.
			 *
			 * @return void
			 */
			public function __construct(private readonly array $row) {
			}//end __construct()

			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}//end jsonSerialize()
		};
	}//end entity()

	/**
	 * Every group she may open: no teacher check, the cancelled lessons asked for, a uuid as id, the tallies kept.
	 *
	 * @return void
	 */
	public function testAllGroupsAskForCancelledLessonsByUuid(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willReturn([['uuid' => 'groep-7', 'learnerIds' => ['vera', 3]]]);
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->expects(self::never())->method('teachersOf');
		$reader->expects(self::once())->method('sessionsWithCancelledOnMany')
			->with(['groep-7'], '2026-10-05', self::isInstanceOf(className: DateTimeZone::class))
			->willReturn(['groep-7' => [['uuid' => 's-1'], ['id' => 's-2']]]);
		$marks = [
			'vera' => ['id' => 'm-1', 'sessionId' => 's-1', 'learnerId' => 'vera', 'status' => 'late'],
			'sami' => ['id' => 'm-2', 'sessionId' => 's-1', 'learnerId' => 'sami', 'status' => 'present'],
		];
		$reader->expects(self::never())->method('recordsOf');
		$reader->expects(self::once())->method('reportsOn')->with(['vera'], '2026-10-05')->willReturn(['vera' => ['id' => 'r-1']]);
		$objects = $this->markRows(sessionIds: ['s-1', 's-2'], rows: array_values($marks));

		$groups = $this->reader(objects: $objects, access: $access, reader: $reader)
			->groupsToday(context: $this->monday(), own: false, withCancelled: true, withMarks: true);

		self::assertCount(expectedCount: 1, haystack: $groups);
		self::assertSame(expected: ['s-1' => 2, 's-2' => 0], actual: $groups[0]['records']);
		self::assertSame(expected: ['marks' => 2, 'present' => 1, 'late' => 1, 'ill' => 0, 'absent' => 0], actual: $groups[0]['tallies']['s-1']);
		self::assertSame(expected: ['s-1' => $marks, 's-2' => []], actual: $groups[0]['marks']);
		self::assertSame(expected: ['vera' => ['id' => 'r-1']], actual: $groups[0]['reportRows']);
		self::assertSame(expected: 1, actual: $groups[0]['reports']);
	}//end testAllGroupsAskForCancelledLessonsByUuid()

	/**
	 * The lean read asks for the lessons with the cancelled ones and never reads marks or reports.
	 *
	 * @return void
	 */
	public function testSessionsTodayWithCancelledReadsOnlyTheLessons(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willReturn([['uuid' => 'groep-7'], ['id' => 'groep-8']]);
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->expects(self::once())->method('sessionsWithCancelledOnMany')
			->willReturnCallback(
				static fn (array $ids): array => array_combine(
					$ids,
					array_map(static fn (string $id): array => [['id' => 's-' . $id, 'lifecycle' => 'cancelled']], $ids)
				)
			);
		$reader->expects(self::never())->method('recordsOf');
		$reader->expects(self::never())->method('reportsOn');

		$groups = $this->reader(access: $access, reader: $reader)->sessionsTodayWithCancelled(context: $this->monday());

		self::assertSame(expected: ['groep-7' => 's-groep-7', 'groep-8' => 's-groep-8'], actual: array_combine(
			array_map(static fn (array $g): string => (string)($g['cohort']['uuid'] ?? $g['cohort']['id']), $groups),
			array_map(static fn (array $g): string => (string)$g['sessions'][0]['id'], $groups)
		));
	}//end testSessionsTodayWithCancelledReadsOnlyTheLessons()

	/**
	 * The mentor groups read lessons, marks and reports of the groups she mentors only, not of every group she may open.
	 *
	 * @return void
	 */
	public function testMentorGroupsReadOnlyTheGroupsSheMentors(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willReturn(
			[
				['id' => 'groep-7', 'mentorId' => 'anne', 'learnerIds' => ['vera']],
				['id' => 'groep-8', 'mentorId' => 'daan', 'learnerIds' => ['sami']],
				['id' => 'groep-9', 'learnerIds' => ['noor']],
			]
		);
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->expects(self::once())->method('sessionsWithCancelledOnMany')
			->with(['groep-8'], '2026-10-05', self::isInstanceOf(className: DateTimeZone::class))
			->willReturn(['groep-8' => [['id' => 's-1', 'lifecycle' => 'cancelled']]]);
		$reader->expects(self::once())->method('reportsOn')->with(['sami'], '2026-10-05')->willReturn([]);

		$objects = $this->markRows(sessionIds: ['s-1'], rows: []);
		$groups  = $this->reader(objects: $objects, access: $access, reader: $reader)->mentorGroupsToday(context: $this->monday());

		self::assertSame(expected: ['groep-8'], actual: array_map(static fn (array $group): string => $group['cohort']['id'], $groups));
		self::assertCount(expectedCount: 1, haystack: $groups[0]['sessions']);
	}//end testMentorGroupsReadOnlyTheGroupsSheMentors()

	/**
	 * The reports of every group come from one read over all their pupils, and each group keeps its own pupils' reports.
	 *
	 * @return void
	 */
	public function testEveryGroupsReportsComeFromOneRead(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willReturn(
			[
				['id' => 'groep-7', 'learnerIds' => ['vera', 'sami']],
				['id' => 'groep-8', 'learnerIds' => ['sami', 'noor']],
				['id' => 'groep-9'],
			]
		);
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->method('sessionsWithCancelledOnMany')->willReturn([]);
		$reader->expects(self::once())->method('reportsOn')->with(['vera', 'sami', 'noor'], '2026-10-05')
			->willReturn(['noor' => ['id' => 'r-2'], 'vera' => ['id' => 'r-1']]);

		$groups = $this->reader(access: $access, reader: $reader)->groupsToday(context: $this->monday(), own: false, withCancelled: false, withMarks: true);

		self::assertSame(expected: ['vera' => ['id' => 'r-1']], actual: $groups[0]['reportRows']);
		self::assertSame(expected: ['noor' => ['id' => 'r-2']], actual: $groups[1]['reportRows']);
		self::assertSame(expected: [[], [], []], actual: array_column($groups, 'sessions'));
		self::assertSame(expected: [1, 1, 0], actual: array_column($groups, 'reports'));
	}//end testEveryGroupsReportsComeFromOneRead()

	/**
	 * The dropped groups keep only their cancelled lessons and carry their subject teachers; a group without one is left out.
	 *
	 * @return void
	 */
	public function testDroppedGroupsKeepOnlyTheCancelledLessons(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willReturn([['id' => 'groep-7'], ['uuid' => 'groep-8']]);
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->expects(self::once())->method('sessionsWithCancelledOnMany')
			->with(['groep-7', 'groep-8'], '2026-10-05', self::isInstanceOf(className: DateTimeZone::class))
			->willReturn(
				[
					'groep-7' => [['id' => 's-1', 'lifecycle' => 'planned'], ['id' => 's-2', 'lifecycle' => 'cancelled']],
					'groep-8' => [['id' => 's-3', 'lifecycle' => 'planned']],
				]
			);
		$reader->method('recordsOf')->willReturn([]);
		$reader->method('reportsOn')->willReturn([]);
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'subjectteacherassignment', 'cohortId' => ['groep-7']], 'limit' => 500])
			->willReturn([['cohortId' => 'groep-7', 'courseId' => 'c-1', 'teacherId' => 'anne']]);

		$groups = $this->reader(objects: $objects, access: $access, reader: $reader)->droppedGroupsToday(context: $this->monday());

		self::assertCount(expectedCount: 1, haystack: $groups);
		self::assertSame(expected: [['id' => 's-2', 'lifecycle' => 'cancelled']], actual: $groups[0]['sessions']);
		self::assertSame(expected: ['c-1' => ['anne']], actual: $groups[0]['subjectTeachers']);
		self::assertSame(expected: ['id' => 'groep-7'], actual: $groups[0]['cohort']);
	}//end testDroppedGroupsKeepOnlyTheCancelledLessons()

	/**
	 * A dropped group is found without reading any lesson's marks or any report: only the lessons are read.
	 *
	 * @return void
	 */
	public function testDroppedGroupsReadNoMarksAndNoReports(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willReturn([['id' => 'groep-7', 'learnerIds' => ['vera']]]);
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->method('sessionsWithCancelledOnMany')->willReturn(['groep-7' => [['id' => 's-2', 'lifecycle' => 'cancelled']]]);
		$reader->expects(self::never())->method('recordsOf');
		$reader->expects(self::never())->method('reportsOn');
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturn([]);

		$groups = $this->reader(objects: $objects, access: $access, reader: $reader)->droppedGroupsToday(context: $this->monday());

		self::assertSame(expected: [['id' => 's-2', 'lifecycle' => 'cancelled']], actual: $groups[0]['sessions']);
		self::assertSame(expected: [], actual: $groups[0]['marks']);
	}//end testDroppedGroupsReadNoMarksAndNoReports()

	/**
	 * A dropped group known by its uuid reads its subject teachers by that uuid.
	 *
	 * @return void
	 */
	public function testADroppedGroupByUuidReadsItsTeachersByUuid(): void {
		$access = $this->createMock(originalClassName: RollCallAccess::class);
		$access->method('cohortsFor')->willReturn([['uuid' => 'groep-8']]);
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->method('sessionsWithCancelledOnMany')->willReturnCallback(
			static fn (array $cohortIds): array => array_fill_keys($cohortIds, [['id' => 's-3', 'lifecycle' => 'cancelled']])
		);
		$reader->method('recordsOf')->willReturn([]);
		$reader->method('reportsOn')->willReturn([]);
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'subjectteacherassignment', 'cohortId' => ['groep-8']], 'limit' => 500])
			->willReturn([]);

		$groups = $this->reader(objects: $objects, access: $access, reader: $reader)->droppedGroupsToday(context: $this->monday());

		self::assertSame(expected: [], actual: $groups[0]['subjectTeachers']);
	}//end testADroppedGroupByUuidReadsItsTeachersByUuid()

	/**
	 * Subject teachers per course, only from assignments of that group with a course and a teacher.
	 *
	 * @return void
	 */
	public function testSubjectTeachersArePerCourseOfThatGroup(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturn(
			[
				['cohortId' => 'groep-7', 'courseId' => 'c-1', 'teacherId' => 'anne'],
				$this->entity(row: ['cohortId' => 'groep-7', 'courseId' => 'c-1', 'teacherId' => 'daan']),
				['cohortId' => 'groep-7', 'courseId' => 'c-2', 'teacherId' => 'piet'],
				['cohortId' => 'groep-8', 'courseId' => 'c-3', 'teacherId' => 'kees'],
				['cohortId' => 'groep-7', 'courseId' => '', 'teacherId' => 'joop'],
				['cohortId' => 'groep-7', 'courseId' => 'c-4'],
			]
		);

		self::assertSame(
			expected: ['c-1' => ['anne', 'daan'], 'c-2' => ['piet']],
			actual: $this->reader(objects: $objects)->subjectTeachersOf(cohortId: 'groep-7')
		);
	}//end testSubjectTeachersArePerCourseOfThatGroup()

	/**
	 * Several groups' teachers come from one chunked read, keyed by group, skipping rows of other groups.
	 *
	 * @return void
	 */
	public function testSubjectTeachersOfGroupsReadsOnceAndKeysByGroup(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')->with(
			self::callback(static fn (array $config): bool => ($config['filters']['cohortId'] ?? null) === ['groep-7', 'groep-8'])
		)->willReturn(
			[
				['cohortId' => 'groep-7', 'courseId' => 'c-1', 'teacherId' => 'anne'],
				['cohortId' => 'groep-8', 'courseId' => 'c-3', 'teacherId' => 'kees'],
				['cohortId' => 'groep-9', 'courseId' => 'c-4', 'teacherId' => 'joop'],
				['cohortId' => 'groep-7', 'courseId' => '', 'teacherId' => 'piet'],
			]
		);

		self::assertSame(
			expected: ['groep-7' => ['c-1' => ['anne']], 'groep-8' => ['c-3' => ['kees']]],
			actual: $this->reader(objects: $objects)->subjectTeachersOfGroups(cohortIds: ['groep-7', '', 'groep-8', 'groep-7'])
		);
	}//end testSubjectTeachersOfGroupsReadsOnceAndKeysByGroup()

	/**
	 * Profiles and unexcused marks are the roll-call reader's.
	 *
	 * @return void
	 */
	public function testProfilesAndUnexcusedMarksComeFromTheRollCall(): void {
		$reader = $this->createMock(originalClassName: RollCallReader::class);
		$reader->expects(self::once())->method('profilesOf')->with(['vera'])->willReturn(['vera' => ['fullName' => 'Vera']]);
		$reader->expects(self::once())->method('unexcusedOf')->with(['sami'])->willReturn([['learnerId' => 'sami']]);
		$today = $this->reader(reader: $reader);

		self::assertSame(expected: ['vera' => ['fullName' => 'Vera']], actual: $today->profilesOf(learnerIds: ['vera']));
		self::assertSame(expected: [['learnerId' => 'sami']], actual: $today->unexcusedOf(learnerIds: ['sami']));
	}//end testProfilesAndUnexcusedMarksComeFromTheRollCall()

	/**
	 * No pupils: no signal sources, and nothing read.
	 *
	 * @return void
	 */
	public function testNoPupilsHaveNoSignalSources(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::never())->method('findAll');

		self::assertSame(
			expected: ['flags' => [], 'finalGrades' => [], 'reports' => [], 'notes' => [], 'supportRequests' => []],
			actual: (new FirstTodaySignalSources(reader: $this->reader(objects: $objects)))->signalSources(learnerIds: [])
		);
	}//end testNoPupilsHaveNoSignalSources()

	/**
	 * The signal sources are read per schema for these pupils, the final grades only current ones.
	 *
	 * @return void
	 */
	public function testSignalSourcesAreReadForThePupils(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$asked   = [];
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$asked): array {
				$filters = $config['filters'];
				$asked[] = $filters;
				return [['schema' => $filters['schema']]];
			}
		);

		$sources = (new FirstTodaySignalSources(reader: $this->reader(objects: $objects)))->signalSources(learnerIds: ['vera', 'sami']);

		$mine = ['register' => 'learniq'];
		self::assertSame(
			expected: [
				$mine + ['schema' => 'attendance-flag', 'learnerId' => ['vera', 'sami']],
				$mine + ['schema' => 'final-grade', 'learnerId' => ['vera', 'sami'], 'current' => true],
				$mine + ['schema' => 'excuse-request', 'learnerId' => ['vera', 'sami']],
				$mine + ['schema' => 'dossier-note', 'learnerId' => ['vera', 'sami']],
				$mine + ['schema' => 'support-request', 'learnerId' => ['vera', 'sami']],
			],
			actual: $asked
		);
		self::assertSame(
			expected: [
				'flags' => [['schema' => 'attendance-flag']],
				'finalGrades' => [['schema' => 'final-grade']],
				'reports' => [['schema' => 'excuse-request']],
				'notes' => [['schema' => 'dossier-note']],
				'supportRequests' => [['schema' => 'support-request']],
			],
			actual: $sources
		);
	}//end testSignalSourcesAreReadForThePupils()

	/**
	 * Without a user manager a staff row without a name keeps none.
	 *
	 * @return void
	 */
	public function testAStaffRowWithoutANameAndNoUserManagerKeepsNoName(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturn([['ncUserId' => 'anne']]);

		self::assertSame(expected: ['anne' => ['ncUserId' => 'anne']], actual: $this->reader(objects: $objects)->staffByUser());
	}//end testAStaffRowWithoutANameAndNoUserManagerKeepsNoName()

	/**
	 * No profile ids: nothing read.
	 *
	 * @return void
	 */
	public function testPupilNamesOfNoIdsReadsNothing(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::never())->method('findAll');
		$today = new FirstTodayPupilNames(objectService: $objects);

		self::assertSame(expected: [], actual: $today->pupilNamesOf(ids: ['', 7]));
		self::assertSame(expected: [], actual: $today->pupilNamesByUser(userIds: ['', null]));
	}//end testPupilNamesOfNoIdsReadsNothing()

	/**
	 * The pupils' names by profile id are read without rights, for those ids only, and carry only four fields.
	 *
	 * @return void
	 */
	public function testPupilNamesOfReadsOnlyTheNamesOfThoseProfiles(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(
				['filters' => ['register' => 'learniq', 'schema' => 'learner-profile'], 'ids' => ['p-1', 'p-2', 'p-3'], 'limit' => 3],
				false
			)
			->willReturn(
				[
					['id' => 'p-1', 'fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b', 'address' => 'Kade 1'],
					$this->entity(row: ['uuid' => 'p-2', 'fullName' => 'Sami Amrani']),
					['@self' => ['id' => 'p-3'], 'givenName' => 'Noor'],
					['id' => 'p-9', 'fullName' => 'Not asked'],
					['fullName' => 'No id'],
					'junk',
				]
			);

		self::assertSame(
			expected: [
				'p-1' => ['fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b'],
				'p-2' => ['fullName' => 'Sami Amrani', 'givenName' => '', 'familyName' => '', 'groupLabel' => ''],
				'p-3' => ['fullName' => '', 'givenName' => 'Noor', 'familyName' => '', 'groupLabel' => ''],
			],
			actual: (new FirstTodayPupilNames(objectService: $objects))->pupilNamesOf(ids: ['p-1', 'p-2', 'p-1', '', 'p-3'])
		);
	}//end testPupilNamesOfReadsOnlyTheNamesOfThoseProfiles()

	/**
	 * The pupils' names by user id are read without rights, the first profile per user, and carry only four fields.
	 *
	 * @return void
	 */
	public function testPupilNamesByUserReadsOnlyTheNamesOfThoseUsers(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(
				['filters' => ['register' => 'learniq', 'schema' => 'learner-profile', 'ncUserId' => ['vera', 'sami']], 'limit' => 2],
				false
			)
			->willReturn(
				[
					['ncUserId' => 'vera', 'fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b', 'medical' => 'x'],
					['ncUserId' => 'vera', 'fullName' => 'Second profile'],
					$this->entity(row: ['ncUserId' => 'sami', 'givenName' => 'Sami']),
					['ncUserId' => 'lotte', 'fullName' => 'Not asked'],
					['fullName' => 'No user'],
					'junk',
				]
			);

		self::assertSame(
			expected: [
				'vera' => ['fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b'],
				'sami' => ['fullName' => '', 'givenName' => 'Sami', 'familyName' => '', 'groupLabel' => ''],
			],
			actual: (new FirstTodayPupilNames(objectService: $objects))->pupilNamesByUser(userIds: ['vera', 'sami', 'vera', ''])
		);
	}//end testPupilNamesByUserReadsOnlyTheNamesOfThoseUsers()
}//end class
