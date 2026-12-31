<?php

/**
 * Tests for RollCallReader's saved marks and absence reports.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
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
 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\RollCallReader;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use DateTimeZone;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins which stored rows the roll call reads back, over a store that ignores the filters.
 */
#[CoversClass(RollCallReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Attendance\AbsenceReportsOnDay::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Attendance\RollCallPagedRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Attendance\RollCallDayLessons::class)]
class RollCallReaderTest extends TestCase {

	/**
	 * The queries the reader sent, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $queries = [];

	/**
	 * A reader whose store answers every query with the given rows.
	 *
	 * @param array<int, mixed> $rows The rows.
	 *
	 * @return RollCallReader
	 */
	private function reader(array $rows): RollCallReader {
		$this->queries = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use ($rows): array {
				$this->queries[] = [$config, $_rbac, $_multitenancy];
				return $rows;
			}
		);

		return new RollCallReader(objectService: $objectService);
	}//end reader()

	/**
	 * The marks of the lesson asked for, by pupil, the last one winning; rows
	 * of another lesson or without a pupil are skipped, and entities and rows
	 * without an id are read as rows with one.
	 *
	 * @return void
	 */
	public function testTheMarksOfOneLessonByPupil(): void {
		$reader = $this->reader(
			[
				['id' => 'r1', 'sessionId' => 's-1', 'learnerId' => 'ann', 'status' => 'present'],
				['id' => 'r2', 'sessionId' => 's-2', 'learnerId' => 'bob', 'status' => 'late'],
				['id' => 'r3', 'sessionId' => 's-1', 'learnerId' => '', 'status' => 'late'],
				OrEntityFactory::make(['id' => 'r4', 'sessionId' => 's-1', 'learnerId' => 'cas', 'status' => 'late'], 'attendance-record'),
				['id' => 'r5', 'sessionId' => 's-1', 'learnerId' => 'ann', 'status' => 'absent-excused'],
				'not a row',
			]
		);

		$records = $reader->recordsOf(sessionId: 's-1');

		self::assertSame(['ann', 'cas'], array_keys($records));
		self::assertSame(['r5', 'absent-excused'], [$records['ann']['id'], $records['ann']['status']]);
		self::assertSame('r4', $records['cas']['id']);
		self::assertSame(
			[[['filters' => ['register' => 'learniq', 'schema' => 'attendance-record', 'sessionId' => 's-1'], 'limit' => 1000], false, false]],
			$this->queries
		);
		self::assertSame([], $reader->recordsOf(sessionId: null));
		self::assertCount(1, $this->queries);
	}//end testTheMarksOfOneLessonByPupil()

	/**
	 * The report of each pupil asked for that covers the day: an approved one
	 * wins over an open one, whatever comes first; reports outside the day,
	 * of other pupils or in another state are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-a-parents-approved-sick-report-shows-up
	 */
	public function testTheReportsThatCoverTheDay(): void {
		$reader = $this->reader(
			[
				['id' => 'e1', 'learnerId' => 'ann', 'dateFrom' => '2026-10-01', 'dateTo' => '2026-10-03', 'lifecycle' => 'submitted'],
				['id' => 'e2', 'learnerId' => 'ann', 'dateFrom' => '2026-10-02T00:00:00Z', 'dateTo' => '2026-10-02T23:59:59Z', 'lifecycle' => 'approved'],
				['id' => 'e3', 'learnerId' => 'ann', 'dateFrom' => '2026-10-01', 'dateTo' => '2026-10-05', 'lifecycle' => 'submitted'],
				['id' => 'e4', 'learnerId' => 'bob', 'dateFrom' => '2026-10-03', 'dateTo' => '2026-10-04', 'lifecycle' => 'approved'],
				['id' => 'e5', 'learnerId' => 'bob', 'dateFrom' => '2026-10-01', 'dateTo' => '2026-10-02', 'lifecycle' => 'rejected'],
				['id' => 'e6', 'learnerId' => 'bob', 'dateFrom' => '2026-10-01', 'dateTo' => '2026-10-02', 'lifecycle' => 'submitted'],
				['id' => 'e7', 'learnerId' => 'bob', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'lifecycle' => 'submitted'],
				['id' => 'e8', 'learnerId' => 'cas', 'dateFrom' => '2026-10-01', 'dateTo' => '2026-10-09', 'lifecycle' => 'approved'],
				['id' => 'e9', 'learnerId' => 'dirk', 'dateFrom' => '', 'dateTo' => '2026-10-09', 'lifecycle' => 'approved'],
			]
		);

		$reports = $reader->reportsOn(learnerIds: ['ann', 'bob', 'dirk'], date: '2026-10-02');

		self::assertSame(['ann' => 'e2', 'bob' => 'e7'], array_map(static fn (array $row): string => $row['id'], $reports));
		self::assertSame(
			[[['filters' => ['register' => 'learniq', 'schema' => 'excuse-request', 'learnerId' => ['ann', 'bob', 'dirk'], 'lifecycle' => ['approved', 'submitted']], 'limit' => 1000], false, false]],
			$this->queries
		);
		self::assertSame([], $reader->reportsOn(learnerIds: [], date: '2026-10-02'));
		self::assertCount(1, $this->queries);
	}//end testTheReportsThatCoverTheDay()

	/**
	 * Allowed leave of the pupils asked for, matched through their profiles, reads as an
	 * approved report of the day; an approved report of the same pupil wins over it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-leave-requests-decided-by-the-school/tasks.md
	 */
	public function testAllowedLeaveReadsAsAnApprovedReport(): void {
		$this->queries = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->queries[] = [$config['filters'], $_rbac];
				return match ($config['filters']['schema']) {
					'learner-profile' => [['id' => 'p-ann', 'ncUserId' => 'ann'], ['id' => 'p-bob', 'ncUserId' => 'bob']],
					'leave-request' => [
						['id' => 'l1', 'learnerRef' => 'p-ann', 'dateFrom' => '2026-10-01', 'dateTo' => '2026-10-02', 'kind' => 'funeral', 'reason' => 'Uitvaart', 'lifecycle' => 'allowed'],
						['id' => 'l2', 'learnerRef' => 'p-bob', 'dateFrom' => '2026-10-05', 'dateTo' => '2026-10-06', 'kind' => 'wedding', 'reason' => 'Later', 'lifecycle' => 'allowed'],
						['id' => 'l3', 'learnerRef' => 'p-bob', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'kind' => 'wedding', 'reason' => 'Open', 'lifecycle' => 'submitted'],
						['id' => 'l4', 'learnerRef' => 'p-other', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'kind' => 'other', 'reason' => 'Niet van ons', 'lifecycle' => 'allowed'],
					],
					default => [],
				};
			}
		);
		$reader = new RollCallReader(objectService: $objectService);

		$leave = $reader->allowedLeaveOn(learnerIds: ['ann', 'bob'], date: '2026-10-02');

		self::assertSame(
			['ann' => ['id' => 'l1', 'learnerId' => 'ann', 'lifecycle' => 'approved', 'reasonKind' => 'bereavement', 'reason' => 'Uitvaart', 'dateFrom' => '2026-10-01', 'dateTo' => '2026-10-02', 'leaveRequestId' => 'l1']],
			$leave
		);
		self::assertSame(['register' => 'learniq', 'schema' => 'leave-request', 'learnerRef' => ['p-ann', 'p-bob'], 'lifecycle' => 'allowed'], $this->queries[1][0]);
		self::assertFalse($this->queries[1][1]);
		self::assertSame([], $reader->allowedLeaveOn(learnerIds: [], date: '2026-10-02'));

		$approved = ['ann' => ['id' => 'e1', 'lifecycle' => 'approved'], 'bob' => ['id' => 'e2', 'lifecycle' => 'submitted']];
		$merged = $reader->withLeave(reports: $approved, leave: ['ann' => ['id' => 'l1'], 'bob' => ['id' => 'l9'], 'cas' => ['id' => 'l8']]);
		self::assertSame(['ann' => 'e1', 'bob' => 'l9', 'cas' => 'l8'], array_map(static fn (array $row): string => $row['id'], $merged));
	}//end testAllowedLeaveReadsAsAnApprovedReport()

	/**
	 * The current groups, by name in natural order, without completed or
	 * archived ones; a row without an id gets its uuid as id.
	 *
	 * @return void
	 */
	public function testCurrentCohortsByNaturalName(): void {
		$reader = $this->reader(
			rows: [
				['id' => 'c10', 'name' => 'Klas 10'],
				['uuid' => 'c2', 'name' => 'klas 2', 'lifecycle' => 'active'],
				['id' => 'c3', 'name' => 'Klas 3', 'lifecycle' => 'completed'],
				['id' => 'c4', 'name' => 'Klas 4', 'lifecycle' => 'archived'],
				['id' => 'c0'],
			]
		);

		self::assertSame(
			expected: ['c0', 'c2', 'c10'],
			actual: array_column($reader->currentCohorts(), 'id')
		);
		self::assertSame(
			expected: [[['filters' => ['register' => 'learniq', 'schema' => 'cohort'], 'limit' => 500], false, false]],
			actual: $this->queries
		);
	}//end testCurrentCohortsByNaturalName()

	/**
	 * A group's teachers are its teacher ids then its assignments' teachers, non-empty strings only.
	 *
	 * @return void
	 */
	public function testTeachersOfAGroup(): void {
		$cohort = [
			'teacherIds' => ['eva', '', 7],
			'teacherAssignments' => [['teacherId' => 'pieter'], ['courseId' => 'nl'], 'sander', ['teacherId' => null]],
		];

		self::assertSame(expected: ['eva', 'pieter'], actual: $this->reader(rows: [])->teachersOf(cohort: $cohort));
		self::assertSame(expected: [], actual: $this->reader(rows: [])->teachersOf(cohort: []));
	}//end testTeachersOfAGroup()

	/**
	 * The lessons of a group on a local day, by start, cancelled ones only when asked.
	 *
	 * @return void
	 */
	public function testSessionsOnALocalDay(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$reader = $this->reader(
			rows: [
				['id' => 's2', 'cohortId' => 'g1', 'startsAt' => '2026-10-05T08:00:00Z'],
				['id' => 's1', 'cohortId' => 'g1', 'startsAt' => '2026-10-04T22:30:00Z'],
				['id' => 'sx', 'cohortId' => 'g1', 'startsAt' => '2026-10-05T09:00:00Z', 'lifecycle' => 'cancelled'],
				['id' => 'late', 'cohortId' => 'g1', 'startsAt' => '2026-10-05T22:30:00Z'],
				['id' => 'other', 'cohortId' => 'g2', 'startsAt' => '2026-10-05T08:00:00Z'],
				['id' => 'nostart', 'cohortId' => 'g1'],
				['id' => 'baddate', 'cohortId' => 'g1', 'startsAt' => '2026-10-05'],
			]
		);

		self::assertSame(expected: ['s1', 's2'], actual: array_column($reader->sessionsOn(cohortId: 'g1', date: '2026-10-05', zone: $zone), 'id'));
		self::assertSame(
			expected: [
				'filters' => [
					'register' => 'learniq',
					'schema' => 'session',
					'cohortId' => 'g1',
					'startsAt' => ['gte' => '2026-10-04T00:00:00+02:00', 'lte' => '2026-10-07T00:00:00+02:00'],
				],
				'limit' => 1000,
			],
			actual: $this->queries[0][0]
		);
		self::assertSame(
			expected: ['s1', 's2', 'sx'],
			actual: array_column($reader->sessionsWithCancelledOnMany(cohortIds: ['g1'], date: '2026-10-05', zone: $zone)['g1'], 'id')
		);
	}//end testSessionsOnALocalDay()

	/**
	 * Several groups' lessons of a local day come from one read: each group gets what a read of its own gives,
	 * a group without lessons gets an empty list, and no group means no read.
	 *
	 * @return void
	 */
	public function testSessionsOfManyGroupsInOneRead(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$reader = $this->reader(
			rows: [
				['id' => 's2', 'cohortId' => 'g1', 'startsAt' => '2026-10-05T08:00:00Z'],
				['id' => 't1', 'cohortId' => 'g2', 'startsAt' => '2026-10-05T07:00:00Z', 'lifecycle' => 'cancelled'],
				['id' => 's1', 'cohortId' => 'g1', 'startsAt' => '2026-10-04T22:30:00Z'],
				['id' => 'late', 'cohortId' => 'g1', 'startsAt' => '2026-10-05T22:30:00Z'],
				['id' => 'other', 'cohortId' => 'g9', 'startsAt' => '2026-10-05T08:00:00Z'],
			]
		);

		$byGroup = $reader->sessionsWithCancelledOnMany(cohortIds: ['g1', 'g2', 'g3', 'g1'], date: '2026-10-05', zone: $zone);

		self::assertSame(expected: ['g1', 'g2', 'g3'], actual: array_keys($byGroup));
		self::assertSame(expected: ['s1', 's2'], actual: array_column($byGroup['g1'], 'id'));
		self::assertSame(expected: ['t1'], actual: array_column($byGroup['g2'], 'id'));
		self::assertSame(expected: [], actual: $byGroup['g3']);
		self::assertSame(
			expected: [
				[
					[
						'filters' => [
							'register' => 'learniq',
							'schema' => 'session',
							'cohortId' => ['g1', 'g2', 'g3'],
							'startsAt' => ['gte' => '2026-10-04T00:00:00+02:00', 'lte' => '2026-10-07T00:00:00+02:00'],
						],
						'limit' => 1000,
					],
					false,
					false,
				],
			],
			actual: $this->queries
		);
		self::assertSame(expected: [], actual: $reader->sessionsWithCancelledOnMany(cohortIds: [], date: '2026-10-05', zone: $zone));
		self::assertCount(expectedCount: 1, haystack: $this->queries);
	}//end testSessionsOfManyGroupsInOneRead()

	/**
	 * A report read pages past the row cap and asks at most 200 pupils per query, so a school's worth of pupils
	 * loses no report: a full first page brings a second one at the next offset.
	 *
	 * @return void
	 */
	public function testReportsArePagedAndChunked(): void {
		$queries = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config = []) use (&$queries): array {
				$queries[] = $config;
				$pupils = $config['filters']['learnerId'];
				if (in_array('p0', $pupils, true) === true && isset($config['offset']) === false) {
					// A full page of open reports of other days, then the one that covers the day on the next page.
					return array_fill(0, 1000, ['learnerId' => 'p0', 'dateFrom' => '2026-09-01', 'dateTo' => '2026-09-02', 'lifecycle' => 'submitted']);
				}

				if (in_array('p0', $pupils, true) === true) {
					return [['id' => 'late-page', 'learnerId' => 'p1', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'lifecycle' => 'approved']];
				}

				return [['id' => 'chunk-2', 'learnerId' => 'p250', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'lifecycle' => 'approved']];
			}
		);
		$pupils = array_map(static fn (int $n): string => 'p' . $n, range(0, 299));

		$reports = (new RollCallReader(objectService: $objectService))->reportsOn(learnerIds: $pupils, date: '2026-10-02');

		self::assertSame(expected: ['p1' => 'late-page', 'p250' => 'chunk-2'], actual: array_map(static fn (array $row): string => $row['id'], $reports));
		self::assertSame(expected: [null, 1000, null], actual: array_map(static fn (array $config): ?int => ($config['offset'] ?? null), $queries));
		self::assertSame(expected: [200, 200, 100], actual: array_map(static fn (array $config): int => count($config['filters']['learnerId']), $queries));
	}//end testReportsArePagedAndChunked()

	/**
	 * The unexcused absences of the pupils asked for; none asked, no query.
	 *
	 * @return void
	 */
	public function testUnexcusedOf(): void {
		$reader = $this->reader(rows: [['id' => 'r1', 'status' => 'absent-unexcused']]);

		self::assertSame(expected: [], actual: $reader->unexcusedOf(learnerIds: []));
		self::assertSame(expected: [], actual: $this->queries);
		self::assertSame(expected: [['id' => 'r1', 'status' => 'absent-unexcused']], actual: $reader->unexcusedOf(learnerIds: [3 => 'ann', 5 => 'bob']));
		self::assertSame(
			expected: [
				'filters' => ['register' => 'learniq', 'schema' => 'attendance-record', 'status' => 'absent-unexcused', 'learnerId' => ['ann', 'bob']],
				'limit' => 1000,
			],
			actual: $this->queries[0][0]
		);
	}//end testUnexcusedOf()

	/**
	 * The first profile of each pupil asked for; none asked, no query.
	 *
	 * @return void
	 */
	public function testProfilesOf(): void {
		$reader = $this->reader(
			rows: [
				['id' => 'p1', 'ncUserId' => 'ann'],
				['id' => 'p2', 'ncUserId' => 'ann'],
				['id' => 'p3', 'ncUserId' => 'zoe'],
				['id' => 'p4'],
			]
		);

		self::assertSame(expected: [], actual: $reader->profilesOf(learnerIds: []));
		self::assertSame(expected: [], actual: $this->queries);
		self::assertSame(expected: ['ann' => ['id' => 'p1', 'ncUserId' => 'ann']], actual: $reader->profilesOf(learnerIds: ['ann', 'bob']));
	}//end testProfilesOf()

	/**
	 * Leave kinds map onto report reasons; pupils without a profile id have no leave and no leave query.
	 *
	 * @return void
	 */
	public function testLeaveKindsAndPupilsWithoutProfile(): void {
		$objectService = $this->createMock(type: ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config = []): array => match ($config['filters']['schema']) {
				'learner-profile' => [
					['id' => 'p-a', 'ncUserId' => 'a'],
					['id' => 'p-b', 'ncUserId' => 'b'],
					['id' => 'p-c', 'ncUserId' => 'c'],
					['id' => 'p-d', 'ncUserId' => 'd'],
				],
				'leave-request' => [
					['id' => 'l1', 'learnerRef' => 'p-a', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'kind' => 'wedding', 'lifecycle' => 'allowed'],
					['id' => 'l0', 'learnerRef' => 'p-a', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'kind' => 'funeral', 'lifecycle' => 'allowed'],
					['id' => 'l2', 'learnerRef' => 'p-b', 'dateFrom' => '2026-10-01', 'dateTo' => '2026-10-03',
						'kind' => 'family-circumstance', 'lifecycle' => 'allowed'],
					['id' => 'l3', 'learnerRef' => 'p-c', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02',
						'kind' => 'religious-observance', 'lifecycle' => 'allowed'],
					['id' => 'l4', 'learnerRef' => 'p-d', 'dateFrom' => '2026-10-02', 'dateTo' => '', 'kind' => 'holiday', 'lifecycle' => 'allowed'],
				],
				default => [],
			}
		);
		$reader = new RollCallReader(objectService: $objectService);

		$leave = $reader->allowedLeaveOn(learnerIds: ['a', 'b', 'c', 'd'], date: '2026-10-02');
		self::assertSame(
			expected: ['a' => 'family-circumstance', 'b' => 'family-circumstance', 'c' => 'religious-observance'],
			actual: array_column($leave, 'reasonKind', 'learnerId')
		);
		self::assertSame(expected: ['l1', 'l2', 'l3'], actual: array_column($leave, 'id'));

		$other = $this->createMock(type: ObjectService::class);
		$other->expects($this->once())->method('findAll')->willReturn([['ncUserId' => 'a'], 'not a row']);
		self::assertSame(expected: [], actual: (new RollCallReader(objectService: $other))->allowedLeaveOn(learnerIds: ['a'], date: '2026-10-02'));

		$kinds = $this->createMock(type: ObjectService::class);
		$kinds->method('findAll')->willReturnCallback(
			static fn (array $config = []): array => match ($config['filters']['schema']) {
				'learner-profile' => [['id' => 'p-a', 'ncUserId' => 'a']],
				default => [['learnerRef' => 'p-a', 'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'kind' => 'holiday', 'lifecycle' => 'allowed']],
			}
		);
		self::assertSame(
			expected: [
				'a' => [
					'id' => '', 'learnerId' => 'a', 'lifecycle' => 'approved', 'reasonKind' => 'other', 'reason' => '',
					'dateFrom' => '2026-10-02', 'dateTo' => '2026-10-02', 'leaveRequestId' => '',
				],
			],
			actual: (new RollCallReader(objectService: $kinds))->allowedLeaveOn(learnerIds: ['a'], date: '2026-10-02')
		);
	}//end testLeaveKindsAndPupilsWithoutProfile()

	/**
	 * An illness without an end date covers every day from its start.
	 *
	 * @return void
	 */
	public function testAnOpenEndedIllnessCoversLaterDays(): void {
		$reader = $this->reader(
			rows: [
				['id' => 'e1', 'learnerId' => 'ann', 'dateFrom' => '2026-10-01', 'reasonKind' => 'illness', 'lifecycle' => 'submitted'],
				['id' => 'e2', 'learnerId' => 'bob', 'dateFrom' => '2026-10-01', 'reasonKind' => 'medical-appointment', 'lifecycle' => 'approved'],
				['id' => 'e3', 'learnerId' => 'cas', 'dateFrom' => '2026-10-03', 'reasonKind' => 'illness', 'lifecycle' => 'approved'],
			]
		);

		self::assertSame(expected: ['ann', 'cas'], actual: array_keys($reader->reportsOn(learnerIds: ['ann', 'bob', 'cas'], date: '2026-12-24')));
		self::assertSame(expected: [], actual: $reader->reportsOn(learnerIds: ['cas'], date: '2026-10-02'));
	}//end testAnOpenEndedIllnessCoversLaterDays()
}//end class
