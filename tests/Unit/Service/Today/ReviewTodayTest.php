<?php

/**
 * Unit tests for ReviewToday: the rows of Marking on a teacher's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\ReviewToday;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
 */
class ReviewTodayTest extends TestCase {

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
	 * Group 3HV-B of 27 pupils: Pieter teaches Nederlands, Sander Wiskunde A.
	 *
	 * @return array<string, mixed>
	 */
	private static function group(): array {
		return [
			'cohort' => ['id' => 'g1', 'name' => '3HV-B', 'mentorId' => 'pieter', 'learnerIds' => array_map(static fn (int $n): string => 'p' . $n, range(1, 27))],
			'subjectTeachers' => ['nl' => ['pieter'], 'wi' => ['sander']],
		];
	}//end group()

	/**
	 * An assignment of group g1.
	 *
	 * @param string $id        The id.
	 * @param string $title     The title.
	 * @param string $courseId  The course.
	 * @param string $dueAt     The deadline.
	 * @param string $lifecycle Its state.
	 *
	 * @return array<string, mixed>
	 */
	private static function assignment(string $id, string $title, string $courseId, string $dueAt, string $lifecycle='published'): array {
		return ['id' => $id, 'title' => $title, 'courseId' => $courseId, 'cohortId' => 'g1', 'dueAt' => $dueAt, 'lifecycle' => $lifecycle];
	}//end assignment()

	/**
	 * Hand-ins of one assignment.
	 *
	 * @param string $assignmentId The assignment.
	 * @param int    $count        How many.
	 * @param string $lifecycle    Their state.
	 * @param string $grade        A grade entry id, or ''.
	 * @param string $at           When they came in.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function handIns(string $assignmentId, int $count, string $lifecycle='submitted', string $grade='', string $at='2026-10-04T20:00:00+02:00'): array {
		$rows = [];
		for ($n = 0; $n < $count; $n++) {
			$rows[] = ['assignmentId' => $assignmentId, 'lifecycle' => $lifecycle, 'gradeEntryId' => $grade, 'submittedAt' => $at];
		}

		return $rows;
	}//end handIns()

	/**
	 * Her assignments only, with what came in, what she marked and what the deadline says.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-reading-reports
	 */
	public function testSheSeesWhatSheHasToMarkPerAssignment(): void {
		$now = new DateTimeImmutable('2026-10-05 10:15', new DateTimeZone('Europe/Amsterdam'));
		$assignments = [
			self::assignment(id: 'a1', title: 'Betoog', courseId: 'nl', dueAt: '2026-10-02T23:59:00+02:00', lifecycle: 'closed'),
			self::assignment(id: 'a2', title: 'Leesverslag', courseId: 'nl', dueAt: '2026-10-05T23:59:00+02:00'),
			self::assignment(id: 'a3', title: 'Opgaven 4.2', courseId: 'wi', dueAt: '2026-10-05T23:59:00+02:00'),
		];
		$submissions = array_merge(
			self::handIns(assignmentId: 'a1', count: 12, grade: 'g'),
			self::handIns(assignmentId: 'a1', count: 12, lifecycle: 'late'),
			self::handIns(assignmentId: 'a2', count: 4, at: '2026-10-05T07:10:00+02:00'),
			self::handIns(assignmentId: 'a2', count: 15),
			self::handIns(assignmentId: 'a2', count: 3, lifecycle: 'draft'),
			self::handIns(assignmentId: 'a3', count: 20)
		);

		$answer = (new ReviewToday(l10n: $this->l10n()))->rows(
			assignments: $assignments,
			submissions: $submissions,
			groups: [self::group()],
			uid: 'pieter',
			now: $now
		);
		$rows = $answer['rows'];

		self::assertSame(['a2', 'a1'], array_column($rows, 'id'), 'The latest deadline first; Sander\'s maths is not hers.');
		self::assertSame('Leesverslag · 3HV-B', $rows[0]['title']);
		self::assertSame('19 of 27 handed in · today is the last day', $rows[0]['line'], 'A draft is not handed in.');
		self::assertSame('0 of 19 marked', $rows[0]['done']);
		self::assertSame([19, 0], [$rows[0]['handedIn'], $rows[0]['marked']]);
		self::assertSame('24 of 27 handed in · deadline was vrijdag 2 oktober', $rows[1]['line']);
		self::assertSame('12 of 24 marked', $rows[1]['done']);
		self::assertSame(31, $answer['toMark']);
		self::assertSame(2, $answer['assignments']);
		self::assertSame(4, $answer['arrivedToday']);
		self::assertSame('4 came in today', $answer['arrivedLine']);
	}//end testSheSeesWhatSheHasToMarkPerAssignment()

	/**
	 * A published assignment with nothing in yet shows while it is due within a week; a marked-out one does not.
	 *
	 * @return void
	 */
	public function testAComingDeadlineShowsAndAFinishedOneDoesNot(): void {
		$now = new DateTimeImmutable('2026-10-05 10:15', new DateTimeZone('Europe/Amsterdam'));
		$assignments = [
			self::assignment(id: 'soon', title: 'Gedicht', courseId: 'nl', dueAt: '2026-10-09T17:00:00+02:00'),
			self::assignment(id: 'far', title: 'Profielwerkstuk', courseId: 'nl', dueAt: '2026-11-20T17:00:00+01:00'),
			self::assignment(id: 'done', title: 'Spelling', courseId: 'nl', dueAt: '2026-09-28T17:00:00+02:00', lifecycle: 'closed'),
			self::assignment(id: 'draft', title: 'Concept', courseId: 'nl', dueAt: '2026-10-06T17:00:00+02:00', lifecycle: 'draft'),
		];
		$submissions = self::handIns(assignmentId: 'done', count: 5, lifecycle: 'returned');

		$answer = (new ReviewToday(l10n: $this->l10n()))->rows(
			assignments: $assignments,
			submissions: $submissions,
			groups: [self::group()],
			uid: 'pieter',
			now: $now
		);

		self::assertSame(['soon'], array_column($answer['rows'], 'id'));
		self::assertSame('0 of 27 handed in · hand in by vrijdag 9 oktober', $answer['rows'][0]['line']);
		self::assertSame(0, $answer['toMark']);
		self::assertSame(0, $answer['assignments']);
		self::assertSame('nothing came in today', $answer['arrivedLine']);
	}//end testAComingDeadlineShowsAndAFinishedOneDoesNot()

	/**
	 * A closed assignment without a deadline that still holds hand-ins shows without a deadline line.
	 *
	 * @return void
	 */
	public function testAnAssignmentWithoutADeadlineSaysNothingAboutIt(): void {
		$now = new DateTimeImmutable('2026-10-05 10:15', new DateTimeZone('Europe/Amsterdam'));
		$assignment = self::assignment(id: 'open-ended', title: 'Portfolio', courseId: 'nl', dueAt: '', lifecycle: 'closed');

		$answer = (new ReviewToday(l10n: $this->l10n()))->rows(
			assignments: [$assignment],
			submissions: self::handIns(assignmentId: 'open-ended', count: 2),
			groups: [self::group()],
			uid: 'pieter',
			now: $now
		);

		self::assertSame(['open-ended'], array_column($answer['rows'], 'id'));
		self::assertSame('2 of 27 handed in', $answer['rows'][0]['line']);
	}//end testAnAssignmentWithoutADeadlineSaysNothingAboutIt()

	/**
	 * A second marker counts the hand-ins allocated to her on another group's assignment, less those she marked.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-anna-bakker-marks-the-betoog-of-3hv-b-as-second-marker
	 */
	public function testASecondMarkerCountsTheHandInsAllocatedToHer(): void {
		$now = new DateTimeImmutable('2026-10-08 10:15', new DateTimeZone('Europe/Amsterdam'));
		$assignment = self::assignment(id: 'betoog', title: 'Betoog schrijven', courseId: 'nl', dueAt: '2026-10-09T17:00:00+02:00');
		$submissions = [];
		for ($n = 1; $n <= 14; $n++) {
			$submissions[] = [
				'id' => 's' . $n, 'assignmentId' => 'betoog', 'lifecycle' => 'submitted', 'gradeEntryId' => '',
				'submittedAt' => '2026-10-06T20:00:00+02:00', 'markerIds' => ['pieter', 'anna'],
			];
		}

		$submissions[] = ['id' => 's15', 'assignmentId' => 'betoog', 'lifecycle' => 'submitted', 'markerIds' => ['pieter']];
		$marks = [
			['submissionId' => 's1', 'markerId' => 'anna', 'lifecycle' => 'submitted'],
			['submissionId' => 's2', 'markerId' => 'anna', 'lifecycle' => 'draft'],
			['submissionId' => 's3', 'markerId' => 'pieter', 'lifecycle' => 'submitted'],
		];
		$cohort = self::group()['cohort'];

		$anna = (new ReviewToday(l10n: $this->l10n()))->rows(
			assignments: [$assignment],
			submissions: $submissions,
			groups: [],
			uid: 'anna',
			now: $now,
			marks: $marks,
			cohorts: ['g1' => $cohort]
		);

		self::assertSame(['betoog'], array_column($anna['rows'], 'id'), 'Not her group, yet allocated to her as a marker.');
		self::assertSame('Betoog schrijven · 3HV-B', $anna['rows'][0]['title']);
		self::assertSame('1 of 14 marked', $anna['rows'][0]['done'], 'Only hand-ins naming her; a draft mark is not marked.');
		self::assertSame(13, $anna['toMark']);

		$sander = (new ReviewToday(l10n: $this->l10n()))->rows(
			assignments: [$assignment],
			submissions: $submissions,
			groups: [self::group()],
			uid: 'sander',
			now: $now,
			marks: $marks
		);
		self::assertSame(0, $sander['toMark'], 'Neither her course nor allocated to her.');

		$pieter = (new ReviewToday(l10n: $this->l10n()))->rows(
			assignments: [$assignment],
			submissions: $submissions,
			groups: [self::group()],
			uid: 'pieter',
			now: $now,
			marks: $marks
		);
		self::assertSame(15, $pieter['toMark'], 'Her own assignment counts as before: a grade or a return marks a hand-in.');
	}//end testASecondMarkerCountsTheHandInsAllocatedToHer()
}//end class
