<?php

/**
 * Unit tests for CourseDayPlaces::dayById, the lookup in a list of alternative course days.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CourseDay;

use OCA\Learniq\Service\CourseDay\CourseDayPlaces;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CourseDayPlaces.
 */
#[CoversClass(CourseDayPlaces::class)]
class CourseDayPlacesTest extends TestCase {

	/**
	 * The places over mocks that are never called by `dayById`.
	 *
	 * @return CourseDayPlaces
	 */
	private function places(): CourseDayPlaces {
		return new CourseDayPlaces(
			objectService: $this->createMock(type: ObjectService::class),
			time: $this->createMock(type: ITimeFactory::class)
		);
	}//end places()

	/**
	 * The day with the id is returned with its free places.
	 *
	 * @return void
	 */
	public function testDayByIdFindsTheDayWithThatId(): void {
		$days = [['id' => 'k-1', 'free' => 4], ['id' => 'k-2', 'free' => null]];

		$this->assertSame(expected: ['id' => 'k-2', 'free' => null], actual: $this->places()->dayById(days: $days, id: 'k-2'));
	}//end testDayByIdFindsTheDayWithThatId()

	/**
	 * When the id appears more than once the last day wins.
	 *
	 * @return void
	 */
	public function testDayByIdReturnsTheLastDayWithThatId(): void {
		$days = [['id' => 'k-1', 'free' => 4], ['id' => 'k-1', 'free' => 1]];

		$this->assertSame(expected: ['id' => 'k-1', 'free' => 1], actual: $this->places()->dayById(days: $days, id: 'k-1'));
	}//end testDayByIdReturnsTheLastDayWithThatId()

	/**
	 * An unknown id, or an empty list, gives null.
	 *
	 * @return void
	 */
	public function testDayByIdIsNullForAnUnknownIdOrNoDays(): void {
		$this->assertNull($this->places()->dayById(days: [['id' => 'k-1', 'free' => 4]], id: 'k-9'));
		$this->assertNull($this->places()->dayById(days: [], id: 'k-1'));
	}//end testDayByIdIsNullForAnUnknownIdOrNoDays()

	/**
	 * Places over an object service holding the given rows per schema, answering the cohortId filter.
	 *
	 * @param array<string, list<array<string, mixed>>> $rows     The rows per schema slug.
	 * @param string                                     $today    Today, Y-m-d.
	 * @param ObjectService                              $service  The object service to fill.
	 *
	 * @return CourseDayPlaces
	 */
	private function placesOver(array $rows, string $today, ObjectService $service): CourseDayPlaces {
		$service->method('findAll')->willReturnCallback(
			static function (array $config) use ($rows): array {
				$filters = $config['filters'];
				$found   = [];
				foreach (($rows[$filters['schema']] ?? []) as $row) {
					$match = true;
					foreach (['courseId', 'cohortId'] as $field) {
						if (isset($filters[$field]) === true && ($row[$field] ?? null) !== $filters[$field]) {
							$match = false;
						}
					}

					if ($match === true) {
						$found[] = $row;
					}
				}

				return $found;
			}
		);
		$time = $this->createStub(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime($today));

		return new CourseDayPlaces(objectService: $service, time: $time);
	}//end placesOver()

	/**
	 * Alternatives skip this day, a no-go day, a past day and a full one, and come back by date.
	 *
	 * @return void
	 */
	public function testAlternativesListsOnlyFutureDaysWithFreePlacesByDate(): void {
		$rows = [
			'cohort'         => [
				['id' => 'k-this', 'courseId' => 'c', 'capacity' => 10],
				['id' => 'k-nogo', 'courseId' => 'c', 'capacity' => 10, 'goDecision' => 'no-go'],
				['id' => 'k-past', 'courseId' => 'c', 'capacity' => 10],
				['id' => 'k-full', 'courseId' => 'c', 'capacity' => 1],
				['id' => 'k-late', 'courseId' => 'c', 'name' => 'Late day', 'capacity' => 4],
				['id' => 'k-open', 'courseId' => 'c', 'name' => 'Open day'],
				['id' => 'k-nodate', 'courseId' => 'c', 'capacity' => 4],
				['name' => 'No id', 'courseId' => 'c'],
				['id' => 'k-other-course', 'courseId' => 'x'],
			],
			'session'        => [
				['cohortId' => 'k-this', 'startsAt' => '2027-02-01T09:00:00'],
				['cohortId' => 'k-nogo', 'startsAt' => '2027-02-01T09:00:00'],
				['cohortId' => 'k-past', 'startsAt' => '2026-11-01T09:00:00'],
				['cohortId' => 'k-full', 'startsAt' => '2027-02-01T09:00:00'],
				['cohortId' => 'k-late', 'startsAt' => '2027-03-05T09:00:00'],
				['cohortId' => 'k-open', 'startsAt' => '2027-01-10T09:00:00'],
			],
			'course-booking' => [
				['id' => 'b1', 'cohortId' => 'k-full', 'participantCount' => 1],
				['id' => 'b2', 'cohortId' => 'k-late', 'participantCount' => 3],
				['id' => 'b3', 'cohortId' => 'k-late', 'participantCount' => 5, 'lifecycle' => 'cancelled'],
			],
		];

		$places = $this->placesOver(rows: $rows, today: '2026-12-31', service: $this->createStub(type: ObjectService::class));

		$this->assertSame(
			expected: [
				['id' => 'k-open', 'name' => 'Open day', 'date' => '2027-01-10', 'free' => null],
				['id' => 'k-late', 'name' => 'Late day', 'date' => '2027-03-05', 'free' => 1],
			],
			actual: $places->alternatives(courseId: 'c', cohortId: 'k-this')
		);
	}//end testAlternativesListsOnlyFutureDaysWithFreePlacesByDate()

	/**
	 * A day whose last session is today still counts as an alternative.
	 *
	 * @return void
	 */
	public function testAlternativesKeepsADayThatEndsToday(): void {
		$rows   = [
			'cohort'  => [['id' => 'k-1', 'courseId' => 'c']],
			'session' => [['cohortId' => 'k-1', 'startsAt' => '2026-12-31T09:00:00']],
		];
		$places = $this->placesOver(rows: $rows, today: '2026-12-31', service: $this->createStub(type: ObjectService::class));

		$this->assertCount(expectedCount: 1, haystack: $places->alternatives(courseId: 'c', cohortId: 'k-0'));
		$this->assertSame(expected: [], actual: $places->alternatives(courseId: 'none', cohortId: 'k-0'));
	}//end testAlternativesKeepsADayThatEndsToday()

	/**
	 * Places taken count the placed enrolments and the live bookings of the day.
	 *
	 * @return void
	 */
	public function testPlacesTakenCountsBookingsAndPlacedEnrolments(): void {
		$rows   = [
			'course-booking' => [
				['id' => 'b1', 'cohortId' => 'k', 'participantCount' => 2],
				['id' => 'b2', 'cohortId' => 'k', 'participantCount' => 4, 'lifecycle' => 'cancelled'],
			],
			'enrolment'      => [
				['id' => 'e1', 'cohortId' => 'k', 'lifecycle' => 'active'],
				['id' => 'e2', 'cohortId' => 'k', 'lifecycle' => 'withdrawn'],
			],
		];
		$places = $this->placesOver(rows: $rows, today: '2026-12-31', service: $this->createStub(type: ObjectService::class));

		$this->assertSame(expected: 3, actual: $places->placesTaken(cohortId: 'k'));
		$this->assertSame(expected: 0, actual: $places->placesTaken(cohortId: 'empty'));
	}//end testPlacesTakenCountsBookingsAndPlacedEnrolments()

	/**
	 * Moving rows saves only those that hold a place, with the new cohort, and counts them.
	 *
	 * @return void
	 */
	public function testMoveRowsMovesOnlyRowsThatHoldAPlace(): void {
		$rows    = [
			'enrolment' => [
				['id' => 'e1', 'cohortId' => 'from', 'lifecycle' => 'active'],
				['id' => 'e2', 'cohortId' => 'from', 'lifecycle' => 'withdrawn'],
				['uuid' => 'e3', 'cohortId' => 'from'],
				['id' => 'e4', 'cohortId' => 'elsewhere', 'lifecycle' => 'active'],
			],
		];
		$service = $this->createMock(type: ObjectService::class);
		$saved   = [];
		$service->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved): ObjectEntity {
				$saved[] = $object;

				return $this->createStub(type: ObjectEntity::class);
			}
		);
		$places = $this->placesOver(rows: $rows, today: '2026-12-31', service: $service);

		$moved = $places->moveRows(schema: 'enrolment', route: ['from' => 'from', 'to' => 'to']);

		$this->assertSame(expected: 2, actual: $moved);
		$this->assertSame(expected: ['to', 'to'], actual: array_column($saved, 'cohortId'));
		$this->assertSame(expected: ['e1', 'e3'], actual: array_map(static fn (array $row): string => (string)($row['id'] ?? $row['uuid']), $saved));
	}//end testMoveRowsMovesOnlyRowsThatHoldAPlace()

	/**
	 * Bookings move unless cancelled.
	 *
	 * @return void
	 */
	public function testMoveRowsLeavesACancelledBooking(): void {
		$rows    = ['course-booking' => [
			['id' => 'b1', 'cohortId' => 'from'],
			['id' => 'b2', 'cohortId' => 'from', 'lifecycle' => 'cancelled'],
		]];
		$service = $this->createMock(type: ObjectService::class);
		$service->expects($this->once())->method('saveObject')->willReturn($this->createStub(type: ObjectEntity::class));
		$places = $this->placesOver(rows: $rows, today: '2026-12-31', service: $service);

		$this->assertSame(expected: 1, actual: $places->moveRows(schema: 'course-booking', route: ['from' => 'from', 'to' => 'to']));
	}//end testMoveRowsLeavesACancelledBooking()
}//end class
