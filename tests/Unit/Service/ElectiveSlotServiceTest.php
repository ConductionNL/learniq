<?php

/**
 * Tests for ElectiveSlotService: which electives are read at all.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/timetable-student-choice/spec.md#requirement-clash-warning-when-choosing
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeZone;
use OCA\Learniq\Service\ElectiveSlotService;
use OCA\Learniq\Service\PersonalTimetableService;
use OCA\Learniq\Timetabling\Source\TimetableSourceResolver;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ElectiveSlotService.
 */
#[CoversClass(\OCA\Learniq\Service\ElectiveSlotService::class)]
class ElectiveSlotServiceTest extends TestCase {

	/**
	 * An empty course id is never looked up, and with no readable course no
	 * lessons are asked of the source.
	 *
	 * @return void
	 */
	public function testAnEmptyCourseIdIsNeverRead(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');
		$sources = $this->createMock(TimetableSourceResolver::class);
		$sources->expects($this->never())->method('current');
		$timetable = $this->createMock(PersonalTimetableService::class);
		$timetable->expects($this->never())->method('forUser');

		$slots = (new ElectiveSlotService(objectService: $objects, sources: $sources, timetable: $timetable))->slots(
			uid: 'pupil-1',
			query: ['now' => 1767596400, 'courseIds' => [''], 'withCore' => false, 'zone' => new DateTimeZone('Europe/Amsterdam')]
		);

		self::assertSame(['courses' => [], 'core' => []], $slots);
	}//end testAnEmptyCourseIdIsNeverRead()
}//end class
