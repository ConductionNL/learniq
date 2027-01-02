<?php

/**
 * Unit tests for LessonsToday: the rows of My lessons today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\LessonsToday;
use OCA\Learniq\Service\Today\LessonFacts;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */
class LessonsTodayTest extends TestCase {

	/**
	 * An IL10N that fills placeholders and picks the plural by count.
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
			static fn (string $one, string $many, int $count): string => str_replace('%n', (string)$count, $count === 1 ? $one : $many)
		);
		return $l10n;
	}//end l10n()

	/**
	 * A lesson of group g1 on 5 October 2026.
	 *
	 * @param string      $id       The id.
	 * @param int|null    $hour     The lesson hour.
	 * @param string      $start    Start time (H:i).
	 * @param string      $end      End time (H:i).
	 * @param string      $title    The subject.
	 * @param string|null $courseId The course.
	 *
	 * @return array<string, mixed>
	 */
	private static function lesson(string $id, ?int $hour, string $start, string $end, string $title, ?string $courseId): array {
		return [
			'id' => $id,
			'lessonHour' => $hour,
			'startsAt' => '2026-10-05T' . $start . ':00+02:00',
			'endsAt' => '2026-10-05T' . $end . ':00+02:00',
			'title' => $title,
			'courseId' => $courseId,
			'location' => 'Lokaal 1.12',
			'lifecycle' => 'scheduled',
		];
	}//end lesson()

	/**
	 * Group 3HV-B with Pieter as mentor and Dutch teacher; Sander teaches maths.
	 *
	 * @param list<array<string, mixed>> $sessions The lessons.
	 * @param array<string, array>       $tallies  Marks per lesson.
	 *
	 * @return array<string, mixed>
	 */
	private static function group(array $sessions, array $tallies=[]): array {
		return [
			'cohort' => ['id' => 'g1', 'name' => '3HV-B', 'mentorId' => 'pieter', 'learnerIds' => array_map(static fn (int $n): string => 'p' . $n, range(1, 27))],
			'sessions' => $sessions,
			'tallies' => $tallies,
			'subjectTeachers' => ['nl' => ['pieter'], 'wi' => ['sander'], 'ec' => ['eva']],
		];
	}//end group()

	/**
	 * Monday 5 October 2026 at the given time, Amsterdam.
	 *
	 * @param string $time H:i.
	 *
	 * @return DateTimeImmutable
	 */
	private static function at(string $time): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-05 ' . $time, new DateTimeZone('Europe/Amsterdam'));
	}//end at()

	/**
	 * Her own lessons only, a free hour between them, and the register state of each.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansen-at-the-break
	 */
	public function testSheSeesHerOwnLessonsWithWhatEachRegisterSays(): void {
		$group = self::group(
			sessions: [
				self::lesson(id: 's1', hour: 1, start: '08:30', end: '09:20', title: 'Nederlands', courseId: 'nl'),
				self::lesson(id: 's2', hour: 2, start: '09:20', end: '10:10', title: 'Wiskunde A', courseId: 'wi'),
				self::lesson(id: 's3', hour: 3, start: '10:30', end: '11:20', title: 'Economie', courseId: 'ec'),
				self::lesson(id: 's4', hour: 4, start: '11:20', end: '12:10', title: 'Nederlands', courseId: 'nl'),
				self::lesson(id: 's6', hour: 6, start: '13:30', end: '14:20', title: 'Mentoruur', courseId: null),
			],
			tallies: ['s1' => (new LessonFacts())->tally(
				marks: array_merge(
					array_fill(0, 25, ['status' => 'present']),
					[['status' => 'absent-excused', 'absenceReasonKind' => 'illness'], ['status' => 'late']]
				)
			)]
		);

		$rows = (new LessonsToday(l10n: $this->l10n()))->rows(groups: [$group], uid: 'pieter', now: self::at('10:15'));

		self::assertSame(['s1', 'free-2', 'free-3', 's4', 'free-5', 's6'], array_column($rows, 'id'));
		self::assertSame(['1', '2', '3', '4', '5', '6'], array_column($rows, 'hour'));
		self::assertSame('Nederlands · 3HV-B', $rows[0]['title']);
		self::assertSame('08:30 - 09:20', $rows[0]['time']);
		self::assertSame('filled', $rows[0]['state']);
		self::assertSame('Lokaal 1.12 · 25 present, 1 ill, 1 late', $rows[0]['line']);
		self::assertSame('Free period', $rows[2]['title']);
		self::assertSame('10:30 - 11:20', $rows[2]['time'], 'A free hour takes its time from her groups\' lesson in that hour.');
		self::assertSame('later', $rows[3]['state']);
		self::assertTrue($rows[3]['next']);
		self::assertSame('Lokaal 1.12 · 27 pupils · your next lesson', $rows[3]['line']);
		self::assertSame('Mentoruur · 3HV-B', $rows[5]['title'], 'The mentor hour is the mentor\'s.');
		self::assertFalse($rows[5]['next']);
	}//end testSheSeesHerOwnLessonsWithWhatEachRegisterSays()

	/**
	 * A lesson still to come that holds a test names it and reads Test; a filled one keeps its register state.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-sander-boss-so
	 */
	public function testALessonWithATestSaysSo(): void {
		$group = self::group(
			sessions: [
				self::lesson(id: 's1', hour: 1, start: '08:30', end: '09:20', title: 'Nederlands', courseId: 'nl'),
				self::lesson(id: 's5', hour: 5, start: '12:40', end: '13:30', title: 'Nederlands', courseId: 'nl'),
			],
			tallies: ['s1' => (new LessonFacts())->tally(marks: array_fill(0, 27, ['status' => 'present']))]
		);

		$rows = (new LessonsToday(l10n: $this->l10n()))->rows(
			groups: [$group],
			uid: 'pieter',
			now: self::at('10:15'),
			tests: ['s1' => 'Toets fictie', 's5' => 'SO spelling']
		);

		self::assertSame('filled', $rows[0]['state']);
		self::assertSame('Lokaal 1.12 · 27 present · Toets fictie', $rows[0]['line']);
		$last = $rows[array_key_last($rows)];
		self::assertSame('test', $last['state']);
		self::assertSame('Test', $last['stateLabel']);
		self::assertSame('Lokaal 1.12 · 27 pupils · SO spelling · your next lesson', $last['line']);
	}//end testALessonWithATestSaysSo()

	/**
	 * A lesson that started without marks is to fill in, and opens its roll call.
	 *
	 * @return void
	 */
	public function testAStartedLessonWithoutMarksIsToFillIn(): void {
		$group = self::group(sessions: [self::lesson(id: 's1', hour: 1, start: '08:30', end: '09:20', title: 'Nederlands', courseId: 'nl')]);

		$rows = (new LessonsToday(l10n: $this->l10n()))->rows(groups: [$group], uid: 'pieter', now: self::at('08:40'));

		self::assertSame('open', $rows[0]['state']);
		self::assertSame('To fill in', $rows[0]['stateLabel']);
		self::assertSame('/attendance/roll-call?cohortId=g1&date=2026-10-05&sessionId=s1', $rows[0]['fillPath']);
	}//end testAStartedLessonWithoutMarksIsToFillIn()

	/**
	 * A cancelled lesson is never to fill in and never the next one.
	 *
	 * @return void
	 */
	public function testACancelledLessonIsNotNext(): void {
		$cancelled = self::lesson(id: 's1', hour: 1, start: '08:30', end: '09:20', title: 'Nederlands', courseId: 'nl');
		$cancelled['lifecycle'] = 'cancelled';
		$group = self::group(sessions: [$cancelled, self::lesson(id: 's2', hour: 2, start: '09:20', end: '10:10', title: 'Nederlands', courseId: 'nl')]);

		$rows = (new LessonsToday(l10n: $this->l10n()))->rows(groups: [$group], uid: 'pieter', now: self::at('08:00'));

		self::assertSame('cancelled', $rows[0]['state']);
		self::assertSame('', $rows[0]['fillPath']);
		self::assertFalse($rows[0]['next']);
		self::assertTrue($rows[1]['next']);
	}//end testACancelledLessonIsNotNext()

	/**
	 * A cancelled lesson does not name its test and stays cancelled.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-sander-boss-so
	 */
	public function testACancelledLessonDoesNotNameItsTest(): void {
		$cancelled = self::lesson(id: 's5', hour: 5, start: '12:40', end: '13:30', title: 'Nederlands', courseId: 'nl');
		$cancelled['lifecycle'] = 'cancelled';
		$group = self::group(sessions: [$cancelled]);

		$rows = (new LessonsToday(l10n: $this->l10n()))->rows(groups: [$group], uid: 'pieter', now: self::at('08:00'), tests: ['s5' => 'SO spelling']);
		$row  = $rows[array_key_last($rows)];

		self::assertSame('cancelled', $row['state']);
		self::assertStringNotContainsString('SO spelling', $row['line']);
	}//end testACancelledLessonDoesNotNameItsTest()

	/**
	 * A group without subject teacher assignments is taught whole by its teachers; a cover is the substitute's.
	 *
	 * @return void
	 */
	public function testAGroupWithoutAssignmentsAndACover(): void {
		$group = self::group(sessions: [self::lesson(id: 's1', hour: null, start: '08:30', end: '15:00', title: '1A, maandag', courseId: 'c1')]);
		$group['subjectTeachers'] = [];
		$cover = self::group(sessions: [self::lesson(id: 's9', hour: 2, start: '09:20', end: '10:10', title: 'Wiskunde A', courseId: 'wi') + ['substituteTeacherId' => 'pieter']]);
		$cover['cohort']['name'] = '4HV-A';

		$rows = (new LessonsToday(l10n: $this->l10n()))->rows(groups: [$group, $cover], uid: 'pieter', now: self::at('07:00'));

		self::assertSame(['s1', 's9'], array_column($rows, 'id'));
		self::assertSame('', $rows[0]['hour']);
		self::assertSame('1A, maandag · 3HV-B', $rows[0]['title']);
		self::assertSame('Wiskunde A · 4HV-A', $rows[1]['title']);
	}//end testAGroupWithoutAssignmentsAndACover()

	/**
	 * The tally counts present, late, ill and other absences apart.
	 *
	 * @return void
	 */
	public function testTheTally(): void {
		$tally = (new LessonFacts())->tally(
			marks: [
				['status' => 'present'],
				['status' => 'left-early'],
				['status' => 'late'],
				['status' => 'absent-excused', 'absenceReasonKind' => 'illness'],
				['status' => 'absent-unexcused'],
				['status' => ''],
			]
		);

		self::assertSame(['marks' => 5, 'present' => 2, 'late' => 1, 'ill' => 1, 'absent' => 1], $tally);
	}//end testTheTally()

	/**
	 * An empty group shows no pupil count, an untitled lesson is named by its group,
	 * a title that names the group is kept, a textual lesson hour counts and absences are summed.
	 *
	 * @return void
	 */
	public function testTitlesHoursAndSummariesOfAnEmptyGroup(): void {
		$group = self::group(
			sessions: [
				['lessonHour' => '1'] + self::lesson(id: 's1', hour: null, start: '08:30', end: '09:20', title: '', courseId: 'nl'),
				self::lesson(id: 's2', hour: 2, start: '09:20', end: '10:10', title: 'Nederlands 3HV-B', courseId: 'nl'),
			],
			tallies: ['s1' => (new LessonFacts())->tally(marks: [['status' => 'present'], ['status' => 'absent-unexcused'], ['status' => 'absent-unexcused']])]
		);
		$group['cohort']['learnerIds'] = [];

		$rows = (new LessonsToday(l10n: $this->l10n()))->rows(groups: [$group], uid: 'pieter', now: self::at('09:30'));

		self::assertSame(['1', '2'], array_column($rows, 'hour'));
		self::assertSame(['3HV-B', 'Nederlands 3HV-B'], array_column($rows, 'title'));
		self::assertSame('Lokaal 1.12 · 1 present, 2 absent', $rows[0]['line']);
		self::assertSame('Lokaal 1.12', $rows[1]['line']);
		self::assertSame(2, (new LessonFacts())->hourOf(session: ['lessonHour' => '2']));
		self::assertNull((new LessonFacts())->hourOf(session: ['lessonHour' => '0']));
	}//end testTitlesHoursAndSummariesOfAnEmptyGroup()
}//end class
