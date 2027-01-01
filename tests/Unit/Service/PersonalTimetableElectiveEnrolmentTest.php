<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\LessonNoteReader;
use OCA\Learniq\Service\PersonalTimetableService;
use OCA\Learniq\Service\TimetableProjector;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Timetabling\Source\TimetableSource;
use OCA\Learniq\Timetabling\Source\TimetableSourceResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The lessons of a course the learner chose reach her own timetable, whichever cohort holds them, while an ended
 * enrolment brings none and a lesson she reaches twice is listed once.
 *
 * @spec openspec/specs/timetable-student-choice/spec.md#requirement-elective-sessions-in-the-personal-timetable
 */
#[CoversClass(\OCA\Learniq\Service\PersonalTimetableService::class)]
#[UsesClass(\OCA\Learniq\Service\TimetableProjector::class)]
#[UsesClass(\OCA\Learniq\Service\LessonNoteReader::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
#[UsesClass(\OCA\Learniq\Service\StaffGroupCheck::class)]
#[UsesClass(\OCA\Learniq\Service\Attendance\RollCallReader::class)]
#[UsesClass(\OCA\Learniq\Service\WeekLessonStates::class)]
class PersonalTimetableElectiveEnrolmentTest extends TestCase {

	private const FROM = '2026-11-23T00:00:00+00:00';

	private const TO = '2026-11-30T00:00:00+00:00';

	/**
	 * A Drama lesson that belongs to another cohort than the learner's own.
	 *
	 * @return array<string, string>
	 */
	private function dramaLesson(): array {
		return [
			'id' => 's-drama',
			'cohortId' => 'c-drama',
			'courseId' => 'drama',
			'title' => 'Drama',
			'startsAt' => '2026-11-25T08:00:00+00:00',
			'endsAt' => '2026-11-25T09:00:00+00:00',
		];
	}//end dramaLesson()

	/**
	 * The timetable service over a learner's cohorts and enrolments, and a source that answers the given lessons.
	 *
	 * @param array<int, array<string, mixed>> $cohorts    The cohort rows.
	 * @param array<int, array<string, mixed>> $enrolments The learner's enrolment rows.
	 * @param MockObject&TimetableSource       $source     The timetable source.
	 *
	 * @return PersonalTimetableService
	 */
	private function service(array $cohorts, array $enrolments, MockObject $source): PersonalTimetableService {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($cohorts, $enrolments): array {
				return match ($config['filters']['schema']) {
					'cohort' => $cohorts,
					'enrolment' => $enrolments,
					default => [],
				};
			}
		);
		$source->method('name')->willReturn(value: 'learniq');
		$source->method('sessionsForTeacher')->willReturn(value: []);
		$resolver = $this->createMock(type: TimetableSourceResolver::class);
		$resolver->method('current')->willReturn(value: $source);

		$logger = new CapturingLogger();

		return new PersonalTimetableService(
			objectService: $objects,
			projector: new TimetableProjector(
				logger: $logger,
				noteReader: new LessonNoteReader(
					objectService: $objects,
					groupManager: $this->createMock(type: IGroupManager::class),
					logger: $logger
				)
			),
			sources: $resolver,
			logger: $logger
		);
	}//end service()

	/**
	 * A learner whose approved subject choice made an enrolment in Drama, with no cohort of her own for it, sees the
	 * Drama lessons of the cohort that holds them.
	 *
	 * @return void
	 * @spec   openspec/specs/timetable-student-choice/spec.md#scenario-a-chosen-elective-appears
	 */
	public function testAChosenElectiveAppearsInTheTimetable(): void {
		$source = $this->createMock(type: TimetableSource::class);
		$source->method('sessionsForCohorts')->willReturn(value: []);
		$source->expects($this->once())->method('sessionsForCourses')
			->with($this->identicalTo(value: ['drama']))
			->willReturn(value: [$this->dramaLesson()]);
		$service = $this->service(
			cohorts: [],
			enrolments: [['learnerId' => 'learner-1', 'courseId' => 'drama', 'lifecycle' => 'active']],
			source: $source
		);

		$sessions = $service->forUser(uid: 'learner-1', windowFrom: self::FROM, windowTo: self::TO)['sessions'];

		$this->assertSame(expected: ['Drama'], actual: array_column(array: $sessions, column_key: 'title'));
	}//end testAChosenElectiveAppearsInTheTimetable()

	/**
	 * A learner who withdrew from Drama (or finished or failed it) has no Drama lesson: the source is never asked
	 * for the course.
	 *
	 * @return void
	 * @spec   openspec/specs/timetable-student-choice/spec.md#scenario-a-withdrawn-enrolment-disappears
	 */
	public function testAnEndedEnrolmentBringsNoLessons(): void {
		foreach (['withdrawn', 'completed', 'failed'] as $lifecycle) {
			$source = $this->createMock(type: TimetableSource::class);
			$source->method('sessionsForCohorts')->willReturn(value: []);
			$source->expects($this->never())->method('sessionsForCourses');
			$service = $this->service(
				cohorts: [],
				enrolments: [['learnerId' => 'learner-1', 'courseId' => 'drama', 'lifecycle' => $lifecycle]],
				source: $source
			);

			$timetable = $service->forUser(uid: 'learner-1', windowFrom: self::FROM, windowTo: self::TO);

			$this->assertSame(expected: [], actual: $timetable['sessions'], message: 'a ' . $lifecycle . ' enrolment lists no lesson');
		}
	}//end testAnEndedEnrolmentBringsNoLessons()

	/**
	 * A course she attends through her cohort and also through an enrolment lists each lesson once.
	 *
	 * @return void
	 * @spec   openspec/specs/timetable-student-choice/spec.md#scenario-no-duplicates
	 */
	public function testALessonReachedTwiceIsListedOnce(): void {
		$source = $this->createMock(type: TimetableSource::class);
		$source->expects($this->atLeastOnce())->method('sessionsForCohorts')
			->with($this->identicalTo(value: ['c-drama']))
			->willReturn(value: [$this->dramaLesson()]);
		$source->expects($this->atLeastOnce())->method('sessionsForCourses')
			->with($this->identicalTo(value: ['drama']))
			->willReturn(value: [$this->dramaLesson()]);
		$service = $this->service(
			cohorts: [['id' => 'c-drama', 'name' => 'Drama 4', 'learnerIds' => ['learner-1'], 'teacherIds' => []]],
			enrolments: [['learnerId' => 'learner-1', 'courseId' => 'drama', 'lifecycle' => 'active']],
			source: $source
		);

		$sessions = $service->forUser(uid: 'learner-1', windowFrom: self::FROM, windowTo: self::TO)['sessions'];

		$this->assertSame(expected: ['s-drama'], actual: array_column(array: $sessions, column_key: 'id'));
	}//end testALessonReachedTwiceIsListedOnce()
}//end class
