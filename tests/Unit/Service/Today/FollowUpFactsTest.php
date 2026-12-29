<?php

/**
 * The follow-up facts behind First today: bookings, plans, signals and leave.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\FollowUpFacts;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FollowUpFacts: the rules that need no Today context.
 */
class FollowUpFactsTest extends TestCase {

	/**
	 * Only the teacher's own booked slots wait for a confirmation.
	 *
	 * @return void
	 */
	public function testBookingsToConfirmCountsTheTeachersBookedSlots(): void {
		$slots = [
			['teacherId' => 't1', 'lifecycle' => 'booked'],
			['teacherId' => 't1', 'lifecycle' => 'booked'],
			['teacherId' => 't1', 'lifecycle' => 'confirmed'],
			['teacherId' => 't2', 'lifecycle' => 'booked'],
			['lifecycle' => 'booked'],
		];

		$this->assertSame(expected: ['count' => 2], actual: (new FollowUpFacts())->bookingsToConfirm(slots: $slots, uid: 't1'));
	}//end testBookingsToConfirmCountsTheTeachersBookedSlots()

	/**
	 * Active plans that end within seven days are reported, the one ending first named, from either kind of plan.
	 *
	 * @return void
	 */
	public function testPlanEndingNamesThePlanEndingFirst(): void {
		$plans = [
			'group-plan' => [
				['id' => 'g1', 'lifecycle' => 'active', 'periodEndDate' => '2027-01-04'],
				['id' => 'g2', 'lifecycle' => 'active', 'periodEndDate' => '2027-01-20'],
				['id' => 'g3', 'lifecycle' => 'draft', 'periodEndDate' => '2026-12-30'],
				['id' => 'g4', 'lifecycle' => 'active', 'periodEndDate' => '2026-12-28'],
			],
			'learning-plan' => [
				['id' => 'l1', 'lifecycle' => 'active', 'nextReviewAt' => '2026-12-31T09:00:00'],
				['id' => 'l2', 'lifecycle' => 'active'],
			],
		];

		$result = (new FollowUpFacts())->planEnding(plans: $plans, today: '2026-12-29');

		$this->assertSame(expected: 2, actual: $result['count']);
		$this->assertSame(expected: 'l1', actual: $result['planId']);
		$this->assertSame(expected: 'learning-plan', actual: $result['schema']);
		$this->assertSame(expected: '2026-12-31', actual: $result['endsOn']);
	}//end testPlanEndingNamesThePlanEndingFirst()

	/**
	 * No plan ending soon gives an empty answer.
	 *
	 * @return void
	 */
	public function testPlanEndingIsEmptyWithoutPlans(): void {
		$this->assertSame(
			expected: ['count' => 0, 'planId' => '', 'schema' => '', 'endsOn' => null],
			actual: (new FollowUpFacts())->planEnding(plans: [], today: '2026-12-29')
		);
	}//end testPlanEndingIsEmptyWithoutPlans()

	/**
	 * Only submitted signal requests count as not taken up.
	 *
	 * @return void
	 */
	public function testSignalNotTakenUpCountsSubmittedRequests(): void {
		$requests = [['lifecycle' => 'submitted'], ['lifecycle' => 'taken-up'], ['lifecycle' => 'submitted'], []];

		$this->assertSame(expected: ['count' => 2], actual: (new FollowUpFacts())->signalNotTakenUp(requests: $requests));
	}//end testSignalNotTakenUpCountsSubmittedRequests()

	/**
	 * A submitted leave request counts once half its time is gone; the earliest decide-by date is named.
	 *
	 * @return void
	 */
	public function testLeavePastHalfCountsRequestsPastTheirMidpoint(): void {
		$now = new DateTimeImmutable('2026-12-29 12:00:00');
		$requests = [
			['lifecycle' => 'submitted', 'created' => '2026-12-20 00:00:00', 'decideBy' => '2027-01-05 00:00:00'],
			['lifecycle' => 'submitted', '@self' => ['created' => '2026-12-01 00:00:00'], 'decideBy' => '2026-12-30 00:00:00'],
			['lifecycle' => 'submitted', 'created' => '2026-12-28 00:00:00', 'decideBy' => '2027-02-28 00:00:00'],
			['lifecycle' => 'approved', 'created' => '2026-11-01 00:00:00', 'decideBy' => '2026-11-10 00:00:00'],
			['lifecycle' => 'submitted', 'decideBy' => '2026-12-30 00:00:00'],
		];

		$result = (new FollowUpFacts())->leavePastHalf(requests: $requests, now: $now);

		$this->assertSame(expected: 2, actual: $result['count']);
		$this->assertSame(expected: '2026-12-30 00:00:00', actual: $result['decideBy']);
	}//end testLeavePastHalfCountsRequestsPastTheirMidpoint()

	/**
	 * Nothing past half gives a count of none and no date.
	 *
	 * @return void
	 */
	public function testLeavePastHalfIsEmptyWithoutLateRequests(): void {
		$result = (new FollowUpFacts())->leavePastHalf(requests: [], now: new DateTimeImmutable('2026-12-29'));

		$this->assertSame(expected: ['count' => 0, 'decideBy' => null], actual: $result);
	}//end testLeavePastHalfIsEmptyWithoutLateRequests()
}//end class
