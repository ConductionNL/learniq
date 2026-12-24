<?php

/**
 * Learniq event listener table registration.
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener\Registrar;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers a table of event and listener class pairs on the registration context.
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
 */
trait RegistersEventListeners {

	/**
	 * Register each event and listener pair, in order.
	 *
	 * An entry may name, as a third element, the register slugs its listener's
	 * guard requires. Such an entry goes through OpenRegister's filtered
	 * subscription, so a write in another register never constructs the
	 * listener. Without OpenRegister's subscription class the entry falls back
	 * to a plain registration, which is correct but unfiltered.
	 *
	 * @param IRegistrationContext                                    $context   Nextcloud registration context.
	 * @param array<int,array{0:string,1:string,2?:array<int,string>}> $listeners Event class, listener class and optional register slugs.
	 *
	 * @return void
	 */
	private function registerEventListeners(IRegistrationContext $context, array $listeners): void {
		foreach ($listeners as $entry) {
			[$event, $listener] = $entry;
			$registers = ($entry[2] ?? null);
			if ($registers !== null && $this->registerFiltered(context: $context, entry: [$event, $listener, $registers]) === true) {
				continue;
			}

			$context->registerEventListener(event: $event, listener: $listener);
		}
	}//end registerEventListeners()

	/**
	 * Register one entry through OpenRegister's filtered subscription.
	 *
	 * @param IRegistrationContext                               $context Nextcloud registration context.
	 * @param array{0:string,1:string,2:array<int,string>}       $entry   Event class, listener class and register slugs.
	 *
	 * @return boolean False when OpenRegister offers no register-phase subscription.
	 */
	private function registerFiltered(IRegistrationContext $context, array $entry): bool {
		$subscriber = '\\OCA\\OpenRegister\\Event\\ObjectEventSubscription';
		if (class_exists($subscriber) === false || method_exists($subscriber, 'register') === false) {
			return false;
		}

		$subscriber::register(context: $context, event: $entry[0], listener: $entry[1], registers: $entry[2]);
		return true;
	}//end registerFiltered()
}//end trait
