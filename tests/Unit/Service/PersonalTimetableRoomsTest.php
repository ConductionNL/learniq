<?php

/**
 * Tests for the room read behind the personal timetable.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\PersonalTimetableService;
use OCA\Learniq\Service\TimetableProjector;
use OCA\Learniq\Kernel\Contracts\TimetableSourceResolverInterface;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The rooms of a week's lessons come in one read, not one read per room.
 */
class PersonalTimetableRoomsTest extends TestCase {

	/**
	 * Rooms the batch names by id or uuid come from that one read; a room it does not name
	 * (asked by slug) is read on its own, as before; a lesson without a room asks nothing.
	 *
	 * @return void
	 */
	public function testRoomsAreReadOnceAndAnUnnamedRoomOnItsOwn(): void {
		$reads   = [];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$reads): array {
				$reads[] = $config['ids'];
				if (count($config['ids']) > 1) {
					return [['id' => 'r-1', 'name' => 'Lokaal 1'], ['uuid' => 'r-2', 'name' => 'Lokaal 2'], ['id' => 'other', 'name' => 'Not asked']];
				}

				return [['id' => 'r-9', 'slug' => 'gym', 'name' => 'Gymzaal']];
			}
		);
		$service = new PersonalTimetableService(
			objectService: $objects,
			projector: $this->createMock(originalClassName: TimetableProjector::class),
			sources: $this->createMock(originalClassName: TimetableSourceResolverInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$rooms = $service->preloadRooms(
			sessions: [['roomId' => 'r-1'], ['roomId' => 'r-2'], ['roomId' => 'r-1'], ['roomId' => 'gym'], ['title' => 'no room']]
		);

		self::assertSame(expected: ['r-1', 'r-2', 'gym'], actual: array_keys($rooms));
		self::assertSame(expected: ['Lokaal 1', 'Lokaal 2', 'Gymzaal'], actual: array_column($rooms, 'name'));
		self::assertSame(expected: [['r-1', 'r-2', 'gym'], ['gym']], actual: $reads);
	}//end testRoomsAreReadOnceAndAnUnnamedRoomOnItsOwn()
}//end class
