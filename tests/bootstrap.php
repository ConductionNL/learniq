<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// Define that we're running PHPUnit.
define('PHPUNIT_RUN', 1);

// Include Composer's autoloader.
$autoloader = require __DIR__ . '/../vendor/autoload.php';

// Register the cross-app stub namespaces at test-time on the Composer loader.
// These used to live under composer.json `autoload-dev`, but a dev-built
// vendor/ (as on the shared dev instance) then baked the stubs into the
// RUNTIME classmap, shadowing the real OpenRegister/Talk classes instance-wide
// and 500-ing every app (openregister#2036). Registering them here keeps the
// stubs test-only. Loading is lazy, so ordering vs the OCP registration below
// is irrelevant.
$autoloader->addPsr4('OCA\\OpenRegister\\', __DIR__ . '/Stubs/');
$autoloader->addPsr4('OCA\\Talk\\', __DIR__ . '/Stubs/Talk/');
// Integriq's exchange events, copied verbatim (data-exchange-to-integriq): learniq talks to
// integriq only through them, and its tests construct the real contract classes.
$autoloader->addPsr4('OCA\\Integriq\\', __DIR__ . '/Stubs/Integriq/');

// The nextcloud/ocp package ships the OCP\* interface definitions under
// vendor/nextcloud/ocp/OCP/ but declares an empty Composer autoload block
// (the real Nextcloud server injects these classes at runtime). Register a
// PSR-4 autoloader for the OCP\ namespace so the unit suite can mock OCP
// interfaces (IRequest, IGroupManager, IAppConfig, …) in a standalone
// container without a running Nextcloud server.
$ocpRoot = __DIR__ . '/../vendor/nextcloud/ocp/OCP';
if (is_dir($ocpRoot)) {
	spl_autoload_register(static function (string $class) use ($ocpRoot): void {
		if (strncmp($class, 'OCP\\', 4) !== 0) {
			return;
		}

		$relative = str_replace('\\', '/', substr($class, 4));
		$file = $ocpRoot . '/' . $relative . '.php';
		if (is_file($file)) {
			require_once $file;
		}
	});
}

// Test-support helpers. Deliberately required rather than registered in
// composer `autoload-dev`: a dev-built vendor/ bakes autoload-dev into the
// runtime classmap and can shadow real app classes instance-wide
// (openregister#2036) — the same hazard the stub registration above avoids.
require_once __DIR__ . '/Support/OrEntityFactory.php';
require_once __DIR__ . '/Support/GuardVerdicts.php';
require_once __DIR__ . '/Support/RegisterFaithfulStore.php';
require_once __DIR__ . '/Support/CapturingLogger.php';
require_once __DIR__ . '/Support/XapiDocumentsInMemory.php';
require_once __DIR__ . '/Support/ExamScheduleFixture.php';
require_once __DIR__ . '/Support/SlugMapper.php';
require_once __DIR__ . '/Support/TransitionScope.php';
require_once __DIR__ . '/Support/OrReadVerdict.php';
require_once __DIR__ . '/Support/RegisterSchemaPayloads.php';
require_once __DIR__ . '/Support/DelegatingDouble.php';
require_once __DIR__ . '/Support/PassedArguments.php';
require_once __DIR__ . '/Support/GoldenFile.php';
require_once __DIR__ . '/Support/ReleaseObjectSignatures.php';
require_once __DIR__ . '/Support/LegacyObjectArgs.php';
require_once __DIR__ . '/Support/ContractImplementations.php';
require_once __DIR__ . '/Support/PortalFakeRegister.php';
require_once __DIR__ . '/Support/OrFilterMatch.php';

// Shared guard: base.php exits() rather than throwing on a bad NC instance, so
// loading it unconditionally silently truncates the suite to zero tests while
// still exiting 0. See tests/bootstrap-nc-guard.php for the full rationale.
require_once __DIR__ . '/bootstrap-nc-guard.php';

// Bootstrap Nextcloud if not already done.
if (!defined('OC_CONSOLE')) {
	$learniqNcRoot = __DIR__ . '/../../..';
	if (learniq_nc_base_is_safe_to_load($learniqNcRoot) === true) {
		try {
			require_once $learniqNcRoot . '/lib/base.php';
		} catch (\Throwable $e) {
			// The tree IS installed, so the dangerous case this guard exists for
			// (loading a bare source tree) did not happen. base.php still failed
			// part-way.
			//
			// This does NOT abort. `OC::$server` is a typed static, so a half-built
			// container cannot be unset, and aborting was tried: it turned all six
			// PHPUnit legs red on a suite that passes (humaniq, 2026-09-08). The
			// runaway this guard exists for needs an autowiring lookup to reach the
			// poisoned container, this app has none in lib, and phpunit.xml's 2G cap
			// bounds one anyway.
			//
			// So: say plainly that the container is unreliable, and let the pure unit
			// tests run. A container-bound test failing loudly is the intended outcome.
			fwrite(
				STDERR,
				sprintf(
					"[learniq/tests/bootstrap] Nextcloud at %s could not finish booting (%s).\n"
					. "  \\OC::\$server now holds a HALF-BUILT container and cannot be unset. Pure unit tests\n"
					. "  continue; anything resolving a service from that container is UNVERIFIED by this run.\n",
					$learniqNcRoot,
					$e->getMessage()
				)
			);
		}
	} elseif (is_file($learniqNcRoot . '/lib/base.php') === true) {
		fwrite(
			STDERR,
			'[learniq/tests/bootstrap] Nextcloud tree at ' . $learniqNcRoot
			. " is not installed (config/config.php lacks installed => true) or its config/ is not writable;\n"
			. "  skipping lib/base.php and running in pure-unit mode (Composer autoload + tests/Stubs/ only).\n"
			. "  Loading base.php anyway would exit() and silently truncate this suite to zero tests.\n"
		);
	}

	// NC's own tests/autoload.php starts with `require_once ../lib/base.php`,
	// so it inherits the exit()-on-failure hazard verbatim. Load it only once
	// base.php has actually succeeded — \OC_App exists exactly then.
	if (class_exists('\OC_App') === true
		&& file_exists(__DIR__ . '/../../../tests/autoload.php') === true
	) {
		require_once __DIR__ . '/../../../tests/autoload.php';
	}

	// Only invoke the Nextcloud app loader when the NC server runtime is present
	// (base.php loaded \OC_App). In a standalone container (docker run php:8.3-cli
	// vendor/bin/phpunit) the unit suite runs against Composer autoloading + the
	// tests/Stubs/ shims only, so guard these NC-only calls.
	if (class_exists('\OC_App')) {
		\OC_App::loadApps();
		\OC_App::loadApp('learniq');
		\OC_Hook::clear();
	}
}

// Doctrine\DBAL\ParameterType stub — IQueryBuilder references it in its own
// constant declarations, so doubling OCP\IDBConnection loads it. The file
// self-guards, so where the real Doctrine package is installed this is a
// no-op rather than a shadowing second definition.
require_once __DIR__ . '/Stubs/DoctrineParameterType.php';

// OC\Hooks\Emitter stub — loaded when the live Nextcloud server runtime (which
// ships lib/private/Hooks/Emitter.php) is absent.
//
// `OCP\Files\IRootFolder extends Folder, Emitter`, and `Emitter` is an
// OC-internal (non-OCP) interface that the nextcloud/ocp Composer package does
// not ship. The PSR-4 rules registered above cover `OCP\` and
// `OCA\OpenRegister\` but nothing covers the `OC\` namespace, so IRootFolder
// could not resolve its full interface hierarchy and every test that mocks it
// errored with `Class or interface "OCP\Files\IRootFolder" does not exist` —
// 33 of the 41 errors this suite reported.
//
// tests/bootstrap-unit.php has always loaded this stub; tests/bootstrap.php
// (used by the default phpunit.xml, and therefore by `composer test:unit`)
// never did. The two bootstraps had silently diverged.
if (interface_exists(\OC\Hooks\Emitter::class) === false) {
	require_once __DIR__ . '/Stubs/Hooks/Emitter.php';
}

// Symfony HeaderUtils stub — DataDownloadResponse needs it and only the server
// ships it, so a controller returning a download could not be unit tested.
if (class_exists(\Symfony\Component\HttpFoundation\HeaderUtils::class) === false) {
	require_once __DIR__ . '/Stubs/Symfony/HeaderUtils.php';
}

// Integriq's connection-registry event (adopt-connection-registry).
// ConnectionReportService sends it by string class name behind class_exists
// (ADR-041), so learniq stays installable without integriq. The stub mirrors
// hydra connection-registry design D6 verbatim and loads only when integriq's
// real class is absent.
if (class_exists('\\OCA\\Integriq\\Event\\ConnectionStatusReportedEvent') === false) {
	require_once __DIR__ . '/Stubs/Integriq/Event/ConnectionStatusReportedEvent.php';
}

// Portaliq's claim scope event. PortalClaimScopeListener matches it by class
// name, so learniq stays installable without portaliq. The stub mirrors
// portaliq's class and loads only when the real class is absent.
if (class_exists('\\OCA\\Portaliq\\Event\\PortalClaimScopeEvent') === false) {
	require_once __DIR__ . '/Stubs/Portaliq/Event/PortalClaimScopeEvent.php';
}
