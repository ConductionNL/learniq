<?php

/**
 * RoomUseTally: which sessions count towards a room's use, how they are clipped to opening hours and reported.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\RoomUseTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoomUseTally::class)]
final class RoomUseTallyTest extends TestCase {

	private const OPEN_DAYS = [
		'2026-09-01' => ['weekday' => 2, 'opens' => 480, 'closes' => 1020, 'minutes' => 540],
		'2026-09-02' => ['weekday' => 3, 'opens' => 480, 'closes' => 1020, 'minutes' => 540],
	];

	private function tally(): RoomUseTally {
		return new RoomUseTally(
			rooms: [
				'lab' => ['name' => 'Lab', 'capacity' => 20],
				'hall' => ['name' => 'Hall', 'capacity' => 0],
			],
			days: self::OPEN_DAYS,
			groupSizes: ['c1' => 10],
		);
	}//end tally()

	private function session(string $from, string $to, array $extra = []): array {
		return array_merge(['id' => 's', 'startsAt' => $from, 'endsAt' => $to, 'cohortId' => 'c1'], $extra);
	}//end session()

	private function row(array $report, string $roomId): array {
		foreach ($report['rooms'] as $row) {
			if ($row['roomId'] === $roomId) {
				return $row;
			}
		}

		$this->fail('No row for room '.$roomId);
	}//end row()

	public function testABookedSessionCountsItsHoursOccupancyAndFill(): void {
		$tally = $this->tally();
		$tally->add(session: $this->session('2026-09-01T09:00:00+00:00', '2026-09-01T11:00:00+00:00'), roomId: 'lab');

		$report = $tally->report(unassignedLimit: 5);
		$lab    = $this->row($report, 'lab');

		$this->assertSame(2, $report['teachingDays']);
		$this->assertSame(18.0, $report['openHoursPerRoom']);
		$this->assertSame(2.0, $lab['hoursInUse']);
		$this->assertSame(18.0, $lab['hoursOpen']);
		$this->assertSame(0.111, $lab['occupancy']);
		$this->assertSame(0.5, $lab['fill']);
	}//end testABookedSessionCountsItsHoursOccupancyAndFill()

	public function testASessionIsClippedToTheOpeningHours(): void {
		$tally = $this->tally();
		$tally->add(session: $this->session('2026-09-01T07:00:00+00:00', '2026-09-01T09:00:00+00:00'), roomId: 'lab');

		$this->assertSame(1.0, $this->row($tally->report(unassignedLimit: 5), 'lab')['hoursInUse']);
	}//end testASessionIsClippedToTheOpeningHours()

	public function testSessionsThatCannotBeCountedAreLeftOut(): void {
		$tally = $this->tally();
		$tally->add(session: $this->session('2026-09-01T09:00:00+00:00', '2026-09-01T10:00:00+00:00', ['lifecycle' => 'cancelled']), roomId: 'lab');
		$tally->add(session: $this->session('2026-09-01T09:00:00+00:00', '2026-09-02T10:00:00+00:00'), roomId: 'lab');
		$tally->add(session: $this->session('2026-09-01T10:00:00+00:00', '2026-09-01T09:00:00+00:00'), roomId: 'lab');
		$tally->add(session: $this->session('2026-09-05T09:00:00+00:00', '2026-09-05T10:00:00+00:00'), roomId: 'lab');
		$tally->add(session: $this->session('later', 'never'), roomId: 'lab');
		$tally->add(session: $this->session('2026-09-01T09:00:00+00:00', '2026-09-01T10:00:00+00:00'), roomId: 'unknown-room');

		$report = $tally->report(unassignedLimit: 5);

		$this->assertSame(0.0, $this->row($report, 'lab')['hoursInUse']);
		$this->assertNull($this->row($report, 'lab')['fill']);
		$this->assertSame(0, $report['unassigned']['count']);
	}//end testSessionsThatCannotBeCountedAreLeftOut()

	public function testARoomWithoutCapacityHasNoFill(): void {
		$tally = $this->tally();
		$tally->add(session: $this->session('2026-09-01T09:00:00+00:00', '2026-09-01T10:00:00+00:00'), roomId: 'hall');

		$hall = $this->row($tally->report(unassignedLimit: 5), 'hall');

		$this->assertSame(1.0, $hall['hoursInUse']);
		$this->assertNull($hall['fill']);
	}//end testARoomWithoutCapacityHasNoFill()

	public function testASessionWithoutARoomIsListedAsUnassignedUpToTheLimit(): void {
		$tally = $this->tally();
		$tally->add(session: $this->session('2026-09-01T09:00:00+00:00', '2026-09-01T10:00:00+00:00', ['id' => 'one', 'title' => 'Maths']), roomId: '');
		$tally->add(session: $this->session('2026-09-01T10:00:00+00:00', '2026-09-01T11:00:00+00:00', ['id' => 'two', 'source' => 'ical']), roomId: '');

		$unassigned = $tally->unassigned(limit: 1);

		$this->assertSame(2, $unassigned['count']);
		$this->assertCount(1, $unassigned['sessions']);
		$this->assertSame(
			['id' => 'one', 'title' => 'Maths', 'startsAt' => '2026-09-01T09:00:00+00:00', 'source' => 'learniq'],
			$unassigned['sessions'][0]
		);
		$this->assertSame('ical', $tally->unassigned(limit: 5)['sessions'][1]['source']);
	}//end testASessionWithoutARoomIsListedAsUnassignedUpToTheLimit()

	public function testTheGridSplitsASessionOverTheHoursItTouches(): void {
		$tally = new RoomUseTally(
			rooms: ['lab' => ['name' => 'Lab', 'capacity' => 20]],
			days: ['2026-09-01' => ['weekday' => 2, 'opens' => 480, 'closes' => 600, 'minutes' => 120]],
			groupSizes: [],
		);
		$tally->add(session: $this->session('2026-09-01T08:30:00+00:00', '2026-09-01T09:30:00+00:00'), roomId: 'lab');

		$this->assertSame(
			[['weekday' => 2, 'hours' => [['hour' => 8, 'share' => 0.5], ['hour' => 9, 'share' => 0.5]]]],
			$tally->grid()
		);
	}//end testTheGridSplitsASessionOverTheHoursItTouches()

	public function testRoomsAreSortedByOccupancyAndHaveNoOccupancyWhenNeverOpen(): void {
		$tally = $this->tally();
		$tally->add(session: $this->session('2026-09-01T09:00:00+00:00', '2026-09-01T10:00:00+00:00'), roomId: 'hall');

		$rows = $tally->roomRows(openMinutes: 600);
		$this->assertSame(['hall', 'lab'], array_column($rows, 'roomId'));

		$closed = $tally->roomRows(openMinutes: 0);
		$this->assertNull($closed[0]['occupancy']);
	}//end testRoomsAreSortedByOccupancyAndHaveNoOccupancyWhenNeverOpen()
}//end class
