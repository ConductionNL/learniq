<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\OwnTimetableCohorts;
use OCA\Learniq\Service\TimetableDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A user's own cohorts: listed as teacher or learner, or enrolled.
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-user-opens-another-timetable-the-school-allows
 */
#[CoversClass(\OCA\Learniq\Service\OwnTimetableCohorts::class)]
class OwnTimetableCohortsTest extends TestCase {

	/**
	 * Build the service over a directory holding the given cohorts and enrolments.
	 *
	 * @param array<int,array<string,mixed>> $cohorts    The cohort rows.
	 * @param array<int,array<string,mixed>> $enrolments The enrolment rows the directory returns.
	 *
	 * @return OwnTimetableCohorts
	 */
	private function service(array $cohorts, array $enrolments=[]): OwnTimetableCohorts {
		$directory = $this->createMock(originalClassName: TimetableDirectory::class);
		$directory->method('cohorts')->willReturn($cohorts);
		$directory->method('enrolmentsOf')->willReturn($enrolments);
		$directory->method('idOf')->willReturnCallback(
			static fn (array $row): string => (string)($row['id'] ?? '')
		);

		return new OwnTimetableCohorts(directory: $directory);
	}//end service()

	/**
	 * A teacher of the cohort has it, keyed by its id.
	 *
	 * @return void
	 */
	public function testTeacherOwnsTheCohortKeyedById(): void {
		$cohort = ['id' => 'c1', 'teacherIds' => ['anna'], 'learnerIds' => []];
		$own    = $this->service(cohorts: [$cohort])->forUser(uid: 'anna');

		self::assertSame(expected: ['c1' => $cohort], actual: $own);
	}//end testTeacherOwnsTheCohortKeyedById()

	/**
	 * A learner listed on the cohort has it.
	 *
	 * @return void
	 */
	public function testListedLearnerOwnsTheCohort(): void {
		$cohort = ['id' => 'c2', 'teacherIds' => ['anna'], 'learnerIds' => ['bram']];
		$own    = $this->service(cohorts: [$cohort])->forUser(uid: 'bram');

		self::assertSame(expected: ['c2' => $cohort], actual: $own);
	}//end testListedLearnerOwnsTheCohort()

	/**
	 * A user listed nowhere and not enrolled has no cohorts.
	 *
	 * @return void
	 */
	public function testStrangerOwnsNothing(): void {
		$cohort = ['id' => 'c1', 'teacherIds' => ['anna'], 'learnerIds' => ['bram']];

		self::assertSame(expected: [], actual: $this->service(cohorts: [$cohort])->forUser(uid: 'carla'));
	}//end testStrangerOwnsNothing()

	/**
	 * An enrolment of the caller's own makes the cohort hers even when she is not listed.
	 *
	 * @return void
	 */
	public function testOwnEnrolmentOwnsTheCohort(): void {
		$cohort = ['id' => 'c3'];
		$own    = $this->service(
			cohorts: [$cohort, ['id' => 'c4']],
			enrolments: [['learnerId' => 'carla', 'cohortId' => 'c3']]
		)->forUser(uid: 'carla');

		self::assertSame(expected: ['c3' => $cohort], actual: $own);
	}//end testOwnEnrolmentOwnsTheCohort()

	/**
	 * An enrolment of someone else, or one without a cohort, grants nothing.
	 *
	 * @return void
	 */
	public function testForeignOrCohortlessEnrolmentIsIgnored(): void {
		$own = $this->service(
			cohorts: [['id' => 'c3']],
			enrolments: [
				['learnerId' => 'dirk', 'cohortId' => 'c3'],
				['learnerId' => 'carla', 'cohortId' => ''],
				['learnerId' => 'carla'],
			]
		)->forUser(uid: 'carla');

		self::assertSame(expected: [], actual: $own);
	}//end testForeignOrCohortlessEnrolmentIsIgnored()

	/**
	 * A cohort without an id is never returned, even when the caller teaches it.
	 *
	 * @return void
	 */
	public function testCohortWithoutIdIsSkipped(): void {
		$own = $this->service(cohorts: [['teacherIds' => ['anna']]])->forUser(uid: 'anna');

		self::assertSame(expected: [], actual: $own);
	}//end testCohortWithoutIdIsSkipped()
}//end class
