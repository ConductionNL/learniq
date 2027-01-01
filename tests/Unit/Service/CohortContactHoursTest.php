<?php

/**
 * Learniq CohortContactHours unit tests.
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
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-coordinator-compares-owed-given-and-attended-contact-hours
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CohortContactHours;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TypeError;

/**
 * One group's owed, given and attended hours keep the values they are given,
 * owed hours may be absent without an active plan, and a wrongly typed value
 * is refused.
 */
#[CoversClass(CohortContactHours::class)]
class CohortContactHoursTest extends TestCase {

	/**
	 * Every field keeps the value it was given.
	 *
	 * @return void
	 */
	public function testTheFieldsKeepTheirValues(): void {
		$hours = new CohortContactHours();
		$hours->cohort = ['id' => 'c-1', 'name' => '3A'];
		$hours->cohortId = 'c-1';
		$hours->courseNames = ['course-1' => 'Dutch'];
		$hours->margin = 10;
		$hours->owed = ['course-1' => 40.0];
		$hours->given = ['course-1' => 38.5];
		$hours->attended = ['learner-1' => ['course-1' => 36.0]];

		$this->assertSame(expected: ['id' => 'c-1', 'name' => '3A'], actual: $hours->cohort);
		$this->assertSame(expected: 'c-1', actual: $hours->cohortId);
		$this->assertSame(expected: ['course-1' => 'Dutch'], actual: $hours->courseNames);
		$this->assertSame(expected: 10, actual: $hours->margin);
		$this->assertSame(expected: ['course-1' => 40.0], actual: $hours->owed);
		$this->assertSame(expected: ['course-1' => 38.5], actual: $hours->given);
		$this->assertSame(expected: ['learner-1' => ['course-1' => 36.0]], actual: $hours->attended);
	}//end testTheFieldsKeepTheirValues()

	/**
	 * Without an active plan the owed hours are null.
	 *
	 * @return void
	 */
	public function testOwedHoursMayBeAbsent(): void {
		$hours = new CohortContactHours();
		$hours->owed = null;

		$this->assertNull(actual: $hours->owed);
	}//end testOwedHoursMayBeAbsent()

	/**
	 * A margin that is not a whole number is refused.
	 *
	 * @return void
	 */
	public function testANonNumericMarginIsRefused(): void {
		$hours = new CohortContactHours();

		$this->expectException(exception: TypeError::class);
		$hours->margin = 'ten';
	}//end testANonNumericMarginIsRefused()
}//end class
