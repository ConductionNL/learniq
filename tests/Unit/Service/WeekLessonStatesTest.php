<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Attendance\RollCallReader;
use OCA\Learniq\Service\WeekLessonStates;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The week grid's lesson states (board vaartveld/LqBoard): today's started
 * lessons she teaches say whether their register is filled in, and a lesson
 * holding a test says so.
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
class WeekLessonStatesTest extends TestCase {

	/**
	 * Monday 5 October 2026, 11:00 Amsterdam.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $now;

	/**
	 * The zone of the school.
	 *
	 * @var DateTimeZone
	 */
	private DateTimeZone $zone;

	/**
	 * Set now and the zone.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->zone = new DateTimeZone('Europe/Amsterdam');
		$this->now  = new DateTimeImmutable('2026-10-05 11:00', $this->zone);
	}//end setUp()

	/**
	 * A lesson as the projector gives it.
	 *
	 * @param string $id     The lesson id.
	 * @param string $starts The start, local time.
	 * @param bool   $hers   Whether she teaches it.
	 * @param string $state  Its lifecycle.
	 *
	 * @return array<string,mixed>
	 */
	private function lesson(string $id, string $starts, bool $hers=true, string $state='scheduled'): array {
		return [
			'id'         => $id,
			'startsAt'   => (new DateTimeImmutable($starts, $this->zone))->format(DATE_ATOM),
			'canAddNote' => $hers,
			'lifecycle'  => $state,
		];
	}//end lesson()

	/**
	 * The service over a register that knows the marks of `filled` only.
	 *
	 * @param list<array<string,mixed>> $assignments The published assignments.
	 * @param bool                      $testsFail   Whether the test read throws.
	 *
	 * @return WeekLessonStates
	 */
	private function states(array $assignments=[], bool $testsFail=false): WeekLessonStates {
		$objects = $this->createMock(type: ObjectService::class);
		if ($testsFail === true) {
			$objects->method('findAll')->willThrowException(new RuntimeException('down'));
		} else {
			$objects->method('findAll')->willReturn(value: $assignments);
		}

		$register = $this->createMock(type: RollCallReader::class);
		$register->method('recordsOf')->willReturnCallback(
			static fn (?string $id): array => match ($id) {
				'filled' => ['p1' => ['status' => 'present'], 'p2' => ['status' => 'absent']],
				'blank'  => ['p1' => ['status' => '']],
				'broken' => throw new RuntimeException('register down'),
				default  => [],
			}
		);

		return new WeekLessonStates(objectService: $objects, register: $register);
	}//end states()

	/**
	 * Today's started lessons she teaches read filled or open; later, other days, others' and cancelled lessons read nothing.
	 *
	 * @return void
	 * @spec   openspec/specs/personal-timetable/spec.md#scenario-todays-registers-a-test-the-breaks-and-her-next-lesson
	 */
	public function testTodaysStartedLessonsSayWhatTheirRegisterSays(): void {
		$lessons = [
			$this->lesson(id: 'filled', starts: '2026-10-05 08:30'),
			$this->lesson(id: 'open', starts: '2026-10-05 09:20'),
			$this->lesson(id: 'blank', starts: '2026-10-05 10:30'),
			$this->lesson(id: 'later', starts: '2026-10-05 11:20'),
			$this->lesson(id: 'tomorrow', starts: '2026-10-06 08:30'),
			$this->lesson(id: 'theirs', starts: '2026-10-05 08:30', hers: false),
			$this->lesson(id: 'cancelled', starts: '2026-10-05 08:30', state: 'cancelled'),
		];

		$out = $this->states()->annotate(sessions: $lessons, now: $this->now, zone: $this->zone);

		$this->assertSame(
			expected: ['filled', 'open', 'open', '', '', '', ''],
			actual: array_column(array: $out, column_key: 'register')
		);
	}//end testTodaysStartedLessonsSayWhatTheirRegisterSays()

	/**
	 * A lesson with a published assignment that counts in a plan holds a test; homework or a cancelled lesson does not.
	 *
	 * @return void
	 */
	public function testALessonWithAPlannedAssignmentHoldsATest(): void {
		$lessons = [
			$this->lesson(id: 'so', starts: '2026-10-07 12:40'),
			$this->lesson(id: 'homework', starts: '2026-10-07 13:30'),
			$this->lesson(id: 'gone', starts: '2026-10-08 08:30', state: 'cancelled'),
		];
		$assignments = [
			['sessionId' => 'so', 'curriculumPlanComponentId' => 'plan-1'],
			['sessionId' => 'homework', 'curriculumPlanComponentId' => ''],
			['sessionId' => 'gone', 'curriculumPlanComponentId' => 'plan-2'],
			['sessionId' => 'elsewhere', 'curriculumPlanComponentId' => 'plan-3'],
		];

		$out = $this->states(assignments: $assignments)->annotate(sessions: $lessons, now: $this->now, zone: $this->zone);

		$this->assertSame(expected: [true, false, false], actual: array_column(array: $out, column_key: 'test'));
	}//end testALessonWithAPlannedAssignmentHoldsATest()

	/**
	 * A failing test read leaves the week drawable, without tests.
	 *
	 * @return void
	 */
	public function testAFailedReadLeavesTheWeekWithoutTests(): void {
		$out = $this->states(testsFail: true)->annotate(
			sessions: [$this->lesson(id: 'so', starts: '2026-10-07 12:40')],
			now: $this->now,
			zone: $this->zone
		);

		$this->assertFalse($out[0]['test']);
		$this->assertSame(expected: '', actual: $out[0]['register']);
	}//end testAFailedReadLeavesTheWeekWithoutTests()

	/**
	 * A register that cannot be read leaves the lesson without a register state, not open.
	 *
	 * @return void
	 */
	public function testAFailedRegisterReadSaysNothing(): void {
		$out = $this->states()->annotate(
			sessions: [$this->lesson(id: 'broken', starts: '2026-10-05 08:30'), $this->lesson(id: 'open', starts: '2026-10-05 08:30')],
			now: $this->now,
			zone: $this->zone
		);

		$this->assertSame(expected: ['', 'open'], actual: array_column(array: $out, column_key: 'register'));
	}//end testAFailedRegisterReadSaysNothing()
}//end class
