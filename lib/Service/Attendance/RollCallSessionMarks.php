<?php

/**
 * Learniq Roll Call Session Marks
 *
 * The saved marks of many lessons in one read: an attendance-record read
 * with a sessionId IN filter (chunked and paged by RollCallPagedRows), split
 * per lesson and keyed by pupil the way RollCallReader::recordsOf keys one
 * lesson's marks. It replaces one read per lesson on a Today page, which
 * asked as many reads as the school had lessons that day.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-team-leaders-today-counts-her-pupils-in-four-tiles
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

use OCA\Learniq\Support\ObjectRow;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads the saved marks of many lessons at once, per lesson and by pupil.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-team-leaders-today-counts-her-pupils-in-four-tiles
 */
final class RollCallSessionMarks {
	use RollCallRows;

	/**
	 * Rows per page of the paged read.
	 */
	private const PAGE = 1000;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * The saved marks of each lesson, keyed by lesson and then by pupil; a later row wins.
	 *
	 * Every asked lesson is in the result, an unmarked one with no marks. Read
	 * past OpenRegister's rights like every roll-call read: the caller's groups
	 * were chosen by RollCallAccess before their lessons were asked for.
	 *
	 * @param list<string> $sessionIds The lessons.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-team-leaders-today-counts-her-pupils-in-four-tiles
	 */
	public function marksOf(array $sessionIds): array {
		$wanted = array_values(array_unique(array_filter($sessionIds, static fn (string $id): bool => $id !== '')));
		$marks = array_fill_keys($sessionIds, []);
		if ($wanted === []) {
			return $marks;
		}

		$rows = (new RollCallPagedRows(objectService: $this->objectService, cap: self::PAGE))->read(
			scope: ['register' => 'learniq', 'schema' => 'attendance-record'],
			field: 'sessionId',
			values: $wanted,
			filters: []
		);

		return $this->filed(marks: $marks, rows: $rows);
	}//end marksOf()

	/**
	 * The rows filed under their lesson and pupil; a later row wins, a row of an unasked lesson or without a pupil is left out.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $marks The asked lessons, each with the marks so far.
	 * @param iterable<mixed>                                    $rows  The attendance records as read.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function filed(array $marks, iterable $rows): array {
		foreach ($rows as $object) {
			$row = $this->toRow(object: $object);
			$sessionId = (string)($row['sessionId'] ?? '');
			$learnerId = (string)($row['learnerId'] ?? '');
			if ($learnerId !== '' && isset($marks[$sessionId]) === true) {
				$marks[$sessionId][$learnerId] = $row;
			}
		}

		return $marks;
	}//end filed()

	/**
	 * An OpenRegister result as an array with its id, as RollCallReader returns rows.
	 *
	 * @param mixed $object An entity or an array.
	 *
	 * @return array<string, mixed>
	 */
	private function toRow(mixed $object): array {
		$row = (new ObjectRow())->asArray(object: $object);
		if ($row !== [] && isset($row['id']) === false) {
			$row['id'] = $this->idOf(row: $row);
		}

		return $row;
	}//end toRow()
}//end class
