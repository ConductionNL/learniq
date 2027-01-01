<?php

/**
 * AttendanceWindowAggregatorTest
 *
 * @category Test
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
 *
 * @spec openspec/specs/report-card/spec.md#scenario-composing-a-period-creates-one-reportcard-per-cohort-learner
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\AttendanceWindowAggregator;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Support\EntityRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * The window's session ids come from the sessions that overlap it, and the attendance
 * summary counts a learner's records in those sessions per status.
 */
#[CoversClass(AttendanceWindowAggregator::class)]
#[UsesClass(EntityRow::class)]
final class AttendanceWindowAggregatorTest extends TestCase {

	/**
	 * The mocked OpenRegister object service.
	 *
	 * @var ObjectService&Stub
	 */
	private ObjectService&Stub $objects;

	/**
	 * Builds the aggregator on a stubbed object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createStub(type: ObjectService::class);
	}//end setUp()

	/**
	 * Builds the aggregator.
	 *
	 * @return AttendanceWindowAggregator
	 */
	private function aggregator(): AttendanceWindowAggregator {
		return new AttendanceWindowAggregator(objectService: $this->objects);
	}//end aggregator()

	/**
	 * Only sessions that overlap the window are returned, once each, for every cohort.
	 *
	 * @return void
	 */
	public function testOnlySessionsOverlappingTheWindowAreReturnedOnce(): void {
		$this->objects->method('findAll')->willReturn(
			[
				['id' => 'inside', 'startsAt' => '2026-09-10T09:00:00+00:00', 'endsAt' => '2026-09-10T10:00:00+00:00'],
				['uuid' => 'by-uuid', 'startsAt' => '2026-09-11T09:00:00+00:00'],
				['id' => 'before', 'startsAt' => '2026-08-01T09:00:00+00:00', 'endsAt' => '2026-08-01T10:00:00+00:00'],
				['id' => 'after', 'startsAt' => '2026-11-01T09:00:00+00:00', 'endsAt' => '2026-11-01T10:00:00+00:00'],
				['id' => 'no-start', 'endsAt' => '2026-09-10T10:00:00+00:00'],
				['id' => 'bad-start', 'startsAt' => 'nonsense'],
				['startsAt' => '2026-09-12T09:00:00+00:00'],
			]
		);

		$ids = $this->aggregator()->fetchWindowSessionIds(cohortIds: ['c1', 'c2'], startDate: '2026-09-01', endDate: '2026-09-30');

		self::assertSame(expected: ['inside', 'by-uuid'], actual: $ids);
	}//end testOnlySessionsOverlappingTheWindowAreReturnedOnce()

	/**
	 * A session that starts before the window and ends inside it overlaps, and an unreadable end counts as the start.
	 *
	 * @return void
	 */
	public function testASessionEndingInsideTheWindowOverlapsAndAnUnreadableEndIsTheStart(): void {
		$this->objects->method('findAll')->willReturn(
			[
				['id' => 'straddles', 'startsAt' => '2026-08-31T23:00:00+00:00', 'endsAt' => '2026-09-01T02:00:00+00:00'],
				['id' => 'bad-end-before', 'startsAt' => '2026-08-31T23:00:00+00:00', 'endsAt' => 'nonsense'],
			]
		);

		$ids = $this->aggregator()->fetchWindowSessionIds(cohortIds: ['c1'], startDate: '2026-09-01', endDate: '2026-09-30');

		self::assertSame(expected: ['straddles'], actual: $ids);
	}//end testASessionEndingInsideTheWindowOverlapsAndAnUnreadableEndIsTheStart()

	/**
	 * Unreadable window bounds keep every session that has an id.
	 *
	 * @return void
	 */
	public function testUnreadableWindowBoundsKeepEverySession(): void {
		$this->objects->method('findAll')->willReturn([['id' => 's1'], ['id' => 's2', 'startsAt' => '2020-01-01']]);

		$ids = $this->aggregator()->fetchWindowSessionIds(cohortIds: ['c1'], startDate: 'not a date', endDate: '2026-09-30');

		self::assertSame(expected: ['s1', 's2'], actual: $ids);
	}//end testUnreadableWindowBoundsKeepEverySession()

	/**
	 * A window without sessions gives the empty summary with no percentage, and asks for no records.
	 *
	 * @return void
	 */
	public function testNoSessionsGivesTheEmptySummary(): void {
		$summary = $this->aggregator()->buildAttendanceSummary(learnerId: 'anna', sessionIds: []);

		self::assertSame(
			expected: [
				'presentCount' => 0,
				'absentUnexcusedCount' => 0,
				'absentExcusedCount' => 0,
				'lateCount' => 0,
				'leftEarlyCount' => 0,
				'attendancePercent' => null,
			],
			actual: $summary
		);
	}//end testNoSessionsGivesTheEmptySummary()

	/**
	 * Records in the window are counted per status and the percentage counts present, late and left-early.
	 *
	 * @return void
	 */
	public function testRecordsInTheWindowAreCountedPerStatus(): void {
		$this->objects->method('findAll')->willReturn(
			[
				['sessionId' => 's1', 'status' => 'present'],
				['sessionId' => 's2', 'status' => 'late'],
				['sessionId' => 's3', 'status' => 'left-early'],
				['sessionId' => 's4', 'status' => 'absent-unexcused'],
				['sessionId' => 's5', 'status' => 'absent-excused'],
				['sessionId' => 's1', 'status' => 'mystery'],
				['sessionId' => 'outside', 'status' => 'present'],
				['status' => 'present'],
			]
		);

		$summary = $this->aggregator()->buildAttendanceSummary(learnerId: 'anna', sessionIds: ['s1', 's2', 's3', 's4', 's5']);

		self::assertSame(expected: 1, actual: $summary['presentCount']);
		self::assertSame(expected: 1, actual: $summary['lateCount']);
		self::assertSame(expected: 1, actual: $summary['leftEarlyCount']);
		self::assertSame(expected: 1, actual: $summary['absentUnexcusedCount']);
		self::assertSame(expected: 1, actual: $summary['absentExcusedCount']);
		self::assertSame(expected: 50.0, actual: $summary['attendancePercent']);
	}//end testRecordsInTheWindowAreCountedPerStatus()

	/**
	 * A learner without records in the window has no percentage.
	 *
	 * @return void
	 */
	public function testALearnerWithoutRecordsInTheWindowHasNoPercentage(): void {
		$this->objects->method('findAll')->willReturn([['sessionId' => 'elsewhere', 'status' => 'present']]);

		$summary = $this->aggregator()->buildAttendanceSummary(learnerId: 'anna', sessionIds: ['s1']);

		self::assertNull(actual: $summary['attendancePercent']);
		self::assertSame(expected: 0, actual: $summary['presentCount']);
	}//end testALearnerWithoutRecordsInTheWindowHasNoPercentage()
}//end class
