<?php

/**
 * Learniq AttendanceRowReader
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads a learner's attendance records, stored summary rows and lesson dates as plain arrays.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

use OCA\Learniq\Support\ObjectRow;
use OCA\Learniq\Kernel\Contracts\AttendanceSummaryServiceInterface;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads without a session (background job, repair step), so `_rbac` and `_multitenancy` are off.
 *
 * @spec openspec/specs/attendance/spec.md
 */
class AttendanceRowReader {

	private const REGISTER = 'learniq';
	private const SESSION_SCHEMA = 'session';
	private const RECORD_SCHEMA = 'attendance-record';

	/**
	 * Upper bound on one learner's counted records (absences and late
	 * arrivals across every year they were at school).
	 */
	private const MAX_RECORDS = 5000;

	/**
	 * Lessons read per query.
	 */
	private const SESSION_CHUNK = 200;

	/**
	 * Lesson dates already read, by uuid; null when the lesson is unknown.
	 *
	 * @var array<string, array{date: string, minutes: int|null}|null>
	 */
	private array $cache = [];

	/**
	 * Turns one OpenRegister result into a plain array.
	 *
	 * @var ObjectRow
	 */
	private readonly ObjectRow $objectRow;

	/**
	 * Constructor.
	 *
	 * @param ObjectService               $objectService OpenRegister object access.
	 * @param AttendanceSummaryCalculator $calculator    Turns lesson rows into dates.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly AttendanceSummaryCalculator $calculator,
	) {
		$this->objectRow = new ObjectRow();
	}//end __construct()

	/**
	 * The date and length of each known lesson, read in chunks and cached.
	 *
	 * @param array<int,string> $ids Session uuids.
	 *
	 * @return array<string, array{date: string, minutes: int|null}>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-the-summary-follows-every-attendance-write
	 */
	public function days(array $ids): array {
		$ids = array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
		$missing = array_values(array_filter($ids, fn (string $id): bool => array_key_exists($id, $this->cache) === false));

		foreach (array_chunk($missing, self::SESSION_CHUNK) as $chunk) {
			$this->readChunk(chunk: $chunk);
		}

		$days = [];
		foreach ($ids as $id) {
			if (($this->cache[$id] ?? null) !== null) {
				$days[$id] = $this->cache[$id];
			}
		}

		return $days;
	}//end days()

	/**
	 * Read one chunk of lessons and remember each, known or not.
	 *
	 * @param array<int,string> $chunk Session uuids.
	 *
	 * @return void
	 */
	private function readChunk(array $chunk): void {
		$rows = $this->objectService->findAll(
			config: [
				'ids' => $chunk,
				'filters' => ['register' => self::REGISTER, 'schema' => self::SESSION_SCHEMA],
				'limit' => count($chunk),
			],
			_rbac: false,
			_multitenancy: false
		);
		$found = $this->calculator->sessionDays(rows: array_map(fn ($row): array => $this->plain(object: $row), $rows));
		foreach ($chunk as $id) {
			$this->cache[$id] = ($found[$id] ?? null);
		}
	}//end readChunk()

	/**
	 * The learner's absences and late arrivals.
	 *
	 * @param string $learnerId Nextcloud user id.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-the-summary-follows-every-attendance-write
	 */
	public function countedRecords(string $learnerId): array {
		$rows = $this->objectService->findAll(
			config: [
				'filters' => [
					'register' => self::REGISTER,
					'schema' => self::RECORD_SCHEMA,
					'learnerId' => $learnerId,
					// A list is an IN filter.
					'status' => AttendanceSummaryCalculator::COUNTED_STATUSES,
				],
				'limit' => self::MAX_RECORDS,
			],
			_rbac: false,
			_multitenancy: false
		);

		$records = [];
		foreach ($rows as $row) {
			$record = $this->plain(object: $row);
			// Never let a widened answer count another pupil's records.
			if (($record['learnerId'] ?? null) === $learnerId) {
				$records[] = $record;
			}
		}

		return $records;
	}//end countedRecords()

	/**
	 * The learner's stored summaries, keyed by school year.
	 *
	 * @param string $learnerId Nextcloud user id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-the-summary-follows-every-attendance-write
	 */
	public function storedRows(string $learnerId): array {
		$rows = $this->objectService->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => AttendanceSummaryServiceInterface::SUMMARY_SCHEMA, 'learnerId' => $learnerId],
				'limit' => 100,
			],
			_rbac: false,
			_multitenancy: false
		);

		$byYear = [];
		foreach ($rows as $row) {
			$summary = $this->plain(object: $row);
			$year = $summary['schoolYear'] ?? null;
			if (($summary['learnerId'] ?? null) === $learnerId && is_string($year) === true && $year !== '') {
				$byYear[$year] = $summary;
			}
		}

		return $byYear;
	}//end storedRows()

	/**
	 * An OpenRegister result as an array.
	 *
	 * @param mixed $object An entity or an array.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/attendance/spec.md
	 */
	public function plain(mixed $object): array {
		return $this->objectRow->asArray(object: $object);
	}//end plain()
}//end class
