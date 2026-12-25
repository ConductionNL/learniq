<?php

/**
 * Learniq Request Pipeline Registrar
 *
 * The middleware and setup-check half of `Application::register()`: the API
 * contract, the action-matrix 403, the lookup-integrity 500 and the parameter
 * range 400 middleware, in the order Nextcloud must run them, plus the admin
 * overview's wallet-offer token check.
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

use OCA\Learniq\Middleware\ActionForbiddenMiddleware;
use OCA\Learniq\Middleware\ApiContractMiddleware;
use OCA\Learniq\Middleware\LookupIntegrityMiddleware;
use OCA\Learniq\Middleware\ParameterRangeMiddleware;
use OCA\Learniq\SetupCheck\WalletOfferTokenCheck;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers Learniq's middleware and setup checks.
 *
 * @spec exclude app bootstrap wiring: it registers other classes and adds no behaviour of its own
 */
class RequestPipelineRegistrar {
	/**
	 * Register every middleware, in order, and the setup checks.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec exclude app bootstrap wiring: it registers other classes and adds no behaviour of its own
	 */
	public function register(IRegistrationContext $context): void {
		// The API contract (version header, deprecation of unversioned paths,
		// problem details). Registered first: Nextcloud runs afterController in
		// reverse order, so it sees the final response of every other middleware,
		// the 403 below included.
		$context->registerMiddleware(ApiContractMiddleware::class);
		// An action-matrix refusal (OCSForbiddenException) from a plain
		// controller is a 403, not Nextcloud's 500 page (live pass D1, D7).
		// First, so nothing below that throws can leave it unregistered.
		$context->registerMiddleware(ActionForbiddenMiddleware::class);
		// A lookup by id that matches more than one object is a generic 500, logged with the ids.
		$context->registerMiddleware(LookupIntegrityMiddleware::class);

		// Nextcloud range-checks every int parameter named `limit` (1..500) before
		// the controller runs; out of range is a 400, not a bare 500 page.
		$context->registerMiddleware(ParameterRangeMiddleware::class);

		// The admin overview names a missing integriq token, which makes every
		// wallet offer fail (credential-wallet-offer-for-the-learner).
		$context->registerSetupCheck(WalletOfferTokenCheck::class);
	}//end register()
}//end class
