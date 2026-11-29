<?php

/**
 * Test stub for OCA\OpenRegister\Service\Task\TaskAnswer.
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
 * The outcome a completion records.
 */
final class TaskAnswer {

	/**
	 * Constructor.
	 *
	 * @param string      $outcome    The outcome (`done`, `approved`, ...).
	 * @param string|null $resultText Free-text result.
	 * @param string|null $comment    A comment.
	 */
	public function __construct(
		public readonly string $outcome,
		public readonly string|null $resultText = null,
		public readonly string|null $comment = null,
	) {
	}//end __construct()
}//end class
