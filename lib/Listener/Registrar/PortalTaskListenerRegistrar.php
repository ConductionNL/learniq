<?php

/**
 * Learniq Portal Task Listener Registrar
 *
 * Wires the listener that keeps a workplace trainer's open steps in line with
 * her placements as portal tasks (site-workplace-trainer-portal-design T5):
 * raised when a step opens, completed when it is done, closed when it is moot.
 * Kept in its own registrar because IntegrityListenerRegistrar's methods are
 * at their size limit.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener\Registrar;

use OCA\Learniq\Listener\TrainerStepTaskSync;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Wires the trainer step task listener.
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */
class PortalTaskListenerRegistrar {
	use RegistersEventListeners;

	/**
	 * The transition handlers registered below return early unless the
	 * transitioned object is in register `learniq`, so each is narrowed to
	 * it (learniq#3608).
	 */
	private const LEARNIQ = ['learniq'];


	/**
	 * Register TrainerStepTaskSync on the created, updated and transitioned
	 * events of the objects a trainer's steps are read from.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
	 */
	public function register(IRegistrationContext $context): void {
		// The created and updated halves are filtered boot listeners
		// (BootListenerRegistrar), built only for the schemas it routes.
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, TrainerStepTaskSync::class, self::LEARNIQ]]);
	}//end register()
}//end class
