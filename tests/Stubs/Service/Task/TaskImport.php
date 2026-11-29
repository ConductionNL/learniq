<?php

/**
 * Test stub for OCA\OpenRegister\Service\Task\TaskImport.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Stubs\Service\Task
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use Closure;
use DateTime;

/**
 * The fields of a task added from a system path, and who added it.
 */
final class TaskImport {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data           The task fields.
	 * @param string|null          $actor          The creating identity.
	 * @param Closure|null         $mayReadBlocker Whether a named blocker may be read.
	 * @param DateTime|null        $createdAt      The creation moment.
	 */
	public function __construct(
		public readonly array $data,
		public readonly ?string $actor,
		public readonly ?Closure $mayReadBlocker = null,
		public readonly ?DateTime $createdAt = null,
	) {
	}//end __construct()
}//end class
