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
			objectService: $this->createMock(originalClassName: ObjectService::class),
			time: $this->createMock(originalClassName: ITimeFactory::class)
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
}//end class
