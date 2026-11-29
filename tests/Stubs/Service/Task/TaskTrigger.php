<?php

/**
 * Test stub for OCA\OpenRegister\Service\Task\TaskTrigger.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Stubs\Service\Task
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

/**
 * What made a task moot: the source recorded as actor, and why.
 */
final class TaskTrigger {

	/**
	 * Constructor.
	 *
	 * @param string $source The identity recorded as actor.
	 * @param string $reason Why, recorded on the audit.
	 */
	public function __construct(
		public readonly string $source,
		public readonly string $reason,
	) {
	}//end __construct()
}//end class
