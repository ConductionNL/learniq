<?php

/**
 * Learniq CourseDayPlaces
 *
 * The places of a course day: how many are taken, which other days of the
 * course could take its participants, and moving the rows that hold a place.
 *
 * @category Service
 * @package  OCA\Learniq\Service\CourseDay
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CourseDay;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Counts and moves the places of course days.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
 */
class CourseDayPlaces {
	use CourseDayRows;

	/**
	 * The register.
	 *
	 * @var string
	 */
	private const REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService  $objectService The OpenRegister object service.
	 * @param ITimeFactory   $time          The clock.
	 * @param CourseDayFacts $facts         The readings of a day's rows.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly ITimeFactory $time,
		private readonly CourseDayFacts $facts = new CourseDayFacts(),
	) {
	}//end __construct()

	/**
	 * The other coming days of a course that could take a day's participants, earliest first.
	 *
	 * @param string $courseId The course uuid.
	 * @param string $cohortId The day the participants leave.
	 *
	 * @return list<array{id: string, name: string, date: string, free: int|null}>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function alternatives(string $courseId, string $cohortId): array {
		$today = $this->time->getDateTime()->format('Y-m-d');
		$days  = [];
		foreach ($this->many(schema: 'cohort', filters: ['courseId' => $courseId]) as $other) {
			if ($this->isCandidate(other: $other, cohortId: $cohortId) === false) {
				continue;
			}

			$day = $this->alternative(other: $other, today: $today);
			if ($day !== null) {
				$days[] = $day;
			}
		}

		usort($days, static fn (array $a, array $b): int => strcmp((string)$a['date'], (string)$b['date']));

		return $days;
	}//end alternatives()

	/**
	 * Whether another cohort may take this day's participants at all: not this
	 * day itself and not cancelled.
	 *
	 * @param array<string, mixed> $other    The other cohort.
	 * @param string               $cohortId This day's uuid.
	 *
	 * @return bool
	 */
	private function isCandidate(array $other, string $cohortId): bool {
		$id = self::idOf(row: $other);

		return $id !== '' && $id !== $cohortId && $this->facts->decision(value: ($other['goDecision'] ?? null)) !== 'no-go';
	}//end isCandidate()

	/**
	 * Another cohort as an alternative, or null when it is past, undated or has no free place.
	 *
	 * @param array<string, mixed> $other The other cohort.
	 * @param string               $today Today (Y-m-d).
	 *
	 * @return array{id: string, name: string, date: string, free: int|null}|null
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	private function alternative(array $other, string $today): ?array {
		$id   = self::idOf(row: $other);
		$date = $this->facts->lastDay(sessions: $this->many(schema: 'session', filters: ['cohortId' => $id]));
		if ($date === null || $date < $today) {
			return null;
		}

		$free = $this->freePlaces(cohortId: $id, capacity: $this->facts->intOrNull(value: ($other['capacity'] ?? null)));
		if ($free !== null && $free <= 0) {
			return null;
		}

		return ['id' => $id, 'name' => (string)($other['name'] ?? ''), 'date' => $date, 'free' => $free];
	}//end alternative()

	/**
	 * The free places of a cohort, or null without a maximum.
	 *
	 * @param string   $cohortId The cohort uuid.
	 * @param int|null $capacity Its maximum.
	 *
	 * @return int|null
	 */
	private function freePlaces(string $cohortId, ?int $capacity): ?int {
		if ($capacity === null || $capacity <= 0) {
			return null;
		}

		return ($capacity - $this->placesTaken(cohortId: $cohortId));
	}//end freePlaces()

	/**
	 * The last day with this id in a list of days, or null.
	 *
	 * @param list<array{id: string, free: int|null}> $days The days.
	 * @param string                                   $id   The id.
	 *
	 * @return array{id: string, free: int|null}|null
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function dayById(array $days, string $id): ?array {
		$found = null;
		foreach ($days as $day) {
			if ($day['id'] === $id) {
				$found = $day;
			}
		}

		return $found;
	}//end dayById()

	/**
	 * Move every row of a schema that holds a place from one day to another.
	 *
	 * @param string                         $schema `course-booking` or `enrolment`.
	 * @param array{from: string, to: string} $route  The day they leave and the day they go to.
	 *
	 * @return int How many rows moved.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function moveRows(string $schema, array $route): int {
		$moved = 0;
		foreach ($this->many(schema: $schema, filters: ['cohortId' => $route['from']]) as $row) {
			if ($this->holdsPlace(schema: $schema, row: $row) === true) {
				$this->moveRow(schema: $schema, row: $row, targetId: $route['to']);
				$moved++;
			}
		}

		return $moved;
	}//end moveRows()

	/**
	 * Whether a booking (not cancelled) or an enrolment (placed) holds a place.
	 *
	 * @param string               $schema `course-booking` or `enrolment`.
	 * @param array<string, mixed> $row    The row.
	 *
	 * @return bool
	 */
	private function holdsPlace(string $schema, array $row): bool {
		if ($schema === 'course-booking') {
			return $this->facts->isCancelled(booking: $row) === false;
		}

		return $this->facts->isPlaced(enrolment: $row);
	}//end holdsPlace()

	/**
	 * Point a booking or enrolment at another course day.
	 *
	 * @param string               $schema   The schema slug.
	 * @param array<string, mixed> $row      The row.
	 * @param string               $targetId The day to move it to.
	 *
	 * @return void
	 */
	private function moveRow(string $schema, array $row, string $targetId): void {
		$this->objectService->saveObject(
			object: array_merge($row, ['cohortId' => $targetId]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: $schema),
				uuid: self::idOf(row: $row)
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end moveRow()

	/**
	 * The places taken on a course day.
	 *
	 * @param string $cohortId The cohort uuid.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
	 */
	public function placesTaken(string $cohortId): int {
		return $this->facts->participants(
			bookings: $this->many(schema: 'course-booking', filters: ['cohortId' => $cohortId]),
			enrolments: $this->many(schema: 'enrolment', filters: ['cohortId' => $cohortId])
		);
	}//end placesTaken()

	/**
	 * A row's id, falling back to its uuid, or ''.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['uuid'] ?? ''));
	}//end idOf()
}//end class
