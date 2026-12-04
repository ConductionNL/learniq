<?php

/**
 * Unit tests for AbsentToday: the rows of Absent in my lessons on a teacher's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\AbsentToday;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
 */
class AbsentTodayTest extends TestCase {

	/**
	 * An IL10N that fills placeholders and speaks Dutch dates.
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
			static fn (string $singular, string $plural, int $count): string => str_replace('%n', (string)$count, ($count === 1 ? $singular : $plural))
		);
		$l10n->method('getLanguageCode')->willReturn('nl');
		return $l10n;
	}//end l10n()

	/**
	 * A lesson on Monday 5 October 2026.
	 *
	 * @param string      $id       The id.
	 * @param int         $hour     The lesson hour.
	 * @param string      $start    Start (H:i).
	 * @param string|null $courseId The course.
	 *
	 * @return array<string, mixed>
	 */
	private static function lesson(string $id, int $hour, string $start, ?string $courseId): array {
		return ['id' => $id, 'lessonHour' => $hour, 'startsAt' => '2026-10-05T' . $start . ':00+02:00', 'courseId' => $courseId, 'lifecycle' => 'scheduled'];
	}//end lesson()

	/**
	 * Monday 5 October 2026, 10:15, Amsterdam.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-05 10:15', new DateTimeZone('Europe/Amsterdam'));
	}//end now()

	/**
	 * Group 3HV-B: Pieter teaches Nederlands in the 1st hour, Sander Wiskunde A in the 2nd.
	 *
	 * @param array<string, array<string, mixed>> $marks   Marks of the 1st hour by pupil.
	 * @param array<string, array<string, mixed>> $reports Reports by pupil.
	 *
	 * @return array<string, mixed>
	 */
	private static function group(array $marks, array $reports): array {
		return [
			'cohort' => ['id' => 'g1', 'name' => '3HV-B', 'learnerIds' => ['daan', 'lotte', 'tim', 'noor']],
			'sessions' => [
				self::lesson(id: 's1', hour: 1, start: '08:30', courseId: 'nl'),
				self::lesson(id: 's2', hour: 2, start: '09:20', courseId: 'wi'),
			],
			'marks' => ['s1' => $marks],
			'reportRows' => $reports,
			'subjectTeachers' => ['nl' => ['pieter'], 'wi' => ['sander']],
		];
	}//end group()

	/**
	 * The pupils' profiles.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function profiles(): array {
		return [
			'daan' => ['givenName' => 'Daan', 'familyName' => 'Visser', 'parentIds' => ['ouder-daan']],
			'lotte' => ['fullName' => 'Lotte de Jong'],
			'tim' => ['givenName' => 'Tim', 'familyName' => 'Bos'],
			'noor' => ['givenName' => 'Noor', 'familyName' => 'Bakker'],
		];
	}//end profiles()

	/**
	 * A report today by a parent, an unreported absence in her lesson, and a report for another teacher's hour.
	 *
	 * @return void
	 */
	public function testSheSeesWhoMissesHerLessonsAndWhy(): void {
		$group = self::group(
			marks: [
				'daan' => ['status' => 'absent-excused', 'absenceReasonKind' => 'illness'],
				'tim' => ['status' => 'absent-unexcused'],
				'noor' => ['status' => 'present'],
			],
			reports: [
				'daan' => ['learnerId' => 'daan', 'submittedBy' => 'ouder-daan', 'reasonKind' => 'illness', 'dateFrom' => '2026-10-05', 'dateTo' => '2026-10-05', 'lifecycle' => 'approved', '@self' => ['created' => '2026-10-05T07:48:00+02:00']],
				'lotte' => ['learnerId' => 'lotte', 'reasonKind' => 'medical-appointment', 'reason' => 'Tandarts', 'dateFrom' => '2026-10-05', 'dateTo' => '2026-10-05', 'fromLessonHour' => 2, 'toLessonHour' => 2, 'lifecycle' => 'approved'],
			]
		);

		$answer = (new AbsentToday(l10n: $this->l10n()))->rows(groups: [$group], profiles: self::profiles(), uid: 'pieter', now: self::now());

		self::assertSame(['daan', 'tim'], array_column($answer['rows'], 'id'), 'Lotte\'s report covers only Sander\'s hour.');
		self::assertSame('Daan Visser · 3HV-B', $answer['rows'][0]['who']);
		self::assertSame('Ill · reported by a parent at 07:48', $answer['rows'][0]['why']);
		self::assertSame('Absent without a report in lesson hour 1', $answer['rows'][1]['why']);
		self::assertSame(2, $answer['absent']);
		self::assertSame(4, $answer['pupils']);
		self::assertSame('of 4 pupils', $answer['pupilsLine']);
	}//end testSheSeesWhoMissesHerLessonsAndWhy()

	/**
	 * A day report reads with its hours, in advance; an illness from before today says since when.
	 *
	 * @return void
	 */
	public function testAReportInAdvanceAndAnIllnessSinceFriday(): void {
		$group = self::group(
			marks: [],
			reports: [
				'lotte' => ['learnerId' => 'lotte', 'reasonKind' => 'medical-appointment', 'reason' => 'Tandarts', 'dateFrom' => '2026-10-05', 'dateTo' => '2026-10-05', 'fromLessonHour' => 1, 'toLessonHour' => 1, 'lifecycle' => 'approved', 'created' => '2026-09-30T19:00:00+02:00'],
				'tim' => ['learnerId' => 'tim', 'reasonKind' => 'illness', 'dateFrom' => '2026-10-02', 'dateTo' => null, 'lifecycle' => 'submitted', 'created' => '2026-10-02T08:00:00+02:00'],
			]
		);

		$answer = (new AbsentToday(l10n: $this->l10n()))->rows(groups: [$group], profiles: self::profiles(), uid: 'pieter', now: self::now());

		self::assertSame(['lotte', 'tim'], array_column($answer['rows'], 'id'), 'One lesson, so by name.');
		self::assertSame('Tandarts in lesson hour 1 · reported in advance', $answer['rows'][0]['why']);
		self::assertSame('Ill since vrijdag', $answer['rows'][1]['why']);
	}//end testAReportInAdvanceAndAnIllnessSinceFriday()

	/**
	 * Nobody shows for a teacher without a lesson in the group today.
	 *
	 * @return void
	 */
	public function testNoLessonOfHersNoRows(): void {
		$group = self::group(marks: ['tim' => ['status' => 'absent-unexcused']], reports: []);

		$answer = (new AbsentToday(l10n: $this->l10n()))->rows(groups: [$group], profiles: self::profiles(), uid: 'eva', now: self::now());

		self::assertSame([], $answer['rows']);
		self::assertSame(0, $answer['pupils']);
		self::assertSame('of 0 pupils', $answer['pupilsLine']);
	}//end testNoLessonOfHersNoRows()
}//end class
