<?php

/**
 * Tests for LocalSessionTimetableSource.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Timetabling\Source
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-the-api-follows-the-same-line
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Timetabling\Source;

use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Timetabling\Source\LocalSessionTimetableSource;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * Session is staff-only in the object API, so the timetable endpoints read it
 * without the caller's RBAC, per cohort and never beyond the asked cohort.
 */
class LocalSessionTimetableSourceTest extends TestCase {

	/**
	 * Every read skips the caller's RBAC and stays inside the asked cohort or cover.
	 *
	 * @return void
	 */
	public function testReadsWithoutCallerRbacInsideTheAskedScope(): void {
		$calls = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config, bool $_rbac = true) use (&$calls): array {
				$calls[] = $_rbac;
				return OrEntityFactory::makeMany(
					[
						['id' => 's-1', 'cohortId' => 'c-1', 'substituteTeacherId' => 'eva'],
						['id' => 's-2', 'cohortId' => 'c-2', 'substituteTeacherId' => 'jan'],
					],
					'session'
				);
			}
		);
		$source = new LocalSessionTimetableSource($objects);

		self::assertSame(['s-1'], array_column($source->sessionsForCohorts(cohortIds: ['c-1'], from: null, to: null), 'id'));
		self::assertSame(['s-1'], array_column($source->sessionsForTeacher(userId: 'eva', from: null, to: null), 'id'));
		self::assertSame([false, false], $calls);
	}//end testReadsWithoutCallerRbacInsideTheAskedScope()

	/**
	 * Per asked course, in the asked order: one read for all courses, only the
	 * sessions that hold an asked course are kept, each marked with this
	 * source; an empty or repeated id is skipped.
	 *
	 * @return void
	 */
	public function testKeepsOnlyTheAskedCoursesSessionsInAskedOrder(): void {
		$asked = [];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$asked): array {
				$asked[] = $config['filters']['courseId'];
				return OrEntityFactory::makeMany(
					[
						['id' => 'a-k-1', 'courseId' => 'k-1'],
						['id' => 'other', 'courseId' => 'k-9'],
						['id' => 'a-k-2', 'courseId' => 'k-2'],
					],
					'session'
				);
			}
		);
		$source = new LocalSessionTimetableSource(objectService: $objects);

		$rows = $source->sessionsForCourses(courseIds: ['k-2', '', 'k-1', 'k-2'], from: null, to: null);

		self::assertSame(expected: [['k-2', 'k-1']], actual: $asked);
		self::assertSame(expected: ['a-k-2', 'a-k-1'], actual: array_column($rows, 'id'));
		self::assertSame(
			expected: [LocalSessionTimetableSource::NAME, LocalSessionTimetableSource::NAME],
			actual: array_column($rows, 'source')
		);
	}//end testKeepsOnlyTheAskedCoursesSessionsInAskedOrder()

	/**
	 * A window end becomes a startsAt "lt" filter on the cohort read; no end, no filter.
	 * Several cohorts are one read with an IN filter; a single cohort stays an equality filter.
	 *
	 * @return void
	 */
	public function testCutsLessonsStartingAtOrAfterTheWindowEnd(): void {
		$filters = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$filters): array {
				$filters[] = $config['filters'];
				return [];
			}
		);
		$source = new LocalSessionTimetableSource(objectService: $objects);

		$source->sessionsForCohorts(cohortIds: ['c-1', 'c-2'], from: '2026-12-21T00:00:00+01:00', to: '2026-12-28T00:00:00+01:00');
		$source->sessionsForCohorts(cohortIds: ['c-3'], from: null, to: null);
		$source->sessionsForCohorts(cohortIds: ['c-4'], from: null, to: 'not a date');

		self::assertCount(expectedCount: 3, haystack: $filters);
		self::assertSame(expected: ['lt' => '2026-12-28T00:00:00+01:00'], actual: $filters[0]['startsAt']);
		self::assertSame(expected: ['c-1', 'c-2'], actual: $filters[0]['cohortId']);
		self::assertSame(expected: 'c-3', actual: $filters[1]['cohortId']);
		self::assertArrayNotHasKey(key: 'startsAt', array: $filters[1]);
		self::assertArrayNotHasKey(key: 'startsAt', array: $filters[2]);
	}//end testCutsLessonsStartingAtOrAfterTheWindowEnd()

	/**
	 * A window start becomes an endsAt "gte" filter, so a lesson still running
	 * into the window stays and one that ended before it is not read; no usable
	 * start, no filter.
	 *
	 * @return void
	 */
	public function testCutsLessonsEndedBeforeTheWindowStart(): void {
		$filters = [];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$filters): array {
				$filters[] = $config['filters'];
				return [];
			}
		);
		$source = new LocalSessionTimetableSource(objectService: $objects);

		$source->sessionsForCohorts(cohortIds: ['c-1'], from: '2026-12-21T00:00:00+01:00', to: '2026-12-28T00:00:00+01:00');
		$source->sessionsForCohorts(cohortIds: ['c-2'], from: null, to: '2026-12-28T00:00:00+01:00');
		$source->sessionsForCohorts(cohortIds: ['c-3'], from: 'not a date', to: null);

		self::assertSame(expected: ['gte' => '2026-12-21T00:00:00+01:00'], actual: $filters[0]['endsAt']);
		self::assertSame(expected: ['lt' => '2026-12-28T00:00:00+01:00'], actual: $filters[0]['startsAt']);
		self::assertArrayNotHasKey(key: 'endsAt', array: $filters[1]);
		self::assertArrayNotHasKey(key: 'endsAt', array: $filters[2]);
	}//end testCutsLessonsEndedBeforeTheWindowStart()

	/**
	 * The changed lessons are read by cohort with a changedAt lower bound and no window end.
	 *
	 * @return void
	 */
	public function testReadsChangedSessionsWithALowerBoundOnChangedAt(): void {
		$filters = [];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$filters): array {
				$filters[] = $config['filters'];
				return OrEntityFactory::makeMany(rows: [['id' => 's-9', 'cohortId' => 'c-1']], schema: 'session');
			}
		);
		$source = new LocalSessionTimetableSource(objectService: $objects);

		self::assertSame(expected: ['s-9'], actual: array_column($source->sessionsChangedSince(cohortIds: ['c-1'], since: '2026-12-21'), 'id'));
		self::assertSame(expected: ['gte' => '2026-12-21'], actual: $filters[0]['changedAt']);
		self::assertSame(expected: 'c-1', actual: $filters[0]['cohortId']);
		self::assertArrayNotHasKey(key: 'startsAt', array: $filters[0]);
	}//end testReadsChangedSessionsWithALowerBoundOnChangedAt()

}
