<?php

/**
 * Learniq AttendanceRowReaderTest
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md#requirement-the-summary-follows-every-attendance-write
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\AttendanceRowReader;
use OCA\Learniq\Service\Attendance\AttendanceSummaryCalculator;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * The reads a recount makes: counted records, stored rows and lesson dates.
 *
 * @spec openspec/specs/attendance/spec.md#requirement-the-summary-follows-every-attendance-write
 */
class AttendanceRowReaderTest extends TestCase {

	/**
	 * A widened answer never lets another pupil's records or rows count.
	 *
	 * @return void
	 */
	public function testAnotherLearnersRowsAreLeftOut(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn(
			[
				['learnerId' => 'pupil-1', 'schoolYear' => '2025-2026'],
				['learnerId' => 'pupil-2', 'schoolYear' => '2025-2026'],
				['learnerId' => 'pupil-1', 'schoolYear' => ''],
			]
		);
		$reader = new AttendanceRowReader(objectService: $objects, calculator: new AttendanceSummaryCalculator());

		self::assertCount(2, $reader->countedRecords(learnerId: 'pupil-1'));
		self::assertSame(['2025-2026'], array_keys($reader->storedRows(learnerId: 'pupil-1')));
		self::assertSame('pupil-1', $reader->storedRows(learnerId: 'pupil-1')['2025-2026']['learnerId']);
	}//end testAnotherLearnersRowsAreLeftOut()

	/**
	 * A lesson is read once, known or not, and unknown lessons are left out.
	 *
	 * @return void
	 */
	public function testALessonIsReadOnce(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects(self::once())->method('findAll')->willReturn(
			[['id' => 's-1', 'startsAt' => '2026-03-02T08:30:00+01:00', 'endsAt' => '2026-03-02T09:20:00+01:00']]
		);
		$reader = new AttendanceRowReader(objectService: $objects, calculator: new AttendanceSummaryCalculator());

		$first = $reader->days(ids: ['s-1', 's-unknown', '']);
		$second = $reader->days(ids: ['s-1', 's-unknown']);

		self::assertSame(['s-1'], array_keys($first));
		self::assertSame($first, $second);
	}//end testALessonIsReadOnce()
}//end class
