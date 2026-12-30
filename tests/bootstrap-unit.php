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
// stubs test-only. Loading is lazy, so ordering vs the OCP/NCU registration
// below is irrelevant.
$autoloader->addPsr4('OCA\\OpenRegister\\', __DIR__ . '/Stubs/');
$autoloader->addPsr4('OCA\\Talk\\', __DIR__ . '/Stubs/Talk/');
// Integriq's exchange events, copied verbatim (data-exchange-to-integriq): learniq talks to
// integriq only through them, and its tests construct the real contract classes.
$autoloader->addPsr4('OCA\\Integriq\\', __DIR__ . '/Stubs/Integriq/');

// Register Nextcloud OCP interfaces (provided by nextcloud/ocp dev dependency).
// The OCP package ships as a path-based library without its own autoload entry
// in the installed vendor; we add it explicitly for standalone CI runs.
$loader = new \Composer\Autoload\ClassLoader();
$loader->addPsr4('OCP\\', __DIR__ . '/../vendor/nextcloud/ocp/OCP/');
$loader->addPsr4('NCU\\', __DIR__ . '/../vendor/nextcloud/ocp/NCU/');
$loader->register(true);

// Bootstrap Nextcloud when a USABLE instance is present.
//
// base.php signals failure with `exit()`, not an exception, so an unguarded
// include terminates PHPUnit during bootstrap — zero tests collected, shell
// exit code 0. Reuse the same safety predicate as tests/bootstrap.php; see the
// long comment there for why this matters. The unit suite does not require the
// NC runtime, so skipping it is always safe.
require_once __DIR__ . '/bootstrap-nc-guard.php';

$learniqNcRoot = __DIR__ . '/../../..';
if (learniq_nc_base_is_safe_to_load($learniqNcRoot) === true) {
	try {
		include_once $learniqNcRoot . '/lib/base.php';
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
				"[learniq/tests/bootstrap-unit] Nextcloud at %s could not finish booting (%s).\n"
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
		'[learniq/tests/bootstrap-unit] Nextcloud tree at ' . $learniqNcRoot
		. " is not installed (config/config.php lacks installed => true) or its config/ is not writable;\n"
		. "  skipping lib/base.php and running in pure-unit mode.\n"
	);
}

// Doctrine\DBAL\ParameterType stub: IQueryBuilder references it in its own
// constant declarations, so doubling OCP\IDBConnection loads it. Self-guarding.
require_once __DIR__ . '/Stubs/DoctrineParameterType.php';

// Register Test\ namespace for NC test classes.
$serverTestsLib = __DIR__ . '/../../../tests/lib/';
if (is_dir($serverTestsLib)) {
	$loader = new \Composer\Autoload\ClassLoader();
	$loader->addPsr4('Test\\', $serverTestsLib);
	$loader->register(true);
}

// ObjectEntity stub — loaded when the openregister runtime is absent.
// Required by CredentialVerifyControllerTest to mock ObjectService::find().
if (class_exists(\OCA\OpenRegister\Db\ObjectEntity::class) === false) {
	include_once __DIR__ . '/Stubs/Db/ObjectEntity.php';
}

// AuditTrailMapper stub.
if (class_exists(\OCA\OpenRegister\Db\AuditTrailMapper::class) === false) {
	include_once __DIR__ . '/Stubs/Db/AuditTrailMapper.php';
}

// ObjectService stub.
if (class_exists(\OCA\OpenRegister\Service\ObjectService::class) === false) {
	include_once __DIR__ . '/Stubs/Service/ObjectService.php';
}

// TenantKeyService stub.
if (class_exists(\OCA\OpenRegister\Service\TenantKeyService::class) === false) {
	include_once __DIR__ . '/Stubs/Service/TenantKeyService.php';
}

// AuditHashService stub.
if (class_exists(\OCA\OpenRegister\Service\AuditHashService::class) === false) {
	include_once __DIR__ . '/Stubs/Service/AuditHashService.php';
}

// TransitionEngine stub.
if (class_exists(\OCA\OpenRegister\Service\Lifecycle\TransitionEngine::class) === false) {
	include_once __DIR__ . '/Stubs/Service/Lifecycle/TransitionEngine.php';
}

// GenericActionAuthService stub.
//
// Needs an explicit include: the PSR-4 map above resolves
// OCA\OpenRegister\AppHost\Service\* to Stubs/AppHost/Service/*, but this stub
// lives at Stubs/Service/AppHost/*. It was added for phpstan, where the path
// does not matter, so nothing noticed that the unit suite could never autoload
// it — any test that mocks ActionAuthService (which extends it) died with
// "Class ...GenericActionAuthService not found".
if (class_exists(\OCA\OpenRegister\AppHost\Service\GenericActionAuthService::class) === false) {
	include_once __DIR__ . '/Stubs/Service/AppHost/GenericActionAuthService.php';
}

// Event stubs.
if (class_exists(\OCA\OpenRegister\Event\ObjectCreatedEvent::class) === false) {
	include_once __DIR__ . '/Stubs/Event/ObjectCreatedEvent.php';
}

if (class_exists(\OCA\OpenRegister\Event\ObjectCreatingEvent::class) === false) {
	include_once __DIR__ . '/Stubs/Event/ObjectCreatingEvent.php';
}

if (class_exists(\OCA\OpenRegister\Event\ObjectTransitionedEvent::class) === false) {
	include_once __DIR__ . '/Stubs/Event/ObjectTransitionedEvent.php';
}

if (class_exists(\OCA\OpenRegister\Event\DeepLinkRegistrationEvent::class) === false) {
	include_once __DIR__ . '/Stubs/Event/DeepLinkRegistrationEvent.php';
}

// TalkLinkService stub.
if (class_exists(\OCA\OpenRegister\Service\TalkLinkService::class) === false) {
	include_once __DIR__ . '/Stubs/Service/TalkLinkService.php';
}

// OC\Hooks\Emitter stub — loaded when the live Nextcloud server runtime (which ships
// lib/private/Hooks/Emitter.php) is absent. OCP\Files\IRootFolder extends this OC-internal
// (non-OCP) interface; the nextcloud/ocp Composer package only ships OCP\* definitions, so
// mocking IRootFolder (PortfolioShareGrantHandlerTest, eportfolio) fails to resolve its full
// interface hierarchy without this stub in a standalone `docker run php:8.3-cli` run.
if (interface_exists(\OC\Hooks\Emitter::class) === false) {
	include_once __DIR__ . '/Stubs/Hooks/Emitter.php';
}

// Symfony HeaderUtils stub, as in tests/bootstrap.php: DataDownloadResponse needs it.
if (class_exists(\Symfony\Component\HttpFoundation\HeaderUtils::class) === false) {
	include_once __DIR__ . '/Stubs/Symfony/HeaderUtils.php';
}

// Test-support helpers. Deliberately required rather than registered in
// composer `autoload-dev`: a dev-built vendor/ bakes autoload-dev into the
// runtime classmap and can shadow real app classes instance-wide
// (openregister#2036) — the same hazard the stub registration above avoids.
require_once __DIR__ . '/Support/OrEntityFactory.php';
require_once __DIR__ . '/Support/GuardVerdicts.php';
require_once __DIR__ . '/Support/RegisterFaithfulStore.php';
require_once __DIR__ . '/Support/TestDoubles.php';
require_once __DIR__ . '/Support/CapturingLogger.php';
require_once __DIR__ . '/Support/ContractImplementations.php';
require_once __DIR__ . '/Support/MockAccess.php';
require_once __DIR__ . '/Support/XapiDocumentsInMemory.php';
require_once __DIR__ . '/Support/DelegatingDouble.php';
require_once __DIR__ . '/Support/ExamScheduleFixture.php';
require_once __DIR__ . '/Support/SlugMapper.php';
require_once __DIR__ . '/Support/TransitionScope.php';
require_once __DIR__ . '/Support/OrReadVerdict.php';
require_once __DIR__ . '/Support/RegisterSchemaPayloads.php';
require_once __DIR__ . '/Support/PassedArguments.php';
require_once __DIR__ . '/Support/GoldenFile.php';
require_once __DIR__ . '/Support/OrFilterMatch.php';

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

// Test helpers for OpenRegister's option objects.
require_once __DIR__ . '/Support/ReleaseObjectSignatures.php';
require_once __DIR__ . '/Support/LegacyObjectArgs.php';
