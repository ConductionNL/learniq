<?php

/**
 * StandbyCalendar: a teacher's weekly standby slots as dated blocks.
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
 * @spec openspec/specs/timetabling/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\StandbyCalendar;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * Weekly slots become one block per matching day, inside their validity.
 */
class StandbyCalendarScenarioTest extends TestCase {

	/**
	 * A calendar over the given slot rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The standby slot rows the register holds.
	 *
	 * @return StandbyCalendar
	 */
	private function calendar(array $rows): StandbyCalendar {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn($rows);

		return new StandbyCalendar($objects);
	}//end calendar()

	/**
	 * A weekly Tuesday slot for e.devries in 2026-2027.
	 *
	 * @return array<string, mixed>
	 */
	private function tuesdaySlot(): array {
		return [
			'id'         => 'slot-1',
			'teacherId'  => 'e.devries',
			'weekday'    => 'tuesday',
			'startsAt'   => '10:15',
			'endsAt'     => '11:05',
			'vestigingId' => 'main',
			'validFrom'  => '2026-08-01',
			'validUntil' => '2027-07-31',
		];
	}//end tuesdaySlot()

	/**
	 * Scenario: A coordinator puts a teacher on standby. The teacher's
	 * timetable shows a standby block every Tuesday at 10:15.
	 *
	 * @spec openspec/specs/timetabling/spec.md#scenario-a-coordinator-puts-a-teacher-on-standby
	 *
	 * @return void
	 */
	public function testAWeeklySlotIsABlockEveryTuesday(): void {
		$blocks = $this->calendar([$this->tuesdaySlot()])->blocksFor('e.devries', '2026-09-01', '2026-09-23');

		self::assertSame(['2026-09-01', '2026-09-08', '2026-09-15', '2026-09-22'], array_column($blocks, 'date'));
		self::assertSame(['10:15'], array_values(array_unique(array_column($blocks, 'startsAt'))));
		self::assertSame(['11:05'], array_values(array_unique(array_column($blocks, 'endsAt'))));
		self::assertSame('main', $blocks[0]['vestigingId']);
		self::assertSame('slot-1', $blocks[0]['slotId']);
	}//end testAWeeklySlotIsABlockEveryTuesday()

	/**
	 * A slot gives no block outside its validity, and another teacher's slot gives none at all.
	 *
	 * @return void
	 */
	public function testNoBlockOutsideValidityOrForAnotherTeacher(): void {
		$other = array_merge($this->tuesdaySlot(), ['id' => 'slot-2', 'teacherId' => 'j.smit']);
		$calendar = $this->calendar([$this->tuesdaySlot(), $other]);

		self::assertSame([], $calendar->blocksFor('e.devries', '2026-06-01', '2026-06-30'));
		self::assertSame(['slot-1'], array_values(array_unique(array_column($calendar->blocksFor('e.devries', '2026-09-01', '2026-09-10'), 'slotId'))));
	}//end testNoBlockOutsideValidityOrForAnotherTeacher()

	/**
	 * A one-off slot is a block on its date only.
	 *
	 * @return void
	 */
	public function testAOneOffSlotIsOneBlock(): void {
		$slot = array_merge($this->tuesdaySlot(), ['date' => '2026-09-15']);
		$blocks = $this->calendar([$slot])->blocksFor('e.devries', '2026-09-01', '2026-09-23');

		self::assertSame(['2026-09-15'], array_column($blocks, 'date'));
	}//end testAOneOffSlotIsOneBlock()

	/**
	 * A slot covers a lesson that overlaps it on the same day and location, and not one at another location.
	 *
	 * @return void
	 */
	public function testASlotCoversAnOverlappingLessonAtItsLocation(): void {
		$calendar = $this->calendar([]);
		$lesson = ['date' => '2026-09-15', 'weekday' => 'tuesday', 'from' => '10:30', 'to' => '11:20', 'location' => 'main'];

		self::assertTrue($calendar->covers($this->tuesdaySlot(), $lesson));
		self::assertFalse($calendar->covers($this->tuesdaySlot(), array_merge($lesson, ['location' => 'annex'])));
		self::assertFalse($calendar->covers($this->tuesdaySlot(), array_merge($lesson, ['from' => '11:05', 'to' => '11:55'])));
		self::assertFalse($calendar->covers($this->tuesdaySlot(), array_merge($lesson, ['weekday' => 'wednesday', 'date' => '2026-09-16'])));
	}//end testASlotCoversAnOverlappingLessonAtItsLocation()
}//end class
