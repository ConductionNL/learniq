<?php

/**
 * Unit tests for GroupDayToday: the rows of Today in my mentor group on a mentor's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\GroupDayToday;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */
class GroupDayTodayTest extends TestCase {

	/**
	 * An IL10N that fills placeholders.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]): string {
				foreach (array_values($parameters) as $index => $value) {
					$text = str_replace('%' . ($index + 1) . '$s', (string)$value, $text);
				}

				return $text;
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count, array $parameters=[]): string {
				$text = $plural;
				if ($count === 1) {
					$text = $singular;
				}

				return vsprintf(str_replace('%n', (string)$count, $text), $parameters);
			}
		);
		return $l10n;
	}//end l10n()

	/**
	 * A lesson of 3HV-B on Monday 5 October 2026.
	 *
	 * @param string               $id       The id.
	 * @param int                  $hour     The lesson hour.
	 * @param string               $start    Start (H:i).
	 * @param string|null          $courseId The course.
	 * @param string               $title    The subject.
	 * @param array<string, mixed> $extra    Further fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function lesson(string $id, int $hour, string $start, ?string $courseId, string $title, array $extra=[]): array {
		return array_merge(
			[
				'id' => $id, 'lessonHour' => $hour, 'startsAt' => '2026-10-05T' . $start . ':00+02:00', 'courseId' => $courseId,
				'title' => $title, 'location' => 'Lokaal 1.12', 'lifecycle' => 'scheduled',
			],
			$extra
		);
	}//end lesson()

	/**
	 * 3HV-B, mentored by Pieter, with its Monday.
	 *
	 * @param array<string, array<string, mixed>> $marks  Marks of the 1st hour by pupil.
	 * @param string                              $mentor The mentor.
	 *
	 * @return array<string, mixed>
	 */
	private static function group(array $marks=[], string $mentor='pieter'): array {
		return [
			'cohort' => ['id' => 'h4b', 'name' => '3HV-B', 'mentorId' => $mentor, 'learnerIds' => ['lucas', 'daan', 'tim']],
			'sessions' => [
				self::lesson('l7', 7, '14:30', 'lo', 'Lichamelijke opvoeding', ['lifecycle' => 'cancelled', 'changeReason' => 'De docent is afwezig.']),
				self::lesson('l1', 1, '08:30', 'ne', 'Nederlands'),
				self::lesson('l2', 2, '09:20', 'wa', 'Wiskunde A'),
				self::lesson('l3', 3, '10:30', 'ec', 'Economie', ['location' => 'Lokaal 0.21', 'movedFromRoom' => 'Lokaal 1.08', 'changeReasonKind' => 'room-unavailable']),
				self::lesson('l5', 5, '12:40', 'gs', 'Geschiedenis', ['substituteTeacherId' => 'anna', 'changeReason' => 'Meneer De Vries is ziek.']),
				self::lesson('l6', 6, '13:40', null, 'Mentoruur'),
			],
			'marks' => ['l1' => $marks],
			'subjectTeachers' => ['ne' => ['pieter'], 'wa' => ['sander'], 'ec' => ['mehmet'], 'lo' => ['youssef'], 'gs' => ['devries']],
		];
	}//end group()

	/**
	 * The pupils' profiles.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function profiles(): array {
		return [
			'lucas' => ['givenName' => 'Lucas', 'familyName' => 'van Dijk'],
			'daan' => ['givenName' => 'Daan', 'familyName' => 'Visser'],
			'tim' => ['givenName' => 'Tim', 'familyName' => 'Bos'],
		];
	}//end profiles()

	/**
	 * The mentor reads her own lessons and the changed ones, in order; the others are left out.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-3hv-b-on-monday-mentors-today-lists-what-happens-in-her-mentor-groups
	 */
	public function testTheMentorReadsHerOwnAndTheChangedLessonsInOrder(): void {
		$marks  = [
			'lucas' => ['learnerId' => 'lucas', 'status' => 'absent-unexcused', 'absenceReasonKind' => 'other'],
			'daan' => ['learnerId' => 'daan', 'status' => 'present'],
			'tim' => ['learnerId' => 'tim', 'status' => 'present'],
		];
		$answer = (new GroupDayToday(l10n: $this->l10n()))->rows(groups: [self::group(marks: $marks)], profiles: self::profiles(), uid: 'pieter');

		$this->assertSame('3HV-B', $answer['groupName']);
		$this->assertSame(['l1', 'l3', 'l5', 'l6', 'l7'], array_column($answer['rows'], 'id'));
		[$first, $third, $fifth, $sixth, $seventh] = $answer['rows'];

		$this->assertSame('Lesson hour 1', $first['hourLabel']);
		$this->assertSame('Nederlands, with you', $first['title']);
		$this->assertSame('2 present, Lucas absent', $first['line']);
		$this->assertSame('', $first['stateLabel']);

		$this->assertSame('Economie in Lokaal 0.21', $third['title']);
		$this->assertSame('Not in Lokaal 1.08', $third['line']);
		$this->assertSame(['room', 'Other room'], [$third['change'], $third['stateLabel']]);

		$this->assertSame('Geschiedenis', $fifth['title']);
		$this->assertSame('Meneer De Vries is ziek.', $fifth['line']);
		$this->assertSame(['substitute', 'Substitute'], [$fifth['change'], $fifth['stateLabel']]);

		$this->assertSame('Mentoruur, with you', $sixth['title']);
		$this->assertSame('Lokaal 1.12 · 3 pupils', $sixth['line']);

		$this->assertSame('Lichamelijke opvoeding', $seventh['title']);
		$this->assertSame('De docent is afwezig.', $seventh['line']);
		$this->assertSame(['cancelled', 'Cancelled'], [$seventh['change'], $seventh['stateLabel']]);
	}//end testTheMentorReadsHerOwnAndTheChangedLessonsInOrder()

	/**
	 * A teacher who mentors no group gets no rows, even of a group she may open.
	 *
	 * @return void
	 */
	public function testATeacherWhoMentorsNoGroupGetsNoRows(): void {
		$answer = (new GroupDayToday(l10n: $this->l10n()))->rows(groups: [self::group(mentor: 'someone-else')], profiles: [], uid: 'pieter');

		$this->assertSame(['rows' => [], 'groupName' => ''], $answer);
	}//end testATeacherWhoMentorsNoGroupGetsNoRows()

	/**
	 * One minute late reads in the singular.
	 *
	 * @return void
	 */
	public function testOneMinuteLateReadsSingular(): void {
		$day   = new GroupDayToday(l10n: $this->l10n());
		$marks = [
			'tim' => ['learnerId' => 'tim', 'status' => 'late', 'lateMinutes' => 1],
			'lucas' => ['learnerId' => 'lucas', 'status' => 'present'],
		];
		$this->assertSame(expected: '1 present, Tim 1 minute late', actual: $day->registerLine(marks: $marks, profiles: self::profiles()));
	}//end testOneMinuteLateReadsSingular()

	/**
	 * A register's line names up to three pupils by given name, with minutes late, and counts beyond that.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-3hv-b-on-monday-mentors-today-lists-what-happens-in-her-mentor-groups
	 */
	public function testTheRegisterLineNamesUpToThreePupils(): void {
		$day   = new GroupDayToday(l10n: $this->l10n());
		$named = [
			'daan' => ['learnerId' => 'daan', 'status' => 'absent-excused', 'absenceReasonKind' => 'illness'],
			'tim' => ['learnerId' => 'tim', 'status' => 'late', 'lateMinutes' => 12],
			'lucas' => ['learnerId' => 'lucas', 'status' => 'present'],
		];
		$this->assertSame('1 present, Daan ill, Tim 12 minutes late', $day->registerLine(marks: $named, profiles: self::profiles()));

		$many = [];
		foreach (['a', 'b', 'c', 'd'] as $uid) {
			$many[$uid] = ['learnerId' => $uid, 'status' => 'late'];
		}

		$many['e'] = ['learnerId' => 'e', 'status' => 'present'];
		$this->assertSame('1 present, 4 late', $day->registerLine(marks: $many, profiles: []));
		$this->assertSame('', $day->registerLine(marks: [], profiles: []));
	}//end testTheRegisterLineNamesUpToThreePupils()

	/**
	 * A mentor's own lesson is hers only through the subject teacher assignments, a cover or the mentor hour.
	 *
	 * @return void
	 */
	public function testALessonIsTheMentorsOnlyWhenSheTeachesIt(): void {
		$group = ['cohort' => ['mentorId' => 'pieter'], 'subjectTeachers' => []];

		$this->assertFalse(GroupDayToday::taughtBy(session: ['courseId' => 'wa'], group: $group, uid: 'pieter'));
		$this->assertTrue(GroupDayToday::taughtBy(session: ['courseId' => null], group: $group, uid: 'pieter'));
		$this->assertTrue(GroupDayToday::taughtBy(session: ['courseId' => 'wa', 'substituteTeacherId' => 'pieter'], group: $group, uid: 'pieter'));
		$this->assertSame('', GroupDayToday::changeOf(session: ['substituteTeacherId' => 'pieter'], uid: 'pieter'));
	}//end testALessonIsTheMentorsOnlyWhenSheTeachesIt()

	/**
	 * A mentor of two groups reads each title with its group; a cancellation without a reason says so,
	 * and a room change without the old room reads its reason.
	 *
	 * @return void
	 */
	public function testTwoGroupsAndChangesWithoutTheirDetails(): void {
		$first  = [
			'cohort' => ['id' => 'h4b', 'name' => '3HV-B', 'mentorId' => 'pieter', 'learnerIds' => []],
			'sessions' => [self::lesson('a1', 1, '08:30', 'ne', 'Nederlands', ['lifecycle' => 'cancelled'])],
		];
		$second = [
			'cohort' => ['id' => 'h4c', 'name' => '3HV-C', 'mentorId' => 'pieter', 'learnerIds' => []],
			'sessions' => [self::lesson('b2', 2, '09:20', 'wa', 'Wiskunde A', ['location' => '', 'changeReasonKind' => 'room-unavailable', 'changeReason' => 'Lekkage'])],
		];

		$answer = (new GroupDayToday(l10n: $this->l10n()))->rows(groups: [$first, $second], profiles: [], uid: 'pieter');

		$this->assertSame('3HV-B, 3HV-C', $answer['groupName']);
		$this->assertSame(
			[
				['Nederlands · 3HV-B', 'This lesson does not take place', 'cancelled'],
				['Wiskunde A · 3HV-C', 'Lekkage', 'room'],
			],
			array_map(static fn (array $row): array => [$row['title'], $row['line'], $row['change']], $answer['rows'])
		);
	}//end testTwoGroupsAndChangesWithoutTheirDetails()
}//end class
