<?php

/**
 * Learniq DisplayScreenLesson unit tests.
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

use OCA\Learniq\Service\DisplayScreenLesson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The pinned public shape of one lesson on a display screen.
 */
#[CoversClass(\OCA\Learniq\Service\DisplayScreenLesson::class)]
class DisplayScreenLessonTest extends TestCase {

	/**
	 * A screen that shows teachers carries the teacher code; a room change is marked as another room.
	 *
	 * @return void
	 */
	public function testTeacherCodeAndRoomChange(): void {
		$row = [
			'startsAt' => '2026-10-05T08:30:00+02:00',
			'endsAt' => '2026-10-05T09:20:00+02:00',
			'groupReference' => '4H',
			'title' => 'Engels',
			'roomId' => 'r-9',
			'location' => 'Aula',
			'teacherReference' => 'JAN',
			'changeReasonKind' => 'room-unavailable',
		];

		self::assertSame(
			[
				'startsAt' => '2026-10-05T08:30:00+02:00',
				'endsAt' => '2026-10-05T09:20:00+02:00',
				'group' => '4H',
				'subject' => 'Engels',
				'room' => 'Aula',
				'teacherCode' => 'JAN',
				'change' => 'other-room',
			],
			(new DisplayScreenLesson())->shape(row: $row, view: ['cohorts' => [], 'rooms' => [], 'showTeacher' => true])
		);
	}//end testTeacherCodeAndRoomChange()

	/**
	 * A screen that hides teachers carries no code, and a lesson without change marks none.
	 *
	 * @return void
	 */
	public function testNoTeacherAndNoChange(): void {
		$shape = (new DisplayScreenLesson())->shape(
			row: ['cohortId' => 'c-1', 'subject' => 'Wiskunde', 'roomId' => 'r-1', 'teacherReference' => 'JAN', 'substituteTeacherId' => ''],
			view: ['cohorts' => ['c-1' => '4 havo'], 'rooms' => ['r-1' => ['name' => 'Lokaal 1']], 'showTeacher' => false]
		);

		self::assertSame(['4 havo', 'Wiskunde', 'Lokaal 1', null, null], [$shape['group'], $shape['subject'], $shape['room'], $shape['teacherCode'], $shape['change']]);
	}//end testNoTeacherAndNoChange()
}//end class
