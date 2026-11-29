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

/**
 * An OpenRegister task, with the getters learniq reads (TrainerStepTasks).
 */
class Task {

	/**
	 * The terminal states.
	 *
	 * @var array<int, string>
	 */
	private const TERMINAL = ['completed', 'terminated'];

	/**
	 * Constructor.
	 *
	 * @param string $uuid     The task uuid.
	 * @param string $state    The CMMN state.
	 * @param string $assignee Who performs it.
	 */
	public function __construct(
		private string $uuid = '',
		private string $state = 'active',
		private string $assignee = '',
	) {
	}//end __construct()

	/**
	 * The task uuid.
	 *
	 * @return string|null
	 */
	public function getUuid(): ?string {
		return $this->uuid;
	}//end getUuid()

	/**
	 * The assignee.
	 *
	 * @return string|null
	 */
	public function getAssignee(): ?string {
		return $this->assignee;
	}//end getAssignee()

	/**
	 * Whether the task is completed or terminated.
	 *
	 * @return bool
	 */
	public function isInTerminalState(): bool {
		return in_array($this->state, self::TERMINAL, true);
	}//end isInTerminalState()
}//end class
