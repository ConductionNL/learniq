<?php

/**
 * Unit tests for LessonsDroppedToday: the rows of Lessons cancelled today on a head's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\LessonsDroppedToday;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
 */
class LessonsDroppedTodayTest extends TestCase {

	/**
	 * An IL10N that speaks Dutch.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$dutch = [
			'Absent'            => 'Afwezig',
			'Cancelled for %s.' => 'Vervalt voor %s.',
			'%1$s and %2$s'     => '%1$s en %2$s',
			'%1$s, %2$s'        => '%1$s, %2$s',
		];
		$l10n  = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]) use ($dutch): string {
				$text = ($dutch[$text] ?? $text);
				foreach (array_values($parameters) as $index => $value) {
					$text = str_replace('%'.($index + 1).'$s', (string)$value, $text);
				}

				return str_replace('%s', (string)($parameters[0] ?? ''), $text);
			}
		);
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $other, int $count): string => $count === 1 ? $count.' lesuur' : $count.' lesuren'
		);
		return $l10n;
	}//end l10n()

	/**
	 * A group of today with its lessons.
	 *
	 * @param string                     $name     The group's name.
	 * @param list<array<string, mixed>> $sessions Its lessons.
	 * @param array<string, string>      $teachers courseId => teacher uid.
	 * @param string                     $mentor   The mentor.
	 *
	 * @return array<string, mixed>
	 */
	private static function group(string $name, array $sessions, array $teachers, string $mentor='mentor'): array {
		return [
			'cohort'          => ['id' => 'c-'.$name, 'name' => $name, 'mentorId' => $mentor],
			'sessions'        => $sessions,
			'subjectTeachers' => array_map(static fn (string $uid): array => [$uid], $teachers),
		];
	}//end group()

	/**
	 * A lesson.
	 *
	 * @param string      $id        The id.
	 * @param string|null $course    The course.
	 * @param string      $title     The subject.
	 * @param string      $lifecycle The lifecycle.
	 * @param string      $kind      Why it changed.
	 *
	 * @return array<string, mixed>
	 */
	private static function lesson(string $id, ?string $course, string $title, string $lifecycle='cancelled', string $kind='teacher-absence'): array {
		return ['id' => $id, 'courseId' => $course, 'title' => $title, 'lifecycle' => $lifecycle, 'changeReasonKind' => $kind];
	}//end lesson()

	/**
	 * The board's two absent teachers: one row each, the most hours on top, the groups listed with "en".
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-two-teachers-are-absent-on-monday
	 */
	public function testOneRowPerTeacherMostHoursFirst(): void {
		$groups = [
			self::group('H4b', [self::lesson('1', 'lo', 'Lichamelijke opvoeding'), self::lesson('2', 'ne', 'Nederlands', 'scheduled')], ['lo' => 'rachid', 'ne' => 'anne']),
			self::group('H5a', [self::lesson('3', 'lo', 'Lichamelijke opvoeding')], ['lo' => 'rachid']),
			self::group('V4a', [self::lesson('4', 'fa', 'Frans')], ['fa' => 'claire']),
			self::group('V4c', [self::lesson('5', 'lo', 'Lichamelijke opvoeding'), self::lesson('6', 'lo', 'Lichamelijke opvoeding')], ['lo' => 'rachid']),
		];
		$staff  = ['rachid' => ['name' => 'Rachid El Idrissi'], 'claire' => ['name' => 'Claire Dubois']];

		$result = (new LessonsDroppedToday(l10n: $this->l10n()))->rows(groups: $groups, staff: $staff);

		self::assertSame(5, $result['hours']);
		self::assertSame(2, $result['teachers']);
		self::assertSame('Rachid El Idrissi, Lichamelijke opvoeding', $result['rows'][0]['title']);
		self::assertSame('Afwezig. Vervalt voor H4b, H5a en V4c.', $result['rows'][0]['line']);
		self::assertSame('4 lesuren', $result['rows'][0]['hours']);
		self::assertSame('Claire Dubois, Frans', $result['rows'][1]['title']);
		self::assertSame('Afwezig. Vervalt voor V4a.', $result['rows'][1]['line']);
		self::assertSame('1 lesuur', $result['rows'][1]['hours']);
	}//end testOneRowPerTeacherMostHoursFirst()

	/**
	 * A cancelled mentor hour (no course) belongs to the group's mentor; another reason is the timetable's own.
	 *
	 * @return void
	 */
	public function testMentorHourAndGivenReason(): void {
		$lesson = self::lesson('1', null, 'Mentoruur', 'cancelled', 'other');
		$lesson['changeReason'] = 'Studiemiddag.';
		$groups = [self::group('3HV-B', [$lesson], [], 'fenna')];

		$result = (new LessonsDroppedToday(l10n: $this->l10n()))->rows(groups: $groups, staff: []);

		self::assertSame('fenna, Mentoruur', $result['rows'][0]['title']);
		self::assertSame('Studiemiddag. Vervalt voor 3HV-B.', $result['rows'][0]['line']);
	}//end testMentorHourAndGivenReason()

	/**
	 * No cancelled lesson: no rows, nothing counted.
	 *
	 * @return void
	 */
	public function testNothingCancelled(): void {
		$groups = [self::group('H4b', [self::lesson('1', 'ne', 'Nederlands', 'scheduled')], ['ne' => 'anne'])];

		$result = (new LessonsDroppedToday(l10n: $this->l10n()))->rows(groups: $groups, staff: []);

		self::assertSame(['rows' => [], 'hours' => 0, 'teachers' => 0], $result);
	}//end testNothingCancelled()

	/**
	 * A timetable change and a missing room give their own reason; lessons
	 * without a subject title name only the teacher.
	 *
	 * @return void
	 */
	public function testTimetableChangeAndNoRoomWithoutSubjectTitles(): void {
		$groups = [
			self::group('H4b', [self::lesson('1', 'ne', '', 'cancelled', 'timetable-change')], ['ne' => 'anne']),
			self::group('H5a', [self::lesson('2', 'ne', '', 'cancelled', 'room-unavailable')], ['ne' => 'anne']),
		];

		$result = (new LessonsDroppedToday(l10n: $this->l10n()))->rows(groups: $groups, staff: ['anne' => ['name' => 'Anne de Vries']]);

		self::assertSame('Anne de Vries', $result['rows'][0]['title']);
		self::assertSame('Timetable change. No room available. Vervalt voor H4b en H5a.', $result['rows'][0]['line']);
	}//end testTimetableChangeAndNoRoomWithoutSubjectTitles()
}//end class
