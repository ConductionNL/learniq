<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use DateTimeZone;
use OCA\Learniq\Service\Pupil\PupilFigures;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The key figures at the top of a pupil's page (board vaartveld/LqDetail).
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilFiguresTest extends TestCase {

	/**
	 * Words that fill their placeholders, in English, for a Dutch locale.
	 *
	 * @return IL10N
	 */
	private function words(): IL10N {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $other, int $count): string {
				$form = $other;
				if ($count === 1) {
					$form = $one;
				}

				return str_replace('%n', (string)$count, $form);
			}
		);
		$l10n->method('getLocaleCode')->willReturn('nl_NL');
		return $l10n;
	}//end words()

	/**
	 * A published grade.
	 *
	 * @param string $subject The course name.
	 * @param float  $value   The grade.
	 * @param float  $weight  Its weight.
	 *
	 * @return array<string, mixed>
	 */
	private static function grade(string $subject, float $value, float $weight=1.0): array {
		return ['courseName' => $subject, 'value' => $value, 'weight' => $weight, 'lifecycle' => 'published'];
	}//end grade()

	/**
	 * The average, the subjects that are sufficient, present this year and the last late day.
	 *
	 * @return void
	 */
	public function testTheFiguresReadAsTheBoard(): void {
		$grades = [
			self::grade(subject: 'Nederlands', value: 7.0),
			self::grade(subject: 'Engels', value: 7.1),
			self::grade(subject: 'Wiskunde A', value: 5.0),
			self::grade(subject: 'Wiskunde A', value: 5.6, weight: 2.0),
			['courseName' => 'Economie', 'value' => 3.0, 'lifecycle' => 'draft'],
			['courseName' => 'Lichamelijke opvoeding', 'value' => 2.0, 'lifecycle' => 'published', 'gradeScaleId' => 'band'],
		];
		$late = [
			['markedAt' => '2026-09-14T07:40:00+00:00'],
			['markedAt' => '2026-09-28T07:35:00+00:00'],
		];

		$figures = (new PupilFigures())->figuresOf(
			grades: $grades,
			summary: ['absentDays' => 1, 'lateCount' => 2],
			schoolDays: 50,
			lateMarks: $late,
			l10n: $this->words(),
			zone: new DateTimeZone('Europe/Amsterdam'),
			skipScales: ['band']
		);

		$this->assertSame(expected: 6.1, actual: $figures['average']);
		$this->assertSame(expected: '2 of 3 subjects sufficient', actual: $figures['averageLine']);
		$this->assertSame(expected: 98, actual: $figures['presentPercent']);
		$this->assertSame(expected: '1 day absent', actual: $figures['presentLine']);
		$this->assertSame(expected: 2, actual: $figures['lateCount']);
		$this->assertSame(expected: 'last on ma 28 sep', actual: $figures['lateLine']);
		$this->assertSame(
			expected: [
				['subject' => 'Engels', 'average' => 7.1, 'averageText' => '7,1', 'scale' => 10, 'below' => ''],
				['subject' => 'Nederlands', 'average' => 7.0, 'averageText' => '7,0', 'scale' => 10, 'below' => ''],
				['subject' => 'Wiskunde A', 'average' => 5.4, 'averageText' => '5,4', 'scale' => 10, 'below' => 'below'],
			],
			actual: $figures['subjects']
		);
	}//end testTheFiguresReadAsTheBoard()

	/**
	 * A pupil without grades, absence or lateness reads so.
	 *
	 * @return void
	 * @spec   openspec/specs/pupil-dossier/spec.md#scenario-a-vo-pupils-key-figures-as-board-vaartveldlqdetail-draws-them
	 */
	public function testAPupilWithoutRecords(): void {
		$figures = (new PupilFigures())->figuresOf(
			grades: [],
			summary: null,
			schoolDays: null,
			lateMarks: [],
			l10n: $this->words(),
			zone: new DateTimeZone('Europe/Amsterdam')
		);

		$this->assertNull(actual: $figures['average']);
		$this->assertSame(expected: '', actual: $figures['averageLine']);
		$this->assertNull(actual: $figures['presentPercent']);
		$this->assertSame(expected: 'No days absent', actual: $figures['presentLine']);
		$this->assertSame(expected: 0, actual: $figures['lateCount']);
		$this->assertSame(expected: '', actual: $figures['lateLine']);
		$this->assertSame(expected: [], actual: $figures['subjects']);
	}//end testAPupilWithoutRecords()
	/**
	 * Open homework counts her published work due today or earlier that she
	 * did not hand in, and names the open work due last.
	 *
	 * @return void
	 */
	public function testOpenHomeworkCountsWorkDueThatSheDidNotHandIn(): void {
		$me = 'profile-noor';
		$work = static fn (string $id, string $title, string $due, string $lifecycle='published', array $refs=['profile-noor']): array => [
			'id' => $id, 'title' => $title, 'dueAt' => $due, 'lifecycle' => $lifecycle, 'learnerRefs' => $refs,
		];
		$assignments = [
			$work(id: 'a1', title: 'Leesverslag inleveren', due: '2026-10-05T08:30:00+02:00'),
			$work(id: 'a2', title: 'Hoofdstuk 2, opgave 8 tot en met 15', due: '2026-10-02T08:30:00+02:00'),
			$work(id: 'a3', title: 'Betoog schrijven', due: '2026-10-01T17:00:00+02:00'),
			$work(id: 'a4', title: 'Practicumverslag cellen', due: '2026-10-16T17:00:00+02:00'),
			$work(id: 'a5', title: 'Concept', due: '2026-10-01T17:00:00+02:00', lifecycle: 'draft'),
			$work(id: 'a6', title: 'Andere klas', due: '2026-10-01T17:00:00+02:00', refs: ['profile-other']),
			['id' => 'a7', 'title' => 'Toets tijdvak 3 en 4', 'dueAt' => '2026-10-05T08:30:00+02:00', 'lifecycle' => 'published', 'learnerRefs' => ['profile-noor'], 'curriculumPlanComponentId' => 'toets-t34'],
		];
		$submissions = [
			['assignmentId' => 'a3', 'lifecycle' => 'submitted'],
			['assignmentId' => 'a2', 'lifecycle' => 'draft'],
		];
		$zone = new DateTimeZone('Europe/Amsterdam');

		$today = (new PupilFigures())->homework(assignments: $assignments, submissions: $submissions, profileId: $me, today: '2026-10-05', zone: $zone, l10n: $this->words());
		self::assertSame(2, $today['openHomework']);
		self::assertSame('Leesverslag inleveren, today', $today['homeworkLine']);

		$later = (new PupilFigures())->homework(assignments: [$assignments[1]], submissions: [], profileId: $me, today: '2026-10-05', zone: $zone, l10n: $this->words());
		self::assertSame(1, $later['openHomework']);
		self::assertStringStartsWith('Hoofdstuk 2, opgave 8 tot en met 15, since ', $later['homeworkLine']);

		$none = (new PupilFigures())->homework(assignments: $assignments, submissions: [['assignmentId' => 'a1', 'lifecycle' => 'late'], ['assignmentId' => 'a2', 'lifecycle' => 'returned'], ['assignmentId' => 'a3', 'lifecycle' => 'submitted']], profileId: $me, today: '2026-10-05', zone: $zone, l10n: $this->words());
		self::assertSame(0, $none['openHomework']);
		self::assertSame('Nothing open', $none['homeworkLine']);
	}//end testOpenHomeworkCountsWorkDueThatSheDidNotHandIn()

	/**
	 * A grade without a course name counts under its course id, one with neither is left out.
	 *
	 * @return void
	 */
	public function testSubjectAveragesFallBackToTheCourseId(): void {
		$averages = (new PupilFigures())->subjectAverages(grades: [
			['courseName' => ' ', 'courseId' => 'course-nl', 'value' => 6.0, 'lifecycle' => 'published'],
			['courseId' => 'course-nl', 'value' => 8.0, 'lifecycle' => 'published'],
			['courseName' => 'Engels', 'value' => 7.0, 'lifecycle' => 'published'],
			['value' => 1.0, 'lifecycle' => 'published'],
		]);

		self::assertSame(['course-nl' => 7.0, 'Engels' => 7.0], $averages);
	}//end testSubjectAveragesFallBackToTheCourseId()

	/**
	 * Work without a readable due date is no open homework.
	 *
	 * @return void
	 */
	public function testWorkWithoutADueDateIsNotOpen(): void {
		$assignments = [
			['id' => 'a1', 'title' => 'Zonder datum', 'lifecycle' => 'published', 'learnerRefs' => ['profile-noor']],
			['id' => 'a2', 'title' => 'Onleesbaar', 'dueAt' => 'not a date', 'lifecycle' => 'published', 'learnerRefs' => ['profile-noor']],
		];

		$homework = (new PupilFigures())->homework(assignments: $assignments, submissions: [], profileId: 'profile-noor', today: '2026-10-05', zone: new DateTimeZone('Europe/Amsterdam'), l10n: $this->words());

		self::assertSame(0, $homework['openHomework']);
		self::assertSame('Nothing open', $homework['homeworkLine']);
	}//end testWorkWithoutADueDateIsNotOpen()
}//end class
