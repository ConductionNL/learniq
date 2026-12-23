<?php

/**
 * Learniq RoomNameList
 *
 * The names of a sitting's rooms as one comma-separated line.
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
 * @spec openspec/specs/exam-schedule/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use Closure;

/**
 * Joins the names of the rooms a sitting holds, skipping rooms without a name.
 *
 * @spec openspec/specs/exam-schedule/spec.md
 */
final class RoomNameList {

	/**
	 * Constructor.
	 *
	 * @param Closure $nameOf Reads one room's name from its id: fn (mixed $roomId): ?string.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly Closure $nameOf,
	) {
	}//end __construct()

	/**
	 * The room names as one line, or null when the sitting has no named room.
	 *
	 * @param mixed $roomIds The sitting's room ids.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/exam-schedule/spec.md
	 */
	public function joined(mixed $roomIds): ?string {
		if (is_array($roomIds) === false) {
			return null;
		}

		$names = [];
		foreach ($roomIds as $roomId) {
			$name = ($this->nameOf)($roomId);
			if ($name !== null) {
				$names[] = $name;
			}
		}

		if ($names === []) {
			return null;
		}

		return implode(', ', $names);
	}//end joined()
}//end class
