<?php

/**
 * A scheduled lesson shows with its group, room and `scheduled` state.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

use OCA\Learniq\Service\LessonNoteReader;
use OCA\Learniq\Service\TimetableProjector;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Scenario "A planner schedules a lesson": the lesson is `scheduled` and shows
 * with the group and the room it was planned in.
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-a-lesson-is-scheduled-with-a-time-a-room-and-a-teacher
 *
 * @covers \OCA\Learniq\Service\TimetableProjector
 */
class ScheduledLessonProjectionTest extends TestCase {

	/**
	 * A lesson for 3HV-B in A1.12 on Tuesday 10:15 to 11:05 comes back scheduled, with its group and room.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-planner-schedules-a-lesson
	 */
	public function testALessonShowsWithItsGroupRoomAndScheduledState(): void {
		$projector = new TimetableProjector(logger: new NullLogger(), noteReader: $this->createMock(type: LessonNoteReader::class));
		$lesson = [
			'id' => 'lesson-1',
			'title' => 'Wiskunde 3HV-B',
			'cohortId' => 'cohort-3hvb',
			'roomId' => 'room-a112',
			'startsAt' => '2026-12-29T10:15:00+00:00',
			'endsAt' => '2026-12-29T11:05:00+00:00',
			'lifecycle' => 'scheduled',
		];
		$other = ['id' => 'lesson-2', 'cohortId' => 'cohort-3hvb', 'startsAt' => '2027-02-02T10:15:00+00:00', 'endsAt' => '2027-02-02T11:05:00+00:00', 'lifecycle' => 'scheduled'];

		$shown = $projector->windowedSessions(
			rawSessions: [$lesson, $other],
			window: ['2026-12-28T00:00:00+00:00', '2027-01-04T00:00:00+00:00'],
			roomCache: ['room-a112' => ['id' => 'room-a112', 'name' => 'A1.12', 'capacity' => 30]]
		);

		self::assertCount(expectedCount: 1, haystack: $shown);
		self::assertSame(expected: 'lesson-1', actual: $shown[0]['id']);
		self::assertSame(expected: 'scheduled', actual: $shown[0]['lifecycle']);
		self::assertSame(expected: 'cohort-3hvb', actual: $shown[0]['cohortId']);
		self::assertSame(expected: 'room-a112', actual: $shown[0]['roomId']);
		self::assertSame(expected: 'A1.12', actual: $shown[0]['room']['name']);
		self::assertSame(expected: '2026-12-29T10:15:00+00:00', actual: $shown[0]['startsAt']);
	}//end testALessonShowsWithItsGroupRoomAndScheduledState()
}//end class
