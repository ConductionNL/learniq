<?php

/**
 * The facts of the First today rules about registers (attendance lists).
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
use OCA\Learniq\Service\Today\RegisterFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Today\RegisterFacts::class)]
class RegisterFactsTest extends TestCase {

	/**
	 * A group with one lesson that started at 08:00 and a record count per session id.
	 *
	 * @param string               $name    The cohort name.
	 * @param array<string, int>   $records Records per session id.
	 * @param string               $starts  When the lesson started.
	 *
	 * @return array<string, mixed>
	 */
	private function group(string $name, array $records=[], string $starts='2026-12-15T08:00:00+01:00'): array {
		return [
			'cohort' => ['id' => 'c-' . $name, 'name' => $name],
			'sessions' => [['id' => 's-' . $name, 'startsAt' => $starts]],
			'records' => $records,
			'reports' => 2,
		];
	}//end group()

	/**
	 * A register is open when a lesson has started and nothing is recorded for any of its sessions.
	 *
	 * @return void
	 */
	public function testRegisterNotFilledCountsStartedGroupsWithoutRecords(): void {
		$now = new DateTimeImmutable('2026-12-15T10:00:00+01:00');
		$groups = [
			$this->group('1A'),
			$this->group('1B', ['s-1B' => 3]),
			$this->group('1C', [], '2026-12-15T11:00:00+01:00'),
		];

		$facts = (new RegisterFacts())->registerNotFilled($groups, $now);

		$this->assertSame(['count' => 1, 'cohortId' => 'c-1A', 'cohortName' => '1A', 'reportCount' => 2], $facts);
		$this->assertSame(
			['count' => 0, 'cohortId' => '', 'cohortName' => '', 'reportCount' => 0],
			(new RegisterFacts())->registerNotFilled([], $now)
		);
	}//end testRegisterNotFilledCountsStartedGroupsWithoutRecords()

	/**
	 * The head's 09:30 check counts nothing before 09:30 and reports the groups with lessons as the total.
	 *
	 * @return void
	 */
	public function testTheHeadsCheckWaitsUntilHalfPastNine(): void {
		$groups = [$this->group('1A'), $this->group('1B', ['s-1B' => 1]), ['cohort' => ['name' => '1C'], 'sessions' => []]];
		$facts = new RegisterFacts();

		$early = $facts->registersNotFilledAt930($groups, new DateTimeImmutable('2026-12-15T09:29:00+01:00'));
		$late = $facts->registersNotFilledAt930($groups, new DateTimeImmutable('2026-12-15T09:30:00+01:00'));

		$this->assertSame(['count' => 0, 'total' => 2, 'cohortName' => ''], $early);
		$this->assertSame(['count' => 1, 'total' => 2, 'cohortName' => '1A'], $late);
	}//end testTheHeadsCheckWaitsUntilHalfPastNine()

	/**
	 * An open lesson register is a finished, uncancelled session without marks; the earliest ending is named.
	 *
	 * @return void
	 */
	public function testLessonRegisterOpenNamesTheEarliestFinishedUnmarkedSession(): void {
		$now = new DateTimeImmutable('2026-12-15T12:00:00+01:00');
		$sessions = [
			['id' => 'late', 'endsAt' => '2026-12-15T11:00:00+01:00', 'cohortId' => 'c2', 'title' => 'Maths', 'markCount' => 0],
			['id' => 'early', 'endsAt' => '2026-12-15T09:00:00+01:00', 'cohortId' => 'c1', 'title' => 'Dutch'],
			['id' => 'marked', 'endsAt' => '2026-12-15T08:00:00+01:00', 'markCount' => 4],
			['id' => 'cancelled', 'endsAt' => '2026-12-15T08:00:00+01:00', 'lifecycle' => 'cancelled'],
			['id' => 'running', 'endsAt' => '2026-12-15T13:00:00+01:00'],
			['id' => 'no-end'],
		];

		$facts = (new RegisterFacts())->lessonRegisterOpen($sessions, $now);

		$this->assertSame(2, $facts['count']);
		$this->assertSame('early', $facts['sessionId']);
		$this->assertSame('c1', $facts['cohortId']);
		$this->assertSame('Dutch', $facts['sessionTitle']);
		$this->assertSame('2026-12-15T09:00:00+01:00', $facts['endsAt']);
		$this->assertSame(0, (new RegisterFacts())->lessonRegisterOpen([], $now)['count']);
	}//end testLessonRegisterOpenNamesTheEarliestFinishedUnmarkedSession()
}//end class
