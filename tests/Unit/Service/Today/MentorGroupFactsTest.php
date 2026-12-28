<?php

/**
 * Unit tests for MentorGroupFacts: the four tiles on a mentor's Today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\MentorGroupFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
 */
#[CoversClass(\OCA\Learniq\Service\Today\MentorGroupFacts::class)]
class MentorGroupFactsTest extends TestCase {

	/**
	 * 3HV-B on the story Monday: four pupils, Lucas marked absent in the 1st hour, Yusuf late,
	 * Daan's absence in a cancelled lesson only, Noor reported ill by her parent.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function h4bDay(): array {
		return [
			[
				'cohort' => ['id' => 'h4b', 'mentorId' => 'pieter', 'learnerIds' => ['lucas', 'yusuf', 'daan', 'noor', 'fenna']],
				'sessions' => [['id' => 's1', 'lifecycle' => 'scheduled'], ['id' => 's7', 'lifecycle' => 'cancelled']],
				'marks' => [
					's1' => ['lucas' => ['status' => 'absent-unexcused'], 'yusuf' => ['status' => 'late'], 'fenna' => ['status' => 'present']],
					's7' => ['daan' => ['status' => 'absent-unexcused']],
				],
				'reportRows' => ['noor' => ['reason' => 'ill']],
			],
			[
				'cohort' => ['id' => 'v4c', 'mentorId' => 'sanne', 'learnerIds' => ['sem']],
				'marks' => [],
			],
		];
	}//end h4bDay()

	/**
	 * Only the groups she mentors count; nobody mentors for an empty uid.
	 *
	 * @return void
	 */
	public function testOnlyHerMentorGroupsCount(): void {
		$facts = new MentorGroupFacts();

		$mine  = $facts->mentored(groups: $this->h4bDay(), uid: 'pieter');

		self::assertSame(expected: ['h4b'], actual: array_map(static fn (array $group): string => $group['cohort']['id'], $mine));
		self::assertSame(expected: [], actual: $facts->mentored(groups: $this->h4bDay(), uid: ''));
	}//end testOnlyHerMentorGroupsCount()

	/**
	 * Present today: away is a mark other than present, late or left early in a lesson that takes place, or a parent's report.
	 *
	 * @return void
	 */
	public function testPresentTodayLeavesOutTheAbsentAndTheReported(): void {
		$facts  = new MentorGroupFacts();
		$groups = $facts->mentored(groups: $this->h4bDay(), uid: 'pieter');

		self::assertSame(
			expected: ['count' => 3, 'total' => 5, 'reported' => 1, 'unreported' => 1],
			actual: $facts->presentToday(groups: $groups)
		);
	}//end testPresentTodayLeavesOutTheAbsentAndTheReported()

	/**
	 * A pupil a parent reported counts as reported, also when a register marks her absent without notice.
	 *
	 * @return void
	 */
	public function testAReportedPupilIsNotWithoutNotice(): void {
		$groups = [
			[
				'cohort' => ['id' => 'h5b', 'learnerIds' => ['kevin', 'sara']],
				'sessions' => [['id' => 's1', 'lifecycle' => 'scheduled']],
				'marks' => ['s1' => ['kevin' => ['status' => 'absent-unexcused'], 'sara' => ['status' => 'absent-unexcused']]],
				'reportRows' => ['sara' => ['reason' => 'ill']],
			],
		];

		self::assertSame(
			expected: ['count' => 0, 'total' => 2, 'reported' => 1, 'unreported' => 1],
			actual: (new MentorGroupFacts())->presentToday(groups: $groups)
		);
	}//end testAReportedPupilIsNotWithoutNotice()

	/**
	 * Pupils with a signal: her pupils with a row in Signals in my class, counted once per pupil.
	 *
	 * @return void
	 */
	public function testPupilsWithASignal(): void {
		$facts   = new MentorGroupFacts();
		$groups  = $facts->mentored(groups: $this->h4bDay(), uid: 'pieter');
		$signals = [
			['learnerId' => 'lucas', 'kind' => 'attendance'],
			['learnerId' => 'daan', 'kind' => 'illness'],
			['learnerId' => 'sem', 'kind' => 'care'],
		];

		self::assertSame(expected: ['count' => 2, 'total' => 5], actual: $facts->withSignal(groups: $groups, signals: $signals));
	}//end testPupilsWithASignal()

	/**
	 * A talk is planned when one of her pupils chose a time that is still to come.
	 *
	 * @return void
	 */
	public function testTalksPlannedCountChosenTimesStillToCome(): void {
		$facts  = new MentorGroupFacts();
		$groups = $facts->mentored(groups: $this->h4bDay(), uid: 'pieter');
		$slots  = [
			['learnerId' => 'lucas', 'lifecycle' => 'booked', 'startsAt' => '2026-10-13T16:10:00+02:00'],
			['learnerId' => 'yusuf', 'lifecycle' => 'confirmed', 'startsAt' => '2026-10-05T16:00:00+02:00'],
			['learnerId' => 'daan', 'lifecycle' => 'booked', 'startsAt' => '2026-09-28T16:00:00+02:00'],
			['learnerId' => 'noor', 'lifecycle' => 'free', 'startsAt' => '2026-10-15T18:30:00+02:00'],
			['learnerId' => 'sem', 'lifecycle' => 'booked', 'startsAt' => '2026-10-15T18:50:00+02:00'],
		];

		self::assertSame(
			expected: ['count' => 2, 'total' => 5, 'open' => 3],
			actual: $facts->talksPlanned(groups: $groups, slots: $slots, from: '2026-10-05')
		);
	}//end testTalksPlannedCountChosenTimesStillToCome()

	/**
	 * The class average is the mean of her pupils' current final grades to one decimal, null without any.
	 *
	 * @return void
	 */
	public function testTheClassAverage(): void {
		$facts  = new MentorGroupFacts();
		$groups = $facts->mentored(groups: $this->h4bDay(), uid: 'pieter');
		$grades = [
			['learnerId' => 'fenna', 'value' => 6.0],
			['learnerId' => 'fenna', 'value' => 7.0],
			['learnerId' => 'lucas', 'value' => '7.45'],
			['learnerId' => 'lucas', 'value' => null],
			['learnerId' => 'sem', 'value' => 3.0],
		];

		self::assertSame(expected: ['count' => 6.8, 'grades' => 3], actual: $facts->classAverage(groups: $groups, finalGrades: $grades));
		self::assertSame(expected: ['count' => null, 'grades' => 0], actual: $facts->classAverage(groups: $groups, finalGrades: []));
	}//end testTheClassAverage()
}//end class
