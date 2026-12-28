<?php

/**
 * The room names of an exam sitting read as one line.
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
 *
 * @spec openspec/specs/exam-schedule/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\RoomNameList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A sitting names its rooms in order, skips a room nobody named and says nothing when no room has a name.
 */
#[CoversClass(\OCA\Learniq\Service\RoomNameList::class)]
final class RoomNameListTest extends TestCase {

	/**
	 * Build a list that reads room names from a fixed map.
	 *
	 * @param array<string, string|null> $names The room names by id.
	 *
	 * @return RoomNameList
	 */
	private function list(array $names): RoomNameList {
		return new RoomNameList(nameOf: static fn (mixed $roomId): ?string => ($names[(string)$roomId] ?? null));
	}//end list()

	/**
	 * The names come in the order of the room ids, separated by commas.
	 *
	 * @return void
	 */
	public function testTheRoomsAreNamedInOrder(): void {
		$list = $this->list(names: ['r1' => 'Room 1.04', 'r2' => 'Workshop']);

		self::assertSame(expected: 'Workshop, Room 1.04', actual: $list->joined(roomIds: ['r2', 'r1']));
	}//end testTheRoomsAreNamedInOrder()

	/**
	 * A room nobody named is skipped, not shown as an empty name.
	 *
	 * @return void
	 */
	public function testAnUnnamedRoomIsSkipped(): void {
		$list = $this->list(names: ['r1' => 'Room 1.04']);

		self::assertSame(expected: 'Room 1.04', actual: $list->joined(roomIds: ['gone', 'r1']));
	}//end testAnUnnamedRoomIsSkipped()

	/**
	 * No room list, an empty one or only unnamed rooms name no room.
	 *
	 * @return void
	 */
	public function testNoNamedRoomNamesNoRoom(): void {
		$list = $this->list(names: []);

		self::assertNull(actual: $list->joined(roomIds: null));
		self::assertNull(actual: $list->joined(roomIds: []));
		self::assertNull(actual: $list->joined(roomIds: ['gone']));
	}//end testNoNamedRoomNamesNoRoom()
}//end class
