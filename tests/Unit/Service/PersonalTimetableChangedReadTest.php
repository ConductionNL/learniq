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
use OCA\Learniq\Timetabling\Source\ChangedSessionsSource;
use OCA\Learniq\Timetabling\Source\TimetableSource;
use OCA\Learniq\Timetabling\Source\TimetableSourceResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * A source that reads changed lessons alone is read with the window end, and
 * today's changes still carry a lesson changed today that falls in another week.
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-signed-in-user-can-see-their-own-upcoming-sessions
 *
 * @covers \OCA\Learniq\Service\PersonalTimetableService
 * @uses   \OCA\Learniq\Service\TimetableProjector
 * @uses   \OCA\Learniq\Service\LessonNoteReader
 * @uses   \OCA\Learniq\Support\ObjectRow
 * @uses   \OCA\Learniq\Service\StaffGroupCheck
 * @uses   \OCA\Learniq\Service\Attendance\RollCallReader
 * @uses   \OCA\Learniq\Service\WeekLessonStates
 * @uses   \OCA\Learniq\Service\Attendance\RollCallPagedRows
 * @uses   \OCA\Learniq\Service\TimetableRoomReads
 */
class PersonalTimetableChangedReadTest extends TestCase {

	/**
	 * The cohort read is windowed and the later lesson cancelled today still reaches `changes`.
	 *
	 * @return void
	 */
	public function testChangedLessonOutsideTheWindowStillReachesChanges(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config): array {
				if ($config['filters']['schema'] === 'cohort') {
					return [['id' => 'c-mine', 'learnerIds' => ['learner-1'], 'teacherIds' => []]];
				}

				return [];
			}
		);

		$window = ['startsAt' => '2026-11-25T08:00:00+00:00', 'endsAt' => '2026-11-25T09:00:00+00:00'];
		$later  = [
			'id' => 's-later',
			'cohortId' => 'c-mine',
			'title' => 'Later lesson',
			'startsAt' => '2027-02-02T08:00:00+00:00',
			'endsAt' => '2027-02-02T09:00:00+00:00',
			'changedAt' => gmdate('Y-m-d\TH:i:s\Z'),
		];

		$source = $this->createMockForIntersectionOfInterfaces(interfaces: [TimetableSource::class, ChangedSessionsSource::class]);
		$source->method('name')->willReturn(value: 'learniq');
		$source->method('sessionsForTeacher')->willReturn(value: []);
		$source->expects($this->once())->method('sessionsForCohorts')
			->with($this->identicalTo(value: ['c-mine']), '2026-11-23T00:00:00+00:00', '2026-11-30T00:00:00+00:00')
			->willReturn(value: [['id' => 's-1', 'cohortId' => 'c-mine', 'title' => 'This week'] + $window]);
		$source->expects($this->once())->method('sessionsChangedSince')
			->with($this->identicalTo(value: ['c-mine']), (new \DateTimeImmutable('yesterday', new \DateTimeZone('UTC')))->format('Y-m-d'))
			->willReturn(value: [$later]);
		$resolver = $this->createMock(originalClassName: TimetableSourceResolver::class);
		$resolver->method('current')->willReturn(value: $source);

		$logger  = new CapturingLogger();
		$groups  = $this->createMock(originalClassName: IGroupManager::class);
		$service = new PersonalTimetableService(
			objectService: $objects,
			projector: new TimetableProjector(
				logger: $logger,
				noteReader: new LessonNoteReader(objectService: $objects, groupManager: $groups, logger: $logger)
			),
			sources: $resolver,
			logger: $logger
		);

		$timetable = $service->forUser(uid: 'learner-1', windowFrom: '2026-11-23T00:00:00+00:00', windowTo: '2026-11-30T00:00:00+00:00');

		$this->assertSame(expected: ['This week'], actual: array_column(array: $timetable['sessions'], column_key: 'title'));
		$this->assertSame(expected: ['Later lesson'], actual: array_column(array: $timetable['changes'], column_key: 'title'));
	}//end testChangedLessonOutsideTheWindowStillReachesChanges()
}//end class
