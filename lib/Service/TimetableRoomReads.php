<?php

/**
 * Learniq Timetable Room Reads
 *
 * The rooms of a week's lessons, read once for the timetable instead of once
 * per room.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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

namespace OCA\Learniq\Service;

use OCA\Learniq\Support\ObjectRow;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads rooms by id: one read for all of them, and a read of its own for a room that read did not name.
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-signed-in-user-can-see-their-own-upcoming-sessions
 */
final class TimetableRoomReads {

	/**
	 * The learniq register slug.
	 */
	private const LEARNIQ_REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * The asked rooms keyed by the id they were asked by; a room that cannot be read is left out.
	 *
	 * @param list<string> $roomIds The distinct room ids.
	 *
	 * @return array<string,array<string,mixed>>
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-signed-in-user-can-see-their-own-upcoming-sessions
	 */
	public function byIds(array $roomIds): array {
		$rooms = $this->batch(roomIds: $roomIds);
		// A room the batch did not name by its id or uuid (a slug, say) is read on its own, as before.
		foreach ($roomIds as $roomId) {
			if (isset($rooms[$roomId]) === false) {
				$found = $this->read(roomIds: [$roomId]);
				if ($found !== []) {
					$rooms[$roomId] = $found[0];
				}
			}
		}

		return $rooms;
	}//end byIds()

	/**
	 * Several rooms in one read, keyed by the id or uuid they were asked by. One room is left to byIds().
	 *
	 * @param list<string> $roomIds The room ids.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function batch(array $roomIds): array {
		if (count($roomIds) < 2) {
			return [];
		}

		$wanted = array_flip($roomIds);
		$rooms  = [];
		foreach ($this->read(roomIds: $roomIds) as $room) {
			foreach (self::askedKeys(room: $room, wanted: $wanted) as $key) {
				$rooms[$key] ??= $room;
			}
		}

		return $rooms;
	}//end batch()

	/**
	 * The room's id and uuid that were asked for.
	 *
	 * @param array<string,mixed> $room   The room.
	 * @param array<string,int>   $wanted The asked ids, as keys.
	 *
	 * @return list<string>
	 */
	private static function askedKeys(array $room, array $wanted): array {
		$asked = [];
		foreach ([($room['id'] ?? null), ($room['uuid'] ?? null)] as $key) {
			if (is_string($key) === true && isset($wanted[$key]) === true) {
				$asked[] = $key;
			}
		}

		return $asked;
	}//end askedKeys()

	/**
	 * The rooms OpenRegister returns for the ids, as arrays.
	 *
	 * @param list<string> $roomIds The room ids.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function read(array $roomIds): array {
		$results = $this->objectService->findAll(
			[
				'ids' => $roomIds,
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => 'room',
				],
				'limit' => count($roomIds),
			]
		);

		return array_map(static fn (mixed $row): array => (new ObjectRow())->asArray(object: $row), array_values($results));
	}//end read()
}//end class
