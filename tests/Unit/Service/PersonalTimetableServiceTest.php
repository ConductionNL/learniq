<?php

/**
 * Personal timetable service tests
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-signed-in-user-can-see-their-own-upcoming-sessions
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Kernel\Contracts\TimetableSourceResolverInterface;
use OCA\Learniq\Service\PersonalTimetableService;
use OCA\Learniq\Service\TimetableProjector;
use OCA\Learniq\Timetabling\Source\TimetableSource;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers how one user's own lessons are resolved from cohorts, enrolments and the source.
 */
class PersonalTimetableServiceTest extends TestCase {

	private ObjectService&MockObject $objectService;

	private TimetableProjector&MockObject $projector;

	private TimetableSource&MockObject $source;

	private PersonalTimetableService $service;

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->projector = $this->createMock(TimetableProjector::class);
		$this->source = $this->createMock(TimetableSource::class);
		$this->source->method('name')->willReturn('learniq');

		$resolver = $this->createMock(TimetableSourceResolverInterface::class);
		$resolver->method('current')->willReturn($this->source);

		$this->service = new PersonalTimetableService(
			objectService: $this->objectService,
			projector: $this->projector,
			sources: $resolver,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * Cohorts where the user teaches or learns, plus enrolments that still run, drive the source reads.
	 */
	public function testForUserReadsLessonsOfTheCallersCohortsAndEnrolments(): void {
		$this->objectService->method('findAll')->willReturnCallback(
			static function (array $query): array {
				$schema = ($query['filters']['schema'] ?? '');
				if ($schema === 'cohort' && isset($query['ids']) === false) {
					return [
						['id' => 'c-teach', 'teacherIds' => ['anna'], 'learnerIds' => []],
						['id' => 'c-learn', 'teacherIds' => [], 'learnerIds' => ['anna']],
						['id' => 'c-other', 'teacherIds' => ['bob'], 'learnerIds' => ['eve']],
					];
				}

				if ($schema === 'enrolment') {
					return [
						['learnerId' => 'anna', 'lifecycle' => 'active', 'cohortId' => 'c-enrolled'],
						['learnerId' => 'anna', 'lifecycle' => 'withdrawn', 'cohortId' => 'c-ended'],
						['learnerId' => 'anna', 'lifecycle' => 'active', 'courseId' => 'course-elective'],
						['learnerId' => 'someone-else', 'lifecycle' => 'active', 'cohortId' => 'c-foreign'],
					];
				}

				return [];
			}
		);

		$this->source->expects($this->once())->method('sessionsForCohorts')
			->with(['c-teach', 'c-learn', 'c-enrolled'], '2026-01-05', null)
			->willReturn([['id' => 's1', 'cohortId' => 'c-teach']]);
		$this->source->expects($this->once())->method('sessionsForTeacher')
			->with('anna', '2026-01-05', '2026-01-12')
			->willReturn([['id' => 's1', 'cover' => true], ['id' => 's2', 'cohortId' => 'c-learn']]);
		$this->source->expects($this->once())->method('sessionsForCourses')
			->with(['course-elective'], '2026-01-05', '2026-01-12')
			->willReturn([['id' => 's3']]);

		$captured = null;
		$this->projector->method('personalSessions')->willReturnCallback(
			static function (array $lessons, string $uid, array $taughtCohortIds) use (&$captured): array {
				$captured = ['lessons' => $lessons, 'uid' => $uid, 'taught' => $taughtCohortIds];
				return $lessons['sessions'];
			}
		);
		$this->projector->method('todaysChanges')->willReturn([]);

		$result = $this->service->forUser(uid: 'anna', windowFrom: '2026-01-05', windowTo: '2026-01-12');

		$this->assertSame('learniq', $result['source']);
		$this->assertSame('anna', $captured['uid']);
		$this->assertSame(['c-teach'], $captured['taught']);
		$this->assertSame(['s1', 's3', 's2'], array_map(static fn (array $s): string => $s['id'], $captured['lessons']['sessions']));
		$this->assertCount(3, $result['sessions']);
	}//end testForUserReadsLessonsOfTheCallersCohortsAndEnrolments()

	/**
	 * A lesson both in the caller's cohort and covered by them keeps one row with the cover mark.
	 */
	public function testForUserMergesACoveredLessonIntoItsCohortRow(): void {
		$this->objectService->method('findAll')->willReturnCallback(
			static fn (array $query): array => (($query['filters']['schema'] ?? '') === 'cohort' && isset($query['ids']) === false)
				? [['id' => 'c1', 'learnerIds' => ['anna']]]
				: []
		);
		$this->source->method('sessionsForCohorts')->willReturn([['id' => 's1', 'cohortId' => 'c1']]);
		$this->source->method('sessionsForTeacher')->willReturn([['id' => 's1', 'cover' => true]]);

		$seen = [];
		$this->projector->method('personalSessions')->willReturnCallback(
			static function (array $lessons) use (&$seen): array {
				$seen = $lessons['sessions'];
				return $seen;
			}
		);
		$this->projector->method('todaysChanges')->willReturn([]);

		$this->service->forUser(uid: 'anna', windowFrom: 'a', windowTo: 'b');

		$this->assertCount(1, $seen);
		$this->assertTrue($seen[0]['cover']);
		$this->assertSame('c1', $seen[0]['cohortId']);
	}//end testForUserMergesACoveredLessonIntoItsCohortRow()

	/**
	 * A user with no lessons gets empty lists and the projector is never asked.
	 */
	public function testForUserReturnsEmptyListsWhenNothingResolves(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$this->source->method('sessionsForCohorts')->willReturn([]);
		$this->source->method('sessionsForTeacher')->willReturn([]);
		$this->projector->expects($this->never())->method('personalSessions');

		$result = $this->service->forUser(uid: 'nobody', windowFrom: 'a', windowTo: 'b');

		$this->assertSame(['sessions' => [], 'changes' => [], 'source' => 'learniq'], $result);
	}//end testForUserReturnsEmptyListsWhenNothingResolves()

	/**
	 * Each session gets the name of its cohort, and an unknown cohort gets an empty name.
	 */
	public function testWithCohortNamesAddsTheCohortName(): void {
		$this->objectService->expects($this->once())->method('findAll')
			->with($this->callback(static fn (array $q): bool => $q['ids'] === ['c1', 'c2', 'gone'] && $q['limit'] === 3))
			->willReturn([['id' => 'c1', 'name' => '4A'], ['uuid' => 'c2', 'name' => '4B']]);

		$result = $this->service->withCohortNames(
			[['id' => 's1', 'cohortId' => 'c1'], ['id' => 's2', 'cohortId' => 'c2'], ['id' => 's3'], ['id' => 's4', 'cohortId' => 'gone']]
		);

		$this->assertSame(['4A', '4B', '', ''], array_column($result, 'cohortName'));
	}//end testWithCohortNamesAddsTheCohortName()

	/**
	 * Without any cohort id there is no read at all.
	 */
	public function testWithCohortNamesSkipsTheReadWhenNoSessionHasACohort(): void {
		$this->objectService->expects($this->never())->method('findAll');

		$result = $this->service->withCohortNames([['id' => 's1']]);

		$this->assertSame([['id' => 's1', 'cohortName' => '']], $result);
	}//end testWithCohortNamesSkipsTheReadWhenNoSessionHasACohort()

	/**
	 * Mentor classes list only the user's own cohorts, naturally ordered, named by id when unnamed.
	 */
	public function testMentorClassesFiltersAndSortsNaturally(): void {
		$this->objectService->method('findAll')->willReturn(
			[
				['id' => 'c10', 'name' => 'Class 10', 'mentorId' => 'anna'],
				['id' => 'c2', 'name' => 'class 2', 'mentorId' => 'anna'],
				['id' => 'c3', 'name' => 'Other', 'mentorId' => 'bob'],
				['name' => 'No id', 'mentorId' => 'anna'],
				['uuid' => 'c4', 'mentorId' => 'anna'],
			]
		);

		$classes = $this->service->mentorClasses('anna');

		$this->assertSame(
			[['id' => 'c4', 'name' => 'c4'], ['id' => 'c2', 'name' => 'class 2'], ['id' => 'c10', 'name' => 'Class 10']],
			$classes
		);
	}//end testMentorClassesFiltersAndSortsNaturally()

	/**
	 * An unreadable cohort register gives no mentor classes instead of an error.
	 */
	public function testMentorClassesReturnsNothingWhenTheReadFails(): void {
		$this->objectService->method('findAll')->willThrowException(new \RuntimeException('down'));

		$this->assertSame([], $this->service->mentorClasses('anna'));
	}//end testMentorClassesReturnsNothingWhenTheReadFails()

	/**
	 * Rooms are read once for all distinct room ids and keyed by id.
	 */
	public function testPreloadRoomsReadsTheDistinctRoomsOnce(): void {
		$this->objectService->expects($this->once())->method('findAll')
			->with($this->callback(static fn (array $q): bool => $q['ids'] === ['r1', 'r2']))
			->willReturn([['id' => 'r1', 'name' => 'Lab'], ['uuid' => 'r2', 'name' => 'Hall']]);

		$rooms = $this->service->preloadRooms(
			[['roomId' => 'r1'], ['roomId' => 'r2'], ['roomId' => 'r1'], ['roomId' => '']]
		);

		$this->assertSame(['r1', 'r2'], array_keys($rooms));
		$this->assertSame('Hall', $rooms['r2']['name']);
	}//end testPreloadRoomsReadsTheDistinctRoomsOnce()
}//end class
