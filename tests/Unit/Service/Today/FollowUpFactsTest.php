<?php

/**
 * The facts of the First today rules about follows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\FollowUpFacts;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FollowUpFacts::class)]
#[UsesClass(TodayContext::class)]
class FollowUpFactsTest extends TestCase {

	/**
	 * A context for the teacher `teacher` at the given moment.
	 *
	 * @param string $now The moment.
	 *
	 * @return TodayContext
	 */
	private function context(string $now='2026-12-29 12:00:00'): TodayContext {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('teacher');

		return new TodayContext(user: $user, now: new DateTimeImmutable($now));
	}//end context()

	/**
	 * Only the caller's booked (not yet confirmed) times wait for her confirmation.
	 *
	 * @return void
	 */
	public function testOnlyBookedTimesOfTheCallerWaitForConfirmation(): void {
		$slots = [
			['teacherId' => 'teacher', 'lifecycle' => 'booked'],
			['teacherId' => 'teacher', 'lifecycle' => 'confirmed'],
			['teacherId' => 'other', 'lifecycle' => 'booked'],
			['teacherId' => 'teacher', 'lifecycle' => 'booked'],
		];

		$this->assertSame(expected: ['count' => 2], actual: (new FollowUpFacts())->bookingsToConfirm(slots: $slots, uid: 'teacher'));
	}//end testOnlyBookedTimesOfTheCallerWaitForConfirmation()

	/**
	 * Published assignments of her groups that are due today and short of hand-ins are counted.
	 *
	 * @return void
	 */
	public function testMissingHandInsOfAssignmentsDueToday(): void {
		$assignments = [
			['id' => 'a1', 'title' => 'Essay', 'cohortId' => 'g1', 'dueAt' => '2026-12-29 16:00:00', 'lifecycle' => 'published', 'submissionCount' => 20],
			['id' => 'a2', 'title' => 'Report', 'cohortId' => 'g2', 'dueAt' => '2026-12-29 09:00:00', 'lifecycle' => 'published', 'submissionCount' => 28],
			['id' => 'a3', 'title' => 'Done', 'cohortId' => 'g2', 'dueAt' => '2026-12-29 09:00:00', 'lifecycle' => 'published', 'submissionCount' => 30],
			['id' => 'a4', 'title' => 'Draft', 'cohortId' => 'g1', 'dueAt' => '2026-12-29 09:00:00', 'lifecycle' => 'draft', 'submissionCount' => 0],
			['id' => 'a5', 'title' => 'Tomorrow', 'cohortId' => 'g1', 'dueAt' => '2026-12-30 09:00:00', 'lifecycle' => 'published', 'submissionCount' => 0],
			['id' => 'a6', 'title' => 'Not hers', 'cohortId' => 'g9', 'dueAt' => '2026-12-29 09:00:00', 'lifecycle' => 'published', 'submissionCount' => 0],
			['id' => 'a7', 'title' => 'No date', 'cohortId' => 'g1', 'lifecycle' => 'published'],
		];

		$this->assertSame(
			expected: ['count' => 2, 'missing' => 12, 'assignmentId' => 'a1', 'assignmentTitle' => 'Essay'],
			actual: (new FollowUpFacts())->missingHandIns(assignments: $assignments, groupSizes: ['g1' => 30, 'g2' => 30], context: $this->context())
		);
		$this->assertSame(
			expected: ['count' => 0, 'missing' => 0, 'assignmentId' => '', 'assignmentTitle' => ''],
			actual: (new FollowUpFacts())->missingHandIns(assignments: [], groupSizes: [], context: $this->context())
		);
	}//end testMissingHandInsOfAssignmentsDueToday()

	/**
	 * Pupils without a booked time in her choosing rounds that close within two school days are counted.
	 *
	 * @return void
	 */
	public function testMentorTalksClosingCountsPupilsWithoutATime(): void {
		$round = ['id' => 'r1', 'name' => 'Spring talks', 'lifecycle' => 'booking-open', 'teacherIds' => ['teacher'], 'bookingClosesAt' => '2026-12-31 10:00:00', 'invitedLearnerIds' => ['l1', 'l2', 'l3'], 'invitedLearnerRefs' => ['l3', '']];
		$slots = [
			['conferenceRoundId' => 'r1', 'lifecycle' => 'booked', 'learnerId' => 'l1'],
			['conferenceRoundId' => 'r1', 'lifecycle' => 'cancelled', 'learnerId' => 'l2'],
			['conferenceRoundId' => 'r2', 'lifecycle' => 'booked', 'learnerId' => 'l3'],
		];

		$this->assertSame(
			expected: ['count' => 2, 'roundId' => 'r1', 'roundName' => 'Spring talks', 'closesAt' => '2026-12-31 10:00:00'],
			actual: (new FollowUpFacts())->mentorTalksClosing(conference: ['rounds' => [$round], 'slots' => $slots], context: $this->context())
		);
	}//end testMentorTalksClosingCountsPupilsWithoutATime()

	/**
	 * A round that closes later, already closed, is not hers, is not open for choosing or has everyone booked is skipped.
	 *
	 * @return void
	 */
	public function testMentorTalksClosingSkipsOtherRounds(): void {
		$base   = ['id' => 'r1', 'name' => 'Talks', 'lifecycle' => 'booking-open', 'teacherIds' => ['teacher'], 'bookingClosesAt' => '2026-12-30 10:00:00', 'invitedLearnerIds' => ['l1']];
		$rounds = [
			array_merge($base, ['bookingClosesAt' => '2027-01-02 10:00:00']),
			array_merge($base, ['bookingClosesAt' => '2026-12-28 10:00:00']),
			array_merge($base, ['teacherIds' => ['other']]),
			array_merge($base, ['lifecycle' => 'closed']),
			array_merge($base, ['bookingClosesAt' => null]),
		];
		$empty  = ['count' => 0, 'roundId' => '', 'roundName' => '', 'closesAt' => null];

		$this->assertSame(expected: $empty, actual: (new FollowUpFacts())->mentorTalksClosing(conference: ['rounds' => $rounds, 'slots' => []], context: $this->context()));

		$booked = [['conferenceRoundId' => 'r1', 'lifecycle' => 'completed', 'learnerId' => 'l1']];
		$this->assertSame(expected: $empty, actual: (new FollowUpFacts())->mentorTalksClosing(conference: ['rounds' => [$base], 'slots' => $booked], context: $this->context()));
	}//end testMentorTalksClosingSkipsOtherRounds()

	/**
	 * Over a weekend the horizon skips Saturday and Sunday: from a Thursday two school days end on Monday.
	 *
	 * @return void
	 */
	public function testTheClosingHorizonSkipsTheWeekend(): void {
		$round = ['id' => 'r1', 'name' => 'Talks', 'lifecycle' => 'invitations-sent', 'teacherIds' => ['teacher'], 'invitedLearnerIds' => ['l1']];
		$facts = new FollowUpFacts();
		$thursday = $this->context(now: '2026-12-31 12:00:00');

		$monday = $facts->mentorTalksClosing(conference: ['rounds' => [array_merge($round, ['bookingClosesAt' => '2027-01-04 23:00:00'])]], context: $thursday);
		$tuesday = $facts->mentorTalksClosing(conference: ['rounds' => [array_merge($round, ['bookingClosesAt' => '2027-01-05 08:00:00'])]], context: $thursday);

		$this->assertSame(expected: 1, actual: $monday['count']);
		$this->assertSame(expected: 0, actual: $tuesday['count']);
	}//end testTheClosingHorizonSkipsTheWeekend()

	/**
	 * Active plans ending within seven days count, the earliest names itself; others do not.
	 *
	 * @return void
	 */
	public function testPlansEndingWithinSevenDays(): void {
		$plans = [
			'group-plan'    => [
				['id' => 'g1', 'lifecycle' => 'active', 'periodEndDate' => '2027-01-05'],
				['id' => 'g2', 'lifecycle' => 'active', 'periodEndDate' => '2027-01-06'],
				['id' => 'g3', 'lifecycle' => 'under-evaluation', 'periodEndDate' => '2026-12-30'],
			],
			'learning-plan' => [
				['id' => 'l1', 'lifecycle' => 'active', 'nextReviewAt' => '2026-12-31T10:00:00'],
				['id' => 'l2', 'lifecycle' => 'active', 'nextReviewAt' => '2026-12-28'],
				['id' => 'l3', 'lifecycle' => 'active'],
			],
		];

		$this->assertSame(
			expected: ['count' => 2, 'planId' => 'l1', 'schema' => 'learning-plan', 'endsOn' => '2026-12-31'],
			actual: (new FollowUpFacts())->planEnding(plans: $plans, today: '2026-12-29')
		);
		$this->assertSame(
			expected: ['count' => 0, 'planId' => '', 'schema' => '', 'endsOn' => null],
			actual: (new FollowUpFacts())->planEnding(plans: [], today: '2026-12-29')
		);
	}//end testPlansEndingWithinSevenDays()

	/**
	 * Only submitted support requests are not taken up yet.
	 *
	 * @return void
	 */
	public function testOnlySubmittedSignalsAreNotTakenUp(): void {
		$requests = [['lifecycle' => 'submitted'], ['lifecycle' => 'accepted'], ['lifecycle' => 'submitted'], []];

		$this->assertSame(expected: ['count' => 2], actual: (new FollowUpFacts())->signalNotTakenUp(requests: $requests));
	}//end testOnlySubmittedSignalsAreNotTakenUp()

	/**
	 * Submitted leave requests past the midpoint of their decision time are counted, the earliest deadline named.
	 *
	 * @return void
	 */
	public function testLeaveRequestsPastHalfTheirDecisionTime(): void {
		$now      = new DateTimeImmutable('2026-12-29 12:00:00');
		$requests = [
			['lifecycle' => 'submitted', 'created' => '2026-12-27 12:00:00', 'decideBy' => '2026-12-31 12:00:00'],
			['lifecycle' => 'submitted', '@self' => ['created' => '2026-12-28 12:00:00'], 'decideBy' => '2026-12-30 12:00:00'],
			['lifecycle' => 'submitted', 'created' => '2026-12-28 12:00:00', 'decideBy' => '2027-01-05 12:00:00'],
			['lifecycle' => 'approved', 'created' => '2026-12-01 12:00:00', 'decideBy' => '2026-12-05 12:00:00'],
			['lifecycle' => 'submitted', 'decideBy' => '2026-12-30 12:00:00'],
			['lifecycle' => 'submitted', 'created' => '2026-12-01 12:00:00'],
		];

		$this->assertSame(
			expected: ['count' => 2, 'decideBy' => '2026-12-30 12:00:00'],
			actual: (new FollowUpFacts())->leavePastHalf(requests: $requests, now: $now)
		);
		$this->assertSame(expected: ['count' => 0, 'decideBy' => null], actual: (new FollowUpFacts())->leavePastHalf(requests: [], now: $now));
	}//end testLeaveRequestsPastHalfTheirDecisionTime()
}//end class
