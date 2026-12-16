<?php

/**
 * Test stub for OCA\OpenRegister\Db\Task.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Stubs\Db
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\AppFramework\Db\Entity;

/**
 * An OpenRegister task, built like the real one: an Entity with magic accessors
 * (`setUuid()`, `setState()`, `setAssignee()`), never a constructor.
 *
 * @method string|null getUuid()
 * @method void setUuid(?string $uuid)
 * @method string|null getState()
 * @method void setState(?string $state)
 * @method string|null getAssignee()
 * @method void setAssignee(?string $assignee)
 */
class Task extends Entity {

	/**
	 * The terminal states.
	 *
	 * @var array<int, string>
	 */
	private const TERMINAL = ['completed', 'terminated'];

	/**
	 * The task uuid.
	 *
	 * @var string|null
	 */
	protected ?string $uuid = null;

	/**
	 * The CMMN state.
	 *
	 * @var string|null
	 */
	protected ?string $state = null;

	/**
	 * Who performs the task.
	 *
	 * @var string|null
	 */
	protected ?string $assignee = null;

	/**
	 * Whether the task is completed or terminated.
	 *
	 * @return bool
	 */
	public function isInTerminalState(): bool {
		return in_array($this->state, self::TERMINAL, true);
	}//end isInTerminalState()
}//end class
