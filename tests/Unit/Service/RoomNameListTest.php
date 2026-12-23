<?php

/**
 * Tests for RoomNameList: the names of a sitting's rooms as one line.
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
 * @spec openspec/specs/exam-schedule/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\RoomNameList;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Learniq\Service\RoomNameList
 */
class RoomNameListTest extends TestCase {

	/**
	 * The named rooms are joined in the sitting's order; a room without a
	 * name is left out.
	 *
	 * @return void
	 */
	public function testJoinsTheNamedRoomsInOrder(): void {
		$names = ['r1' => 'Aula', 'r2' => null, 'r3' => 'Lokaal 12'];
		$list = new RoomNameList(nameOf: static fn (mixed $roomId): ?string => $names[$roomId] ?? null);

		self::assertSame('Aula, Lokaal 12', $list->joined(roomIds: ['r1', 'r2', 'r3']));
	}//end testJoinsTheNamedRoomsInOrder()

	/**
	 * No list of rooms, or no room with a name, gives no line.
	 *
	 * @return void
	 */
	public function testNoNamedRoomGivesNull(): void {
		$list = new RoomNameList(nameOf: static fn (mixed $roomId): ?string => null);

		self::assertNull($list->joined(roomIds: 'r1'));
		self::assertNull($list->joined(roomIds: []));
		self::assertNull($list->joined(roomIds: ['r1', 'r2']));
	}//end testNoNamedRoomGivesNull()
}//end class
