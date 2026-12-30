<?php

/**
 * AttendanceFacts unit tests: the attendance facts of the First today rules.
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

use DateTimeImmutable;
use OCA\Learniq\Service\Today\AbsenceReportRule;
use OCA\Learniq\Service\Today\AttendanceFacts;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The counts behind the attendance cards of Today.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-switches-today-to-her-mentor-class
 */
#[CoversClass(AttendanceFacts::class)]
#[UsesClass(AbsenceReportRule::class)]
#[UsesClass(TodayContext::class)]
class AttendanceFactsTest extends TestCase {

	/**
	 * Only nearing summaries of the caller's groups count, once per pupil.
	 *
	 * @return void
	 */
	public function testNearingLimitCountsHerPupilsOnce(): void {
		$summaries = [
			['id' => 'a', 'learnerId' => 'p1', 'thresholdNearing' => true, 'teacherIds' => ['anna']],
			['id' => 'b', 'learnerId' => 'p1', 'thresholdNearing' => true, 'mentorId' => 'anna'],
			['id' => 'c', 'learnerId' => 'p2', 'thresholdNearing' => true, 'teacherIds' => ['bram']],
			['id' => 'd', 'learnerId' => 'p3', 'thresholdNearing' => false, 'teacherIds' => ['anna']],
			['id' => 'e', 'learnerRef' => 'p4', 'thresholdNearing' => true, 'teacherIds' => ['anna']],
		];

		self::assertSame(['count' => 2], (new AttendanceFacts())->nearingLimit(summaries: $summaries, uid: 'anna'));
		self::assertSame(['count' => 0], (new AttendanceFacts())->nearingLimit(summaries: [], uid: 'anna'));

	}//end testNearingLimitCountsHerPupilsOnce()

	/**
	 * Open flags of her mentor pupils inside the window count; old, taken-up and other mentors' flags do not.
	 *
	 * @return void
	 */
	public function testUnauthorisedAbsenceKeepsOpenRecentFlagsOfHerMentorPupils(): void {
		$flags = [
			['mentorId' => 'anna', 'lifecycle' => 'open', 'windowEnd' => '2026-03-01', 'learnerId' => 'p1'],
			['mentorId' => 'anna', 'lifecycle' => 'open', 'windowEnd' => '2026-03-02', 'learnerId' => 'p1'],
			['mentorId' => 'anna', 'lifecycle' => 'open', 'windowEnd' => '2026-02-01', 'learnerId' => 'p2'],
			['mentorId' => 'anna', 'lifecycle' => 'taken-up', 'windowEnd' => '2026-03-01', 'learnerId' => 'p3'],
			['mentorId' => 'bram', 'lifecycle' => 'open', 'windowEnd' => '2026-03-01', 'learnerId' => 'p4'],
		];

		$result = (new AttendanceFacts())->unauthorisedAbsence(flags: $flags, context: $this->context(uid: 'anna'));

		self::assertSame(['count' => 1, 'learnerId' => 'p1'], $result);

	}//end testUnauthorisedAbsenceKeepsOpenRecentFlagsOfHerMentorPupils()

	/**
	 * Without a matching flag the first pupil is empty.
	 *
	 * @return void
	 */
	public function testUnauthorisedAbsenceWithoutFlagsIsEmpty(): void {
		$result = (new AttendanceFacts())->unauthorisedAbsence(flags: [], context: $this->context(uid: 'anna'));

		self::assertSame(['count' => 0, 'learnerId' => ''], $result);

	}//end testUnauthorisedAbsenceWithoutFlagsIsEmpty()

	/**
	 * Pupils over the limit whose flag is not reported count once; reported ones do not.
	 *
	 * @return void
	 */
	public function testOverLimitNotReportedCountsPupilsToReport(): void {
		$flags = [
			['learnerId' => 'p1', 'lifecycle' => 'open', 'flagKind' => 'signal-verzuim', 'metricValue' => 16],
			['learnerId' => 'p1', 'lifecycle' => 'in-handling', 'flagKind' => 'thuiszitter'],
			['learnerId' => 'p2', 'lifecycle' => 'open', 'flagKind' => 'signal-verzuim', 'metricValue' => 15],
			['learnerId' => 'p3', 'lifecycle' => 'reported', 'flagKind' => 'thuiszitter'],
			'not a flag',
		];

		self::assertSame(['count' => 1], (new AttendanceFacts())->overLimitNotReported(flags: $flags));

	}//end testOverLimitNotReportedCountsPupilsToReport()

	/**
	 * A Today context for a user on 2026-03-10.
	 *
	 * @param string $uid The user's id.
	 *
	 * @return TodayContext The context.
	 */
	private function context(string $uid): TodayContext {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return new TodayContext(user: $user, now: new DateTimeImmutable('2026-03-10T09:00:00Z'));

	}//end context()
}//end class
