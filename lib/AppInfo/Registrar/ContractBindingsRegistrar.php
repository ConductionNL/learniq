<?php

/**
 * Learniq Contract Bindings Registrar
 *
 * Every Kernel contract that a caller type-hints resolves to its
 * implementation; each component binds the contracts its classes implement.
 * This registrar runs each component's bindings in one place.
 *
 * @category AppInfo
 * @package  OCA\Learniq\AppInfo\Registrar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\AppInfo\Registrar;

use OCA\Learniq\Grading\GradingContractBindings;
use OCA\Learniq\Lifecycle\LifecycleContractBindings;
use OCA\Learniq\Listener\ListenerContractBindings;
use OCA\Learniq\Portal\PortalContractBindings;
use OCA\Learniq\Proctoring\ProctoringContractBindings;
use OCA\Learniq\Service\ServiceRegistrar;
use OCA\Learniq\Timetabling\TimetablingContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds every component's Kernel contracts to their implementations.
 *
 * @spec exclude app bootstrap wiring: it registers other classes and adds no behaviour of its own
 */
class ContractBindingsRegistrar {
	/**
	 * Register the contract bindings of every component.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec exclude app bootstrap wiring: it registers other classes and adds no behaviour of its own
	 */
	public function register(IRegistrationContext $context): void {
		(new ServiceRegistrar())->register(context: $context);
		(new TimetablingContractBindings())->register(context: $context);
		(new ProctoringContractBindings())->register(context: $context);
		(new PortalContractBindings())->register(context: $context);
		(new ListenerContractBindings())->register(context: $context);
		(new LifecycleContractBindings())->register(context: $context);
		(new GradingContractBindings())->register(context: $context);
	}//end register()
}//end class
