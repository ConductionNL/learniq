<?php

/**
 * Characterisation tests for AttendanceWindowAggregator::buildAttendanceSummary().
 *
 * Pins the query, the window filter, every status counter, the unrecognised
 * status that counts toward the total only, and the attendance percentage.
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

use OCA\Learniq\Service\AttendanceWindowAggregator;
use OCA\Learniq\Support\EntityRow;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the per-learner attendance summary and the window's sessions.
 */
#[CoversClass(AttendanceWindowAggregator::class)]
#[UsesClass(EntityRow::class)]
class AttendanceWindowAggregatorSummaryTest extends TestCase {

	/**
	 * Recorded findAll configs.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $queries = [];

	/**
	 * The aggregator over the given attendance rows.
	 *
	 * @param array<int,mixed> $records Rows findAll returns.
	 *
	 * @return AttendanceWindowAggregator
	 */
	private function aggregator(array $records): AttendanceWindowAggregator {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($records): array {
				$this->queries[] = $config;
				return $records;
			}
		);

		return new AttendanceWindowAggregator($objects);
	}//end aggregator()

	/**
	 * No sessions: the empty summary and no query.
	 *
	 * @return void
	 */
	public function testNoSessionsIsTheEmptySummary(): void {
		self::assertSame(
			['presentCount' => 0, 'absentUnexcusedCount' => 0, 'absentExcusedCount' => 0, 'lateCount' => 0, 'leftEarlyCount' => 0, 'attendancePercent' => null],
			$this->aggregator([['sessionId' => 's1', 'status' => 'present']])->buildAttendanceSummary('lea', [])
		);
		self::assertSame([], $this->queries);
	}//end testNoSessionsIsTheEmptySummary()

	/**
	 * Only records of window sessions count; each status has its counter; an unknown one counts toward the total.
	 *
	 * @return void
	 */
	public function testCountsAndPercentage(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * Serialised record.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['sessionId' => 's2', 'status' => 'late'];
			}
		};
		$records = [
			['sessionId' => 's1', 'status' => 'present'],
			['sessionId' => 's1', 'status' => 'present'],
			$entity,
			['sessionId' => 's2', 'status' => 'left-early'],
			['sessionId' => 's3', 'status' => 'absent-unexcused'],
			['sessionId' => 's3', 'status' => 'absent-excused'],
			['sessionId' => 's3', 'status' => 'mystery'],
			['sessionId' => 's3'],
			['sessionId' => 'outside', 'status' => 'present'],
			['status' => 'present'],
			['sessionId' => '', 'status' => 'present'],
		];

		$summary = $this->aggregator($records)->buildAttendanceSummary('lea', ['s1', 's2', 's3']);

		self::assertSame(
			['presentCount' => 2, 'absentUnexcusedCount' => 1, 'absentExcusedCount' => 1, 'lateCount' => 1, 'leftEarlyCount' => 1, 'attendancePercent' => 50.0],
			$summary
		);
		self::assertSame(
			[['filters' => ['register' => 'learniq', 'schema' => 'attendance-record', 'learnerId' => 'lea'], 'limit' => 5000]],
			$this->queries
		);
	}//end testCountsAndPercentage()

	/**
	 * The percentage rounds to two decimals; no record in the window leaves it null.
	 *
	 * @return void
	 */
	public function testRoundingAndNoRecordInWindow(): void {
		$records = [
			['sessionId' => 's1', 'status' => 'present'],
			['sessionId' => 's1', 'status' => 'absent-unexcused'],
			['sessionId' => 's1', 'status' => 'absent-unexcused'],
		];
		self::assertSame(33.33, $this->aggregator($records)->buildAttendanceSummary('lea', ['s1'])['attendancePercent']);
		self::assertNull($this->aggregator($records)->buildAttendanceSummary('lea', ['s9'])['attendancePercent']);
	}//end testRoundingAndNoRecordInWindow()

	/**
	 * The aggregator over sessions per cohort.
	 *
	 * @param array<string,array<int,mixed>> $sessionsByCohort Rows findAll returns per cohortId.
	 *
	 * @return AttendanceWindowAggregator
	 */
	private function sessionAggregator(array $sessionsByCohort): AttendanceWindowAggregator {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($sessionsByCohort): array {
				$this->queries[] = $config;
				return ($sessionsByCohort[$config['filters']['cohortId']] ?? []);
			}
		);

		return new AttendanceWindowAggregator(objectService: $objects);
	}//end sessionAggregator()

	/**
	 * Only sessions overlapping the window are returned, deduplicated, one query per cohort.
	 *
	 * @return void
	 */
	public function testWindowSessionsOverlapTheWindow(): void {
		$sessions = [
			'c1' => [
				['id' => 'inside', 'startsAt' => '2026-03-10T09:00:00Z', 'endsAt' => '2026-03-10T10:00:00Z'],
				['uuid' => 'by-uuid', 'startsAt' => '2026-03-11T09:00:00Z'],
				['id' => 'ends-on-start', 'startsAt' => '2026-02-28T09:00:00Z', 'endsAt' => '2026-03-01T00:00:00Z'],
				['id' => 'ends-before', 'startsAt' => '2026-02-28T09:00:00Z', 'endsAt' => '2026-02-28T10:00:00Z'],
				['id' => 'starts-after', 'startsAt' => '2026-04-02T09:00:00Z', 'endsAt' => '2026-04-02T10:00:00Z'],
				['id' => 'starts-on-end', 'startsAt' => '2026-03-31T00:00:00Z'],
				['id' => 'no-start'],
				['id' => 'bad-start', 'startsAt' => 'not a date'],
				['id' => 'bad-end-in', 'startsAt' => '2026-03-12T09:00:00Z', 'endsAt' => 'garbage'],
				['id' => 'bad-end-before', 'startsAt' => '2026-02-01T09:00:00Z', 'endsAt' => 'garbage'],
				['startsAt' => '2026-03-13T09:00:00Z'],
			],
			'c2' => [
				['id' => 'inside', 'startsAt' => '2026-03-10T09:00:00Z', 'endsAt' => '2026-03-10T10:00:00Z'],
				['id' => 'other', 'startsAt' => '2026-03-20T09:00:00Z', 'endsAt' => '2026-03-20T10:00:00Z'],
			],
		];

		$ids = $this->sessionAggregator(sessionsByCohort: $sessions)->fetchWindowSessionIds(['c1', 'c2'], '2026-03-01', '2026-03-31');

		self::assertSame(expected: ['inside', 'by-uuid', 'ends-on-start', 'starts-on-end', 'bad-end-in', 'other'], actual: $ids);
		self::assertSame(
			expected: [
				['filters' => ['register' => 'learniq', 'schema' => 'session', 'cohortId' => 'c1'], 'limit' => 5000],
				['filters' => ['register' => 'learniq', 'schema' => 'session', 'cohortId' => 'c2'], 'limit' => 5000],
			],
			actual: $this->queries
		);
	}//end testWindowSessionsOverlapTheWindow()

	/**
	 * Unparseable window bounds include every session, even one without a start.
	 *
	 * @return void
	 */
	public function testUnparseableWindowIncludesEverySession(): void {
		$sessions = ['c1' => [['id' => 'a', 'startsAt' => '1999-01-01'], ['id' => 'b']]];

		$aggregator = $this->sessionAggregator(sessionsByCohort: $sessions);

		self::assertSame(expected: ['a', 'b'], actual: $aggregator->fetchWindowSessionIds(['c1'], 'nope', '2026-03-31'));
		self::assertSame(expected: ['a', 'b'], actual: $aggregator->fetchWindowSessionIds(['c1'], '2026-03-01', 'nope'));
		self::assertSame(expected: [], actual: $aggregator->fetchWindowSessionIds([], '2026-03-01', '2026-03-31'));
	}//end testUnparseableWindowIncludesEverySession()
}//end class
