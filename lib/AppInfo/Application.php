<?php

/**
 * Learniq Application
 *
 * Main application class for the Learniq Nextcloud app.
 *
 * @category AppInfo
 * @package  OCA\Learniq\AppInfo
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\AppInfo;

use OCA\Learniq\Grading\GradingContractBindings;
use OCA\Learniq\Lifecycle\LifecycleContractBindings;
use OCA\Learniq\Listener\ListenerContractBindings;
use OCA\Learniq\Portal\PortalContractBindings;
use OCA\Learniq\Proctoring\ProctoringContractBindings;
use OCA\Learniq\Timetabling\TimetablingContractBindings;
use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Listener\Registrar\EventListenerWiring;
use OCA\Learniq\Middleware\ActionForbiddenMiddleware;
use OCA\Learniq\Middleware\ApiContractMiddleware;
use OCA\Learniq\Middleware\ParameterRangeMiddleware;
use OCA\Learniq\Middleware\LookupIntegrityMiddleware;
use OCA\Learniq\SetupCheck\WalletOfferTokenCheck;
use OCA\Learniq\AppInfo\Registrar\ServiceOverrideRegistrar;
use OCA\Learniq\Mcp\LearniqScannableServices;
use OCA\Learniq\Service\ServiceRegistrar;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Main application class for the Learniq Nextcloud app.
 *
 * Per ADR-031: DI registrations limited to legitimate PHP seams only:
 *   - Cryptographic operations (Cmi5LaunchTokenService)
 *   - Lifecycle guards (AssessmentPublishGuard)
 *   - NC framework requirements (controllers, event listeners)
 *
 * NOT registered: AuditTrail, AuditedController, AiFeatureRegistry,
 * NotificationService, OpenRegisterGuard, AdminSettings, PersonalSettings.
 * All state machines and notifications are declared via x-openregister-*
 * in lib/Settings/learniq_register.json (per ADR-022 + ADR-031).
 *
 * Settings UI is handled by the manifest's Settings custom page (LearniqSettings
 * Vue component) — no OCP\Settings\ISettings PHP class needed (per ADR-024).
 *
 * The listener wiring itself lives in domain-scoped registrars under
 * {@see \OCA\Learniq\Listener\Registrar}, reached through
 * {@see EventListenerWiring}. This class therefore names the bootstrap seams,
 * not the ~40 listener classes behind them.
 */
class Application extends App implements IBootstrap {
	public const APP_ID = AppIdentity::APP_ID;

	/**
	 * Constructor for the Application class.
	 *
	 * @return void
	 */
	public function __construct() {
		parent::__construct(appName: self::APP_ID);
	}//end __construct()

	/**
	 * Register event listeners and services.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Both static calls here are
	 * composition-root calls that cannot be injected. This method IS the
	 * composition root, so there is no container to resolve an adapter from
	 * yet, and declaring a typed dependency on a possibly-absent foreign class
	 * would 500 every route (a param type is a class reference the router
	 * reflects over). AppInfo\OpenRegisterAutoloader::register() is the ADR-040
	 * load-order prelude, which must run before any OCA\OpenRegister\ name is
	 * resolved; OCA\OpenRegister\AppHost\Bootstrap::register() is OpenRegister's
	 * published AppHost entry point in a sibling app.
	 */
	#[\Override]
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

		// ADR-040: adopt the OpenRegister AppHost. One call wires the generic
		// SPA/settings/preferences/health/metrics controllers, the settings +
		// action-auth services, the install repair steps, the admin settings
		// panel + section, the manifest-driven deep-link listener, and the
		// observability aliases — every closure is lazy, so a disabled
		// OpenRegister never fatals Nextcloud bootstrap.
		//
		// The deep-link listener (formerly bespoke PHP patterns) is handled by
		// Bootstrap from the manifest `deepLinks` block. Learniq registers no MCP
		// provider: its agent tools are derived by OpenRegister from the
		// `x-openregister-mcp` blocks in the register (ADR-063).
		//
		// LOAD-ORDER PRELUDE (ADR-040). OC_App::getEnabledApps() sort()s the app
		// list, and Coordinator::registerApps() walks THAT sorted list registering
		// each app's autoloader and then calling $app->register() for one
		// app at a time — so every app registers BEFORE the PSR-4 prefix of every
		// alphabetically-LATER app exists. This app's former id, `scholiq`, sorted
		// after `openregister`, so OCA\OpenRegister\ happened to be autoloadable
		// here without help — an accident of the alphabet, not a design property.
		// The 2026 rename to `learniq` is exactly the scenario that accident could
		// not survive: `learniq` sorts BEFORE `openregister`, so without the call
		// below OCA\OpenRegister\ would NOT yet be autoloadable here. An unguarded
		// Bootstrap::register() call would then throw an \Error that aborts this
		// ENTIRE register() — Coordinator catches it, logs an
		// 'emergency' and continues, leaving Learniq enabled and serving with the
		// two registrars below silently never wired.
		//
		// Registering the prefix ourselves removes the dependency on ordering.
		// OpenRegisterAutoloader touches only the autoloader, uses public API
		// only (NC35 removed the private OC_App::registerAutoloading()) and is
		// idempotent, so on the current ordering this call costs nothing.
		// IAppManager::loadApp() would NOT be correct here: it marks OpenRegister loaded and calls
		// Coordinator::bootApp(), booting it before its own register() has run.
		OpenRegisterAutoloader::register();

		// Guarded: with OpenRegister disabled the AppHost classes do not
		// resolve, and an unguarded call would abort every registration below.
		AppHostAdoption::register(
			context: $context,
			appId: self::APP_ID,
			options: [
				'namespace' => 'OCA\\Learniq',
				'sectionName' => 'Learniq',
			]
		);

		// Override cookbook (ADR-040): re-point the settings controller/service,
		// the action-auth service and the install repair step at Learniq's own
		// implementations, AFTER Bootstrap so they win over the generic aliases.
		(new ServiceOverrideRegistrar())->register(context: $context, appId: self::APP_ID);

		// Every Kernel contract that a caller type-hints resolves to its
		// implementation; each component binds the contracts its classes implement.
		(new ServiceRegistrar())->register(context: $context);
		(new TimetablingContractBindings())->register(context: $context);
		(new ProctoringContractBindings())->register(context: $context);
		(new PortalContractBindings())->register(context: $context);
		(new ListenerContractBindings())->register(context: $context);
		(new LifecycleContractBindings())->register(context: $context);
		(new GradingContractBindings())->register(context: $context);

		// The curated agent tools (hermiq-ai-tooling): OpenRegister's attribute
		// scan enumerates this alias to find learniq's `#[McpTool]` methods. It is
		// a scan opt-in, not an IMcpToolProvider, so nothing shadows the tools
		// OpenRegister derives from the register (ADR-063 decision 2).
		$context->registerServiceAlias(
			'OCA\\OpenRegister\\Mcp\\IMcpScannableServices::learniq',
			LearniqScannableServices::class
		);

		// Every cross-object write bridge (ADR-031 legitimate exceptions), wired
		// by domain. See the individual registrars for the per-listener rationale.
		(new EventListenerWiring())->registerAll(context: $context);

	}//end register()

	/**
	 * Boot the application.
	 *
	 * Every object-event listener that declares a register/schema interest is
	 * subscribed here rather than in register(): OpenRegister's
	 * `ObjectEventSubscription` is only guaranteed autoloadable once every app's
	 * register() has run. See {@see \OCA\Learniq\Listener\Registrar\BootListenerRegistrar}.
	 *
	 * @param IBootContext $context The boot context
	 *
	 * @return void
	 */
	#[\Override]
	public function boot(IBootContext $context): void {
		$dispatcher = $context->getServerContainer()->get(IEventDispatcher::class);

		(new EventListenerWiring())->bootFilteredListeners(dispatcher: $dispatcher, appId: self::APP_ID);

	}//end boot()
}//end class
