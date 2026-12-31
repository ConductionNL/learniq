<?php

/**
 * AbsenceFinder unit tests: the pupils missing from a teacher's lessons of today.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\AbsenceFinder;
use OCA\Learniq\Service\Today\LessonFacts;
use OCA\Learniq\Service\Today\RowValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Her lessons of a group, and who missed them by mark or by report.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
 */
#[CoversClass(AbsenceFinder::class)]
#[CoversTrait(RowValues::class)]
#[UsesClass(LessonFacts::class)]
class AbsenceFinderTest extends TestCase {

	/**
	 * Her lessons skip cancelled ones and other teachers' lessons, ordered by start.
	 *
	 * @return void
	 */
	public function testLessonsOfAreHersInOrder(): void {
		$group = [
			'subjectTeachers' => ['math' => ['anna'], 'art' => ['bram']],
			'sessions'        => [
				['id' => 's3', 'courseId' => 'math', 'startsAt' => '2026-03-02T11:00:00Z'],
				['id' => 's1', 'courseId' => 'math', 'startsAt' => '2026-03-02T09:00:00Z'],
				['id' => 's2', 'courseId' => 'math', 'startsAt' => '2026-03-02T10:00:00Z', 'lifecycle' => 'cancelled'],
				['id' => 's4', 'courseId' => 'art', 'startsAt' => '2026-03-02T08:00:00Z'],
			],
		];

		$lessons = (new AbsenceFinder())->lessonsOf(group: $group, uid: 'anna');

		self::assertSame(['s1', 's3'], array_column($lessons, 'id'));
		self::assertSame([], (new AbsenceFinder())->lessonsOf(group: [], uid: 'anna'));
	}//end testLessonsOfAreHersInOrder()

	/**
	 * A mark that says absent finds the pupil; present, late, left-early and empty do not.
	 *
	 * @return void
	 */
	public function testCollectFindsPupilsByMark(): void {
		$group   = [
			'cohort' => ['id' => 'c1'],
			'marks'  => [
				's1' => [
					'anna' => ['status' => 'absent'],
					'bram' => ['status' => 'present'],
					'cas'  => ['status' => 'late'],
					'dirk' => ['status' => ''],
					'eva'  => ['status' => 'ill'],
				],
				's2' => ['anna' => ['status' => 'ill']],
			],
		];
		$lessons = [
			['id' => 's1', 'startsAt' => '09:00', 'lessonHour' => 1],
			['id' => 's2', 'startsAt' => '10:00', 'lessonHour' => '2'],
		];

		$found = (new AbsenceFinder())->collect(found: [], group: $group, lessons: $lessons);

		self::assertSame(['anna', 'eva'], array_keys($found));
		self::assertSame('09:00', $found['anna']['order']);
		self::assertSame(1, $found['anna']['hour']);
		self::assertSame(['status' => 'absent'], $found['anna']['mark']);
		self::assertNull($found['anna']['report']);
		self::assertSame(['id' => 'c1'], $found['eva']['cohort']);
	}//end testCollectFindsPupilsByMark()

	/**
	 * A report covering the lesson hour finds the pupil or adds to a mark; others are skipped.
	 *
	 * @return void
	 */
	public function testCollectFindsPupilsByReport(): void {
		$group   = [
			'marks'      => ['s1' => ['anna' => ['status' => 'absent']]],
			'reportRows' => [
				'anna' => ['id' => 'r-anna'],
				'bram' => ['id' => 'r-bram', 'fromLessonHour' => 3, 'toLessonHour' => 4],
				'cas'  => ['id' => 'r-cas', 'fromLessonHour' => '3'],
				'dirk' => ['id' => 'r-dirk', 'fromLessonHour' => 1, 'toLessonHour' => 2],
			],
		];
		$lessons = [['id' => 's1', 'startsAt' => '11:00', 'lessonHour' => 3]];

		$found = (new AbsenceFinder())->collect(found: [], group: $group, lessons: $lessons);

		self::assertSame(['anna', 'bram', 'cas'], array_keys($found));
		self::assertSame(['status' => 'absent'], $found['anna']['mark']);
		self::assertSame('r-anna', $found['anna']['report']['id']);
		self::assertNull($found['bram']['mark']);
		self::assertSame('r-bram', $found['bram']['report']['id']);
		self::assertSame('r-cas', $found['cas']['report']['id']);
		self::assertSame([], $found['cas']['cohort']);
	}//end testCollectFindsPupilsByReport()

	/**
	 * A pupil already found keeps the first report, and a lesson without an hour takes any report.
	 *
	 * @return void
	 */
	public function testCollectKeepsTheFirstReport(): void {
		$found   = ['anna' => ['order' => '08:00', 'cohort' => [], 'mark' => null, 'hour' => null, 'report' => ['id' => 'first']]];
		$group   = ['reportRows' => ['anna' => ['id' => 'second', 'fromLessonHour' => 5]]];
		$lessons = [['uuid' => 's9', 'startsAt' => '12:00']];

		$result = (new AbsenceFinder())->collect(found: $found, group: $group, lessons: $lessons);

		self::assertSame('first', $result['anna']['report']['id']);
		self::assertSame('08:00', $result['anna']['order']);
	}//end testCollectKeepsTheFirstReport()
}//end class
