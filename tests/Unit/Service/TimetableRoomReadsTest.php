<?php

/**
 * TimetableRoomReadsTest
 *
 * @category Test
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
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-signed-in-user-can-see-their-own-upcoming-sessions
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\TimetableRoomReads;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Support\ObjectRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Rooms are read in one batch, a room the batch did not name is read on its own,
 * and a room that cannot be read is left out.
 */
#[CoversClass(TimetableRoomReads::class)]
#[UsesClass(ObjectRow::class)]
final class TimetableRoomReadsTest extends TestCase {

	/**
	 * The mocked OpenRegister object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * Builds the mocked object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(type: ObjectService::class);
	}//end setUp()

	/**
	 * Several rooms are read in one call and keyed by the id or uuid they were asked by.
	 *
	 * @return void
	 */
	public function testSeveralRoomsAreReadInOneCallAndKeyedByTheirAskedId(): void {
		$this->objects->expects($this->once())->method('findAll')
			->with(
				[
					'ids' => ['r1', 'uuid-2'],
					'filters' => ['register' => 'learniq', 'schema' => 'room'],
					'limit' => 2,
				]
			)
			->willReturn([['id' => 'r1', 'name' => 'Room 1'], ['id' => 'internal', 'uuid' => 'uuid-2', 'name' => 'Room 2']]);

		$rooms = (new TimetableRoomReads(objectService: $this->objects))->byIds(roomIds: ['r1', 'uuid-2']);

		self::assertSame(expected: ['r1', 'uuid-2'], actual: array_keys($rooms));
		self::assertSame(expected: 'Room 1', actual: $rooms['r1']['name']);
		self::assertSame(expected: 'Room 2', actual: $rooms['uuid-2']['name']);
	}//end testSeveralRoomsAreReadInOneCallAndKeyedByTheirAskedId()

	/**
	 * One room is read on its own, with no batch read first.
	 *
	 * @return void
	 */
	public function testOneRoomIsReadOnItsOwn(): void {
		$this->objects->expects($this->once())->method('findAll')
			->with(
				[
					'ids' => ['slug-room'],
					'filters' => ['register' => 'learniq', 'schema' => 'room'],
					'limit' => 1,
				]
			)
			->willReturn([['id' => 'abc', 'name' => 'Slugged']]);

		$rooms = (new TimetableRoomReads(objectService: $this->objects))->byIds(roomIds: ['slug-room']);

		self::assertSame(expected: ['slug-room'], actual: array_keys($rooms));
		self::assertSame(expected: 'Slugged', actual: $rooms['slug-room']['name']);
	}//end testOneRoomIsReadOnItsOwn()

	/**
	 * A room the batch did not name is read on its own, and a room that cannot be read is left out.
	 *
	 * @return void
	 */
	public function testARoomTheBatchMissedIsReadOnItsOwnAndAnUnreadableRoomIsLeftOut(): void {
		$calls = [];
		$this->objects->expects($this->exactly(3))->method('findAll')
			->willReturnCallback(
				static function (array $query) use (&$calls): array {
					$calls[] = $query['ids'];
					return match ($query['ids']) {
						['r1', 'by-slug', 'gone'] => [['id' => 'r1', 'name' => 'Room 1']],
						['by-slug'] => [['id' => 'x', 'name' => 'Slugged']],
						default => [],
					};
				}
			);

		$rooms = (new TimetableRoomReads(objectService: $this->objects))->byIds(roomIds: ['r1', 'by-slug', 'gone']);

		self::assertSame(expected: [['r1', 'by-slug', 'gone'], ['by-slug'], ['gone']], actual: $calls);
		self::assertSame(expected: ['r1', 'by-slug'], actual: array_keys($rooms));
		self::assertSame(expected: 'Slugged', actual: $rooms['by-slug']['name']);
	}//end testARoomTheBatchMissedIsReadOnItsOwnAndAnUnreadableRoomIsLeftOut()
}//end class
