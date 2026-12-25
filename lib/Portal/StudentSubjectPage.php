<?php

/**
 * Learniq: one subject's grades, for the pupil (board vaartveld/Detail).
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * Her subjects, one current final grade each, and the page of one subject:
 * her average, what the next test does in sentences (D-4: a sentence instead
 * of a calculator), her marks with the test and the date, how the average is
 * worked out, her homework for that subject, its support lessons with
 * their sign-up and a message to the teacher of that subject. Plain declarations: no
 * portaliq imports, no I/O. The final grade carries every figure; the
 * roll-up writes them (SubjectStanding).
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
 */
class StudentSubjectPage {

	/**
	 * The page id.
	 *
	 * @var string
	 */
	public const PAGE = 'studentSubject';

	/**
	 * The collection id.
	 *
	 * @var string
	 */
	public const COLLECTION = 'studentSubjects';

	/**
	 * The figures a sentence on the page reads.
	 *
	 * @var array<int, string>
	 */
	private const STANDING_FIELDS = [
		'weightedSum',
		'weightTotal',
		'passMark',
		'nextTestName',
		'nextTestWeight',
		'nextTestDueAt',
		'markNeeded',
		'ifLowerMark',
		'ifLowerAverage',
		'ifMark',
		'ifAverage',
		'ifHigherMark',
		'ifHigherAverage',
	];

	/**
	 * The support lessons of the open subject, one row per coming lesson
	 * (studentElectiveLessons) of her groups' open offers whose subject is
	 * this one: the date, the room, the places left and the sign-up for
	 * that date; a full lesson says so instead (board vaartveld/Detail:
	 * "Inschrijven voor dinsdag 6 oktober", "Deze steunles is vol").
	 *
	 * @var array<string, mixed>
	 */
	public const SUPPORT_LESSONS = [
		'type' => 'collection',
		'label' => 'Support lessons',
		'collection' => StudentSelfBooking::LESSONS_COLLECTION,
		'recordField' => 'courseId',
		'recordKey' => 'courseId',
		'sort' => ['field' => 'startsAt', 'direction' => 'asc'],
		// One row per date, titled by its day ("Dinsdag 6 oktober"), the
		// lesson's own name above it, the places left under it, the sign-up
		// as its button and, on a full lesson, the note beside it.
		'display' => 'rows',
		'titleDateField' => 'startsAt',
		'overlineFields' => ['title'],
		'subtitleField' => 'placesLeftLine',
		'statusNoteField' => 'note',
	];

	/**
	 * "Een vraag over een cijfer of over de stof? Stuur meneer Demir een
	 * bericht": the messages page opened with the teacher of this subject
	 * chosen (portaliq cta `messageTo`; the final grade carries teacherRef).
	 *
	 * @var array<string, mixed>
	 */
	public const MESSAGE_TEACHER = [
		'type' => 'cta',
		'route' => '/mijn/messages',
		'groupHeading' => 'A question about a grade or the material?',
		'label' => 'Send {teacherName} a message',
		'labelWhenEmpty' => 'Send a message',
		'messageTo' => 'teacherRef',
	];

	/**
	 * The fields written as a mark, one decimal in the page's language (6,0).
	 *
	 * @var array<int, string>
	 */
	private const MARKS = [
		'value',
		'markNeeded',
		'ifLowerMark',
		'ifLowerAverage',
		'ifMark',
		'ifAverage',
		'ifHigherMark',
		'ifHigherAverage',
		'weightedSum',
	];

	/**
	 * Her current final grade per subject. Last year's final grades are not
	 * current (the roll-up marks the one it wrote last), so each subject is
	 * listed once.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
	 */
	public function collection(): array {
		return [
			'id' => self::COLLECTION,
			'register' => 'learniq',
			'schema' => 'final-grade',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'learnerRef',
			'label' => 'My subjects',
			// Its page is the subject page below, not a default list page.
			'listable' => false,
			'minTrust' => 'low',
			'filter' => ['current' => true],
			'fields' => array_merge(['learnerRef', 'courseId', 'courseName', 'teacherName', 'teacherRef', 'value', 'passed'], self::STANDING_FIELDS),
			'columns' => [
				['field' => 'courseName', 'label' => 'Subject'],
				['field' => 'value', 'label' => 'Average'],
			],
		];
	}//end collection()

	/**
	 * The subject page, out of the menu: opened from her grades.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
	 */
	public function page(): array {
		return [
			'id' => self::PAGE,
			'label' => 'Grades',
			'menu' => false,
			// The subject is the page's heading (vaartveld/Detail: "Wiskunde A").
			'record' => ['collection' => self::COLLECTION, 'titleFields' => ['courseName'], 'heading' => 'record'],
			'blocks' => array_merge($this->standingBlocks(), $this->gradeBlocks(), $this->aheadBlocks()),
		];
	}//end page()

	/**
	 * The subject's own row, the way back and the two sentences on the average and the next test.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function standingBlocks(): array {
		return [
			[
				'type' => 'collection',
				'collection' => self::COLLECTION,
				'display' => 'rows',
				'titleFields' => ['courseName'],
				'statusField' => 'value',
			],
			['type' => 'cta', 'page' => 'studentGrades', 'label' => 'Back to all grades'],
			$this->sentences(template: 'Your average is {value}. With a {markNeeded} on the next test you pass again.'),
			$this->sentences(
				template: 'Your next test is {nextTestName} and counts {nextTestWeight} times. It is on {nextTestDueAt}. '
					.'If you get a {ifLowerMark}, your average is {ifLowerAverage}. '
					.'If you get a {ifMark}, your average is {ifAverage}. '
					.'If you get a {ifHigherMark}, your average is {ifHigherAverage}.'
			),
		];
	}//end standingBlocks()

	/**
	 * Her grades in this subject and how the average is worked out from them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function gradeBlocks(): array {
		return [
			[
				'type' => 'collection',
				'label' => 'Your grades',
				'collection' => 'studentGrades',
				'recordField' => 'courseId',
				'recordKey' => 'courseId',
				'display' => 'rows',
				'titleFields' => ['componentLabel'],
				'overlineDateField' => 'gradedAt',
				'statusField' => 'value',
				'sort' => ['field' => 'gradedAt', 'direction' => 'asc'],
			],
			$this->sentences(
				template: 'This is how we work it out: your grades, each as often as it counts, add up to {weightedSum}. '
					.'Divided by {weightTotal} that is {value}.'
			),
		];
	}//end gradeBlocks()

	/**
	 * What comes up in this subject: homework and tests, support lessons, a message to the teacher.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function aheadBlocks(): array {
		return [
			// "Wat komt eraan": her homework and tests of this subject, all of them.
			array_merge(
				array_diff_key(StudentHomework::ROWS, ['limit' => true]),
				['label' => 'Coming up', 'recordField' => 'courseId', 'recordKey' => 'courseId']
			),
			// "Steunles wiskunde": the coming lessons of this subject's
			// support lessons for her groups, one sign-up per date.
			self::SUPPORT_LESSONS,
			// "Stuur meneer Demir een bericht": to the teacher of this subject.
			self::MESSAGE_TEACHER,
		];
	}//end aheadBlocks()

	/**
	 * A text block filled from the open subject, its figures written as marks.
	 *
	 * @param string $template The sentences.
	 *
	 * @return array<string, mixed>
	 */
	private function sentences(string $template): array {
		return ['type' => 'richText', 'template' => $template, 'marks' => self::MARKS];
	}//end sentences()
}//end class
