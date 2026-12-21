<?php

/**
 * A mentor talk round counts as closing soon until the end of the second school day ahead.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-a-mentor-switches-today-to-her-mentor-class
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\FollowUpFacts;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * The closing horizon skips the weekend.
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-a-mentor-switches-today-to-her-mentor-class
 */
class FollowUpFactsClosingHorizonTest extends TestCase {

	/**
	 * The mentor's round with two invited pupils, nobody has chosen yet.
	 *
	 * @param string $closesAt When booking closes.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function conference(string $closesAt): array {
		return [
			'rounds' => [
				[
					'id' => 'round-1',
					'name' => 'Oudergesprekken',
					'lifecycle' => 'booking-open',
					'teacherIds' => ['mentor'],
					'invitedLearnerIds' => ['p-1', 'p-2'],
					'bookingClosesAt' => $closesAt,
				],
			],
			'slots' => [],
		];
	}//end conference()

	/**
	 * The mentor's context on Friday 2 October 2026, 10:00 UTC.
	 *
	 * @return TodayContext
	 */
	private function friday(): TodayContext {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('mentor');

		return new TodayContext(user: $user, now: new DateTimeImmutable('2026-10-02 10:00:00', new DateTimeZone('UTC')));
	}//end friday()

	/**
	 * On a Friday, a round closing on Tuesday is two school days away and counts.
	 *
	 * @return void
	 */
	public function testARoundClosingTwoSchoolDaysAfterTheWeekendCounts(): void {
		$facts = (new FollowUpFacts())->mentorTalksClosing(conference: self::conference(closesAt: '2026-10-06T12:00:00+00:00'), context: $this->friday());

		$this->assertSame(expected: 2, actual: $facts['count']);
		$this->assertSame(expected: 'round-1', actual: $facts['roundId']);
	}//end testARoundClosingTwoSchoolDaysAfterTheWeekendCounts()

	/**
	 * On a Friday, a round closing on Wednesday is three school days away and does not count.
	 *
	 * @return void
	 */
	public function testARoundClosingThreeSchoolDaysAwayDoesNotCount(): void {
		$facts = (new FollowUpFacts())->mentorTalksClosing(conference: self::conference(closesAt: '2026-10-07T12:00:00+00:00'), context: $this->friday());

		$this->assertSame(expected: 0, actual: $facts['count']);
	}//end testARoundClosingThreeSchoolDaysAwayDoesNotCount()

	/**
	 * A round closing at this very moment still counts; one that closed a second ago does not.
	 *
	 * @return void
	 */
	public function testARoundClosingRightNowCountsAndOneThatClosedDoesNot(): void {
		$facts = new FollowUpFacts();
		$now = $facts->mentorTalksClosing(conference: self::conference(closesAt: '2026-10-02T10:00:00+00:00'), context: $this->friday());
		$past = $facts->mentorTalksClosing(conference: self::conference(closesAt: '2026-10-02T09:59:59+00:00'), context: $this->friday());

		$this->assertSame(expected: 2, actual: $now['count']);
		$this->assertSame(expected: 0, actual: $past['count']);
	}//end testARoundClosingRightNowCountsAndOneThatClosedDoesNot()
}//end class
