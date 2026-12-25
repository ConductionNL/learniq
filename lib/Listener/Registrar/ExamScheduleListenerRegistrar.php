<?php

/**
 * Learniq Exam Schedule Listener Registrar
 *
 * Registers the two pre-write checks of the exam schedule: room capacity and
 * clashes on every ExamSitting create and update, and availability on every
 * new InvigilatorAssignment. Both veto with stopPropagation(), so they are
 * registered directly and not through the shared post-event proxy.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener\Registrar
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
 * @spec openspec/specs/exam-schedule/spec.md#requirement-exam-periods-and-sittings
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener\Registrar;

use OCA\Learniq\Listener\ExamPeriodNoticeHandler;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Wires the exam schedule checks.
 */
class ExamScheduleListenerRegistrar {
	use RegistersEventListeners;

	/**
	 * The transition handlers registered below return early unless the
	 * transitioned object is in register `learniq`, so each is narrowed to
	 * it (learniq#3608).
	 */
	private const LEARNIQ = ['learniq'];

	/**
	 * Register the exam schedule listeners.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/exam-schedule/spec.md#requirement-exam-periods-and-sittings
	 */
	public function register(IRegistrationContext $context): void {

		// A published test week's message to its pupils (vaartveld/Berichten).
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, ExamPeriodNoticeHandler::class, self::LEARNIQ]]);

	}//end register()
}//end class
