<?php

/**
 * The facts of the First today rules about attendances.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\AttendanceFacts;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Today\AttendanceFacts::class)]
class AttendanceFactsTest extends TestCase {

	/**
	 * The caller's context on 2026-12-15.
	 *
	 * @param string $uid The caller.
	 *
	 * @return TodayContext
	 */
	private function context(string $uid): TodayContext {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);

		return new TodayContext($user, new DateTimeImmutable('2026-12-15T09:00:00+01:00'));
	}//end context()

	/**
	 * Only pupils near the limit of the caller's own groups or mentoring are counted, each once.
	 *
	 * @return void
	 */
	public function testNearingLimitCountsTheCallersPupilsOnce(): void {
		$summaries = [
			['id' => 's1', 'thresholdNearing' => true, 'teacherIds' => ['t1'], 'learnerId' => 'p1'],
			['id' => 's2', 'thresholdNearing' => true, 'teacherIds' => ['t2'], 'mentorId' => 't1', 'learnerRef' => 'p2'],
			['id' => 's3', 'thresholdNearing' => true, 'teacherIds' => ['t1'], 'learnerId' => 'p1'],
			['id' => 's4', 'thresholdNearing' => true, 'teacherIds' => ['t1']],
			['id' => 's5', 'thresholdNearing' => false, 'teacherIds' => ['t1'], 'learnerId' => 'p5'],
			['id' => 's6', 'thresholdNearing' => true, 'teacherIds' => ['t2'], 'learnerId' => 'p6'],
		];

		$this->assertSame(['count' => 3], (new AttendanceFacts())->nearingLimit($summaries, 't1'));
		$this->assertSame(['count' => 0], (new AttendanceFacts())->nearingLimit([], 't1'));
	}//end testNearingLimitCountsTheCallersPupilsOnce()

	/**
	 * Open flags of the caller's mentor pupils inside the two-week window count, per pupil, with the first named.
	 *
	 * @return void
	 */
	public function testUnauthorisedAbsenceCountsOpenFlagsInTheWindow(): void {
		$flags = [
			['mentorId' => 'm1', 'lifecycle' => 'open', 'windowEnd' => '2026-12-10T00:00:00', 'learnerId' => 'p1'],
			['mentorId' => 'm1', 'lifecycle' => 'open', 'windowEnd' => '2026-12-01', 'learnerId' => 'p1'],
			['mentorId' => 'm1', 'lifecycle' => 'open', 'windowEnd' => '2026-12-14', 'learnerId' => 'p2'],
			['mentorId' => 'm1', 'lifecycle' => 'closed', 'windowEnd' => '2026-12-14', 'learnerId' => 'p3'],
			['mentorId' => 'm2', 'lifecycle' => 'open', 'windowEnd' => '2026-12-14', 'learnerId' => 'p4'],
			['mentorId' => 'm1', 'lifecycle' => 'open', 'windowEnd' => '2026-11-30', 'learnerId' => 'p5'],
		];

		$facts = (new AttendanceFacts())->unauthorisedAbsence($flags, $this->context('m1'));

		$this->assertSame(['count' => 2, 'learnerId' => 'p1'], $facts);
	}//end testUnauthorisedAbsenceCountsOpenFlagsInTheWindow()

	/**
	 * The window opens exactly fourteen days back, ends included; no flags give no pupil.
	 *
	 * @return void
	 */
	public function testTheWindowOpensFourteenDaysBack(): void {
		$flags = [['mentorId' => 'm1', 'lifecycle' => 'open', 'windowEnd' => '2026-12-01', 'learnerId' => 'p1']];
		$facts = new AttendanceFacts();

		$this->assertSame(['count' => 1, 'learnerId' => 'p1'], $facts->unauthorisedAbsence($flags, $this->context('m1')));
		$this->assertSame(['count' => 0, 'learnerId' => ''], $facts->unauthorisedAbsence([], $this->context('m1')));
	}//end testTheWindowOpensFourteenDaysBack()

	/**
	 * Pupils over the limit with a flag that is not reported yet are counted once each.
	 *
	 * @return void
	 */
	public function testOverLimitNotReportedCountsPupilsToReport(): void {
		$flags = [
			['lifecycle' => 'open', 'flagKind' => 'signal-verzuim', 'metricValue' => 16, 'learnerId' => 'p1'],
			['lifecycle' => 'in-handling', 'flagKind' => 'thuiszitter', 'learnerId' => 'p1'],
			['lifecycle' => 'open', 'flagKind' => 'signal-verzuim', 'metricValue' => 15, 'learnerId' => 'p2'],
			['lifecycle' => 'reported', 'flagKind' => 'thuiszitter', 'learnerId' => 'p3'],
			['lifecycle' => 'open', 'flagKind' => 'langdurig-relatief-verzuim', 'learnerId' => 'p4'],
			'not a flag',
		];

		$this->assertSame(['count' => 2], (new AttendanceFacts())->overLimitNotReported($flags));
	}//end testOverLimitNotReportedCountsPupilsToReport()
}//end class
