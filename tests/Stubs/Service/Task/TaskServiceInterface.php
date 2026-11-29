<?php

/**
 * Test stub for OCA\OpenRegister\Service\Task\TaskServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Stubs\Service\Task
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Task;

/**
 * The part of OpenRegister's task lifecycle learniq calls: look a task up by
 * its key, add one from a system path, complete it as its assignee, and
 * close it when what it asked for no longer applies. The real interface has
 * every lifecycle verb; learniq uses these four (TrainerStepTasks).
 */
interface TaskServiceInterface {

	/**
	 * Every task carrying this external key, terminal ones included.
	 *
	 * @param string $key The external key.
	 *
	 * @return array<int, Task>
	 */
	public function findByKey(string $key): array;

	/**
	 * Add a task from a trusted system path.
	 *
	 * @param TaskImport $import The task fields and the creating identity.
	 *
	 * @return Task
	 */
	public function importTask(TaskImport $import): Task;

	/**
	 * Complete: the assignee finishes the work with an explicit outcome.
	 *
	 * @param string      $uuid   The task uuid.
	 * @param TaskAnswer  $answer The outcome.
	 * @param string|null $actor  The completing identity, the assignee.
	 *
	 * @return Task
	 */
	public function completeWithAnswer(string $uuid, TaskAnswer $answer, ?string $actor): Task;

	/**
	 * Terminate an open task because what it asked for no longer applies.
	 *
	 * @param string      $uuid    The task uuid.
	 * @param TaskTrigger $trigger The source and the reason.
	 *
	 * @return Task
	 */
	public function terminateAsMoot(string $uuid, TaskTrigger $trigger): Task;
}//end interface
