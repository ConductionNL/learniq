<?php

/**
 * Test stub for OCA\OpenRegister\Db\TalkLink.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Stubs\Db
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * A link row between an object and a Talk room; only the room token is read
 * by learniq.
 */
class TalkLink {
	/**
	 * The linked room's token.
	 *
	 * @var string
	 */
	private string $roomToken = '';

	/**
	 * Set the linked room's token, as the real entity's magic setter does.
	 *
	 * @param string $roomToken The linked room's token.
	 *
	 * @return void
	 */
	public function setRoomToken(string $roomToken): void {
		$this->roomToken = $roomToken;
	}//end setRoomToken()

	/**
	 * The linked room's token.
	 *
	 * @return string
	 */
	public function getRoomToken(): string {
		return $this->roomToken;
	}//end getRoomToken()
}//end class
