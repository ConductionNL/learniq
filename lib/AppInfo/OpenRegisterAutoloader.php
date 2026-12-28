<?php

/**
 * Learniq OpenRegister autoload prelude
 *
 * Puts OpenRegister's PSR-4 prefix on the autoloader so this app can reference
 * `OCA\OpenRegister\AppHost\…` from its own `Application::register()`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppInfo
 * @package  OCA\Learniq\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\AppInfo;

/**
 * Registers OpenRegister's autoload prefix before AppHost is referenced.
 *
 * ## Why this is needed (ADR-040)
 *
 * `OC_App::getEnabledApps()` does `sort($apps)`, and
 * `Coordinator::registerApps()` walks THAT sorted list registering each
 * app's autoloader and then calling `$app->register()` for
 * one app at a time. So every app's `register()` runs BEFORE the PSR-4 prefix
 * of every alphabetically-LATER app exists.
 *
 * This app's former id, `scholiq`, sorted AFTER `openregister`, so the prefix
 * happened to be on the autoloader by the time this app registered — an
 * accident of the alphabet, not a design property. The 2026 rename to
 * `learniq` is exactly the scenario that accident could not survive: `learniq`
 * sorts BEFORE `openregister`, so without this class the PSR-4 prefix would
 * NOT yet be on the autoloader when this app registers. `Bootstrap::register()`
 * is called UNGUARDED, so the resulting `\Error` would abort the WHOLE of
 * `Application::register()`. `Coordinator::registerApps()` catches it, logs an
 * `emergency` and continues, so Learniq would stay enabled and keep serving
 * with every registration below that line silently missing.
 *
 * Registering the prefix ourselves removes the dependency on ordering
 * entirely. The registration is idempotent, so on the current ordering this
 * call is free.
 *
 * Lives in its own class rather than inline in `Application::register()` for
 * one reason: `Application` cannot be constructed without a Nextcloud DI
 * container, so an inline prelude is unreachable from a unit test. Here the
 * degraded-path contract — "this NEVER throws, whatever the instance looks
 * like" — is directly assertable, and it is asserted.
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 */
final class OpenRegisterAutoloader {

	/**
	 * The PSR-4 namespace prefix OpenRegister's `lib/` serves.
	 */
	private const OPENREGISTER_NAMESPACE = 'OCA\\OpenRegister\\';

	/**
	 * The registered loader, or null when none is on the SPL chain.
	 *
	 * @var (\Closure(string): void)|null
	 */
	private static ?\Closure $loader = null;

	/**
	 * Register OpenRegister's PSR-4 prefix on the autoloader.
	 *
	 * MUST be called before any `OCA\OpenRegister\…` reference in
	 * `Application::register()`, including a `class_exists()` probe — the probe
	 * answers FALSE, not "not yet loaded", and a FALSE is indistinguishable
	 * from OpenRegister being absent.
	 *
	 * ## Public API only (Nextcloud 35)
	 *
	 * This used to call `\OC_App::registerAutoloading()`. That is private API
	 * and Nextcloud 35 REMOVED it (it moved to the equally private
	 * `OC\App\AppManager::registerAutoloading()`), so the `\Error` landed in the
	 * catch below and the prefix was never registered. For an app shipping
	 * `vendor/autoload.php` — which OpenRegister does — Nextcloud's own
	 * registration reduces to a PSR-4 prefix over `lib/`, so that is exactly
	 * what is registered here, with `spl_autoload_register()` and the public
	 * `IAppManager`. Same approach as keepiq#712.
	 *
	 * OpenRegister's `vendor/autoload.php` is deliberately NOT required: that
	 * would pull its whole dependency tree into this process, where versions
	 * differing from ours would win first-come.
	 *
	 * Deliberately NOT `IAppManager::loadApp('openregister')`: that marks
	 * OpenRegister loaded and calls `Coordinator::bootApp()`, booting it before
	 * its own `register()` has run.
	 *
	 * Idempotent: a second call while registered is a no-op and does not stack
	 * another loader.
	 *
	 * @param string|null               $appId      App id whose `lib/` is put behind
	 *                                              the OpenRegister prefix. Production
	 *                                              callers pass nothing and get
	 *                                              'openregister'. It exists so the
	 *                                              degraded path below — the branch
	 *                                              that must NEVER rethrow — is
	 *                                              reachable from a test with an id
	 *                                              that cannot resolve.
	 * @param \OCP\App\IAppManager|null $appManager Injected for tests; resolved from
	 *                                              the server when null.
	 *
	 * @return void This never reports success or failure. The caller's own
	 *              `class_exists()` guard is the authoritative signal.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `\OCP\Server::get()` is the public
	 * service locator, and this runs at the composition root where no
	 * container is available to inject from.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	public static function register(?string $appId=null, ?\OCP\App\IAppManager $appManager=null): void {
		try {
			$appId ??= 'openregister';
			self::wire(
				appId: $appId,
				appManager: ($appManager ?? \OCP\Server::get(\OCP\App\IAppManager::class))
			);
		} catch (\Throwable) {
			// OpenRegister absent, disabled, or the server container is not up
			// (unit tests). Never rethrow: an exception escaping here would
			// abort the caller's entire register(), which is the exact defect
			// this prelude exists to prevent.
		}//end try

	}//end register()

	/**
	 * Put the app's `lib/` on the SPL chain, or take it off when the app is disabled.
	 *
	 * @param string|null          $appId      The app id, openregister when null.
	 * @param \OCP\App\IAppManager $appManager The app manager.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	private static function wire(?string $appId, \OCP\App\IAppManager $appManager): void {
		$appId ??= 'openregister';

		// Checked before the short-circuit: under a long-lived worker this
		// static outlives the request, and an OpenRegister disabled since
		// must not stay wired.
		if ($appManager->isEnabledForAnyone($appId) === false) {
			self::unregister();
			return;
		}

		if (self::$loader !== null) {
			return;
		}

		$path = rtrim($appManager->getAppPath($appId), '/');
		if (is_dir($path.'/lib') === false) {
			return;
		}

		spl_autoload_register(self::$loader = self::loaderFor(appPath: $path));
	}//end wire()

	/**
	 * The autoload callback that requires a class file found under the app's `lib/`.
	 *
	 * @param string $appPath The app's directory.
	 *
	 * @return \Closure(string): void
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	private static function loaderFor(string $appPath): \Closure {
		return static function (string $class) use ($appPath): void {
			$file = self::classFile(appPath: $appPath, class: $class);
			if ($file !== null && is_file($file) === true) {
				require_once $file;
			}
		};
	}//end loaderFor()

	/**
	 * Take the loader off the SPL chain (tests, and OpenRegister disabled).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	public static function unregister(): void {
		if (self::$loader !== null) {
			spl_autoload_unregister(self::$loader);
			self::$loader = null;
		}

	}//end unregister()

	/**
	 * Map an `OCA\OpenRegister\…` class name to its file under `lib/`.
	 *
	 * Returns null for any class that is not OpenRegister's, so this loader
	 * never answers for (and shadows) names another loader owns.
	 *
	 * @param string $appPath Absolute path to the openregister app, no trailing slash.
	 * @param string $class   The fully qualified class name being resolved.
	 *
	 * @return string|null The candidate file, or null when not OpenRegister's.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	public static function classFile(string $appPath, string $class): ?string {
		if (str_starts_with($class, self::OPENREGISTER_NAMESPACE) === false) {
			return null;
		}

		$relative = substr($class, strlen(self::OPENREGISTER_NAMESPACE));
		if ($relative === '') {
			return null;
		}

		return $appPath.'/lib/'.str_replace('\\', '/', $relative).'.php';

	}//end classFile()
}//end class
