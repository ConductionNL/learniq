<?php

/**
 * Tests for LessonFacts: the mark tally, lesson ownership and lesson hour.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\LessonFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LessonFacts.
 */
#[CoversClass(\OCA\Learniq\Service\Today\LessonFacts::class)]
class LessonFactsTest extends TestCase {

	/**
	 * Marks count by kind; early leavers are present and an unset status is skipped.
	 *
	 * @return void
	 */
	public function testTallyCountsEachMarkKind(): void {
		$marks = [
			'a' => ['status' => 'present'],
			'b' => ['status' => 'left-early'],
			'c' => ['status' => 'late'],
			'd' => ['status' => 'absent', 'absenceReasonKind' => 'illness'],
			'e' => ['status' => 'absent', 'absenceReasonKind' => 'other'],
			'f' => ['status' => 'absent'],
			'g' => ['status' => ''],
			'h' => [],
		];

		self::assertSame(
			['marks' => 6, 'present' => 2, 'late' => 1, 'ill' => 1, 'absent' => 2],
			(new LessonFacts())->tally($marks)
		);
	}

	/**
	 * A lesson without marks tallies to zero.
	 *
	 * @return void
	 */
	public function testTallyOfNoMarksIsZero(): void {
		self::assertSame(
			['marks' => 0, 'present' => 0, 'late' => 0, 'ill' => 0, 'absent' => 0],
			(new LessonFacts())->tally([])
		);
	}

	/**
	 * The substitute teacher owns the lesson whatever the group says.
	 *
	 * @return void
	 */
	public function testSubstituteOwnsTheLesson(): void {
		$facts = new LessonFacts();
		$session = ['substituteTeacherId' => 'sub', 'courseId' => 'c1'];
		$group = ['subjectTeachers' => ['c1' => ['other']]];

		self::assertTrue($facts->isHers($session, $group, 'sub'));
		self::assertFalse($facts->isHers($session, $group, 'third'));
	}

	/**
	 * A course lesson belongs to the course's subject teachers, or to everyone when none are set.
	 *
	 * @return void
	 */
	public function testCourseLessonFollowsSubjectTeachers(): void {
		$facts = new LessonFacts();
		$session = ['courseId' => 'c1'];

		self::assertTrue($facts->isHers($session, ['subjectTeachers' => ['c1' => ['anna']]], 'anna'));
		self::assertFalse($facts->isHers($session, ['subjectTeachers' => ['c1' => ['anna']]], 'bram'));
		self::assertFalse($facts->isHers($session, ['subjectTeachers' => ['c2' => ['bram']]], 'bram'));
		self::assertTrue($facts->isHers($session, [], 'bram'));
	}

	/**
	 * A lesson without a course is the mentor's, or everyone's when no subject teachers are set.
	 *
	 * @return void
	 */
	public function testLessonWithoutCourseBelongsToTheMentor(): void {
		$facts = new LessonFacts();
		$group = ['subjectTeachers' => ['c1' => ['anna']], 'cohort' => ['mentorId' => 'mia']];

		self::assertTrue($facts->isHers([], $group, 'mia'));
		self::assertFalse($facts->isHers([], $group, 'anna'));
		self::assertTrue($facts->isHers([], ['cohort' => ['mentorId' => 'mia']], 'anna'));
	}

	/**
	 * The hour is a positive int, or a digit string; anything else is none.
	 *
	 * @return void
	 */
	public function testHourOfReadsPositiveHoursOnly(): void {
		$facts = new LessonFacts();

		self::assertSame(3, $facts->hourOf(['lessonHour' => 3]));
		self::assertSame(4, $facts->hourOf(['lessonHour' => '4']));
		self::assertNull($facts->hourOf(['lessonHour' => 0]));
		self::assertNull($facts->hourOf(['lessonHour' => '0']));
		self::assertNull($facts->hourOf(['lessonHour' => 'x']));
		self::assertNull($facts->hourOf(['lessonHour' => 2.5]));
		self::assertNull($facts->hourOf([]));
	}
}
