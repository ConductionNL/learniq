<?php

/**
 * The facts of the BPV coach's First today rules.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-bpv-coach-today-and-placement-board/tasks.md#T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\PlacementFacts;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlacementFacts::class)]
#[UsesClass(TodayContext::class)]
class PlacementFactsTest extends TestCase {

	/**
	 * A context for the coach `coach` on 2026-12-29 at noon.
	 *
	 * @return TodayContext
	 */
	private function context(): TodayContext {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('coach');

		return new TodayContext(user: $user, now: new DateTimeImmutable('2026-12-29 12:00:00'));
	}//end context()

	/**
	 * A placement of the coach, searching and running today, counts; the first one names the student.
	 *
	 * @return void
	 */
	public function testASearchingPlacementWithoutCompanyIsCounted(): void {
		$placements = [
			['id' => 'p1', 'schoolCoachId' => 'coach', 'phase' => 'searching', 'periodFrom' => '2026-12-01', 'periodTo' => '', 'learnerRef' => 'l1', 'lateLabel' => '4 weeks'],
			['id' => 'p2', 'schoolCoachId' => 'coach', 'phase' => 'searching', 'periodFrom' => '2026-12-29T08:00:00', 'periodTo' => '2027-01-31', 'learnerRef' => 'l2'],
		];

		$this->assertSame(
			expected: ['count' => 2, 'learnerRef' => 'l1', 'lateLabel' => '4 weeks'],
			actual: (new PlacementFacts())->placementWithoutCompany(placements: $placements, context: $this->context())
		);
	}//end testASearchingPlacementWithoutCompanyIsCounted()

	/**
	 * Another coach's, a placed, a not yet started and an ended placement do not count.
	 *
	 * @return void
	 */
	public function testOtherPlacementsAreNotCounted(): void {
		$placements = [
			['schoolCoachId' => 'other', 'phase' => 'searching', 'periodFrom' => '2026-12-01'],
			['schoolCoachId' => 'coach', 'phase' => 'placed', 'periodFrom' => '2026-12-01'],
			['schoolCoachId' => 'coach', 'phase' => 'searching', 'periodFrom' => '2027-01-05'],
			['schoolCoachId' => 'coach', 'phase' => 'searching', 'periodFrom' => '2026-11-01', 'periodTo' => '2026-12-28'],
			['schoolCoachId' => 'coach', 'phase' => 'searching'],
		];

		$this->assertSame(
			expected: ['count' => 0, 'learnerRef' => '', 'lateLabel' => ''],
			actual: (new PlacementFacts())->placementWithoutCompany(placements: $placements, context: $this->context())
		);
	}//end testOtherPlacementsAreNotCounted()

	/**
	 * Only the coach's unplanned visits count, and the first one names itself.
	 *
	 * @return void
	 */
	public function testVisitsWithoutADateAreCounted(): void {
		$visits = [
			['id' => 'v1', 'schoolCoachId' => 'other', 'lifecycle' => 'unplanned', 'learnerRef' => 'x'],
			['id' => 'v2', 'schoolCoachId' => 'coach', 'lifecycle' => 'planned', 'learnerRef' => 'y'],
			['uuid' => 'v3', 'schoolCoachId' => 'coach', 'lifecycle' => 'unplanned', 'learnerRef' => 'l3'],
			['id' => 'v4', 'schoolCoachId' => 'coach', 'lifecycle' => 'unplanned', 'learnerRef' => 'l4'],
		];

		$this->assertSame(
			expected: ['count' => 2, 'visitId' => 'v3', 'learnerRef' => 'l3'],
			actual: (new PlacementFacts())->visitWithoutDate(visits: $visits, uid: 'coach')
		);
		$this->assertSame(
			expected: ['count' => 0, 'visitId' => '', 'learnerRef' => ''],
			actual: (new PlacementFacts())->visitWithoutDate(visits: [], uid: 'coach')
		);
	}//end testVisitsWithoutADateAreCounted()

	/**
	 * Submitted weeks of the coach's students that waited seven days or more are counted, the oldest names its week.
	 *
	 * @return void
	 */
	public function testHoursWaitingLongerThanSevenDays(): void {
		$bpv = [
			'placements' => [['id' => 'p1', 'schoolCoachId' => 'coach'], ['id' => 'p2', 'schoolCoachId' => 'other']],
			'weeks'      => [
				['bpvPlacementId' => 'p1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-20T09:00:00', 'hoursSubmitted' => 32.5, 'isoWeek' => '2026-W51'],
				['bpvPlacementId' => 'p1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-15T09:00:00', 'hoursSubmitted' => 40, 'isoWeek' => '2026-W50'],
				['bpvPlacementId' => 'p1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-28T09:00:00', 'hoursSubmitted' => 8, 'isoWeek' => '2026-W53'],
				['bpvPlacementId' => 'p1', 'lifecycle' => 'approved', 'submittedAt' => '2026-12-01T09:00:00', 'hoursSubmitted' => 16, 'isoWeek' => '2026-W49'],
				['bpvPlacementId' => 'p2', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-01T09:00:00', 'hoursSubmitted' => 24, 'isoWeek' => '2026-W49'],
			],
		];

		$this->assertSame(
			expected: ['count' => 2, 'hours' => 72.5, 'isoWeek' => '2026-W50'],
			actual: (new PlacementFacts())->hoursWaiting(bpv: $bpv, context: $this->context())
		);
		$this->assertSame(
			expected: ['count' => 0, 'hours' => 0, 'isoWeek' => ''],
			actual: (new PlacementFacts())->hoursWaiting(bpv: [], context: $this->context())
		);
	}//end testHoursWaitingLongerThanSevenDays()

	/**
	 * A week submitted exactly seven days ago waits long enough.
	 *
	 * @return void
	 */
	public function testAWeekOfExactlySevenDaysCounts(): void {
		$bpv = [
			'placements' => [['id' => 'p1', 'schoolCoachId' => 'coach']],
			'weeks'      => [['bpvPlacementId' => 'p1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-22 12:00:00', 'hoursSubmitted' => 10, 'isoWeek' => '2026-W52']],
		];

		$this->assertSame(expected: 1, actual: (new PlacementFacts())->hoursWaiting(bpv: $bpv, context: $this->context())['count']);
	}//end testAWeekOfExactlySevenDaysCounts()

	/**
	 * Hours per company: the coach's submitted weeks grouped by company, the longest waiting first.
	 *
	 * @return void
	 */
	public function testHoursPerCompanyGroupsAndOrders(): void {
		$bpv = [
			'placements' => [
				['id' => 'p1', 'schoolCoachId' => 'coach', 'trainingCompanyName' => ' Bakkerij Jansen '],
				['id' => 'p2', 'schoolCoachId' => 'coach', 'trainingCompanyName' => 'Bakkerij Jansen'],
				['id' => 'p3', 'schoolCoachId' => 'coach', 'trainingCompanyName' => 'Garage Smit'],
				['id' => 'p4', 'schoolCoachId' => 'other', 'trainingCompanyName' => 'Elsewhere'],
			],
			'weeks'      => [
				['bpvPlacementId' => 'p1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-20T09:00:00', 'hoursSubmitted' => 30, 'isoWeek' => '2026-W51'],
				['bpvPlacementId' => 'p2', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-18T09:00:00', 'hoursSubmitted' => 20.5, 'isoWeek' => '2026-W50'],
				['bpvPlacementId' => 'p1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-25T09:00:00', 'hoursSubmitted' => 5, 'isoWeek' => '2026-W52'],
				['bpvPlacementId' => 'p3', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-10T09:00:00', 'hoursSubmitted' => 40, 'isoWeek' => '2026-W49'],
				['bpvPlacementId' => 'p3', 'lifecycle' => 'draft', 'submittedAt' => '2026-12-01T09:00:00', 'hoursSubmitted' => 99, 'isoWeek' => '2026-W48'],
				['bpvPlacementId' => 'p4', 'lifecycle' => 'submitted', 'submittedAt' => '2026-12-01T09:00:00', 'hoursSubmitted' => 8, 'isoWeek' => '2026-W48'],
			],
		];

		$rows = (new PlacementFacts())->hoursPerCompany(bpv: $bpv, context: $this->context());

		$this->assertSame(
			expected: [
				['company' => 'Garage Smit', 'students' => 1, 'weeks' => 1, 'hours' => 40.0, 'oldestSubmittedAt' => '2026-12-10T09:00:00', 'oldestWeek' => '2026-W49'],
				['company' => 'Bakkerij Jansen', 'students' => 2, 'weeks' => 3, 'hours' => 55.5, 'oldestSubmittedAt' => '2026-12-18T09:00:00', 'oldestWeek' => '2026-W50'],
			],
			actual: $rows
		);
		$this->assertSame(expected: [], actual: (new PlacementFacts())->hoursPerCompany(bpv: [], context: $this->context()));
	}//end testHoursPerCompanyGroupsAndOrders()
}//end class
