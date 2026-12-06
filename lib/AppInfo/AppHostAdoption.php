<?php

/**
 * Learniq AppHost adoption
 *
 * Adopts OpenRegister's AppHost only when OpenRegister's classes resolve.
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

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Calls `OCA\OpenRegister\AppHost\Bootstrap::register()` behind a `class_exists()` guard.
 *
 * With OpenRegister disabled or absent the AppHost classes do not resolve, and
 * an unguarded call throws out of `Application::register()`: every
 * registration after it (services, contract bindings, listeners) is then
 * missing. Guarded, learniq registers the rest and degrades.
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 */
final class AppHostAdoption {

	/**
	 * OpenRegister's AppHost entry point.
	 */
	public const BOOTSTRAP_CLASS = 'OCA\\OpenRegister\\AppHost\\Bootstrap';

	/**
	 * OpenRegister's leaf adoption value object.
	 */
	public const ADOPTION_CLASS = 'OCA\\OpenRegister\\AppHost\\LeafAdoption';

	/**
	 * Adopt the AppHost when OpenRegister's classes resolve.
	 *
	 * Call after `OpenRegisterAutoloader::register()`: before it, the probe
	 * answers false even with OpenRegister enabled.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $appId   This app's id.
	 * @param array<string,mixed>  $options LeafAdoption options.
	 * @param array<string,string> $classes `bootstrap` and `adoption` class names; tests pass others,
	 *                                      a missing key falls back to OpenRegister's own class.
	 *
	 * @return bool True when the AppHost was adopted.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md
	 */
	public static function register(
		IRegistrationContext $context,
		string $appId,
		array $options=[],
		array $classes=[]
	): bool {
		$bootstrapClass = ($classes['bootstrap'] ?? self::BOOTSTRAP_CLASS);
		$adoptionClass  = ($classes['adoption'] ?? self::ADOPTION_CLASS);
		if (class_exists($bootstrapClass) === false || class_exists($adoptionClass) === false) {
			return false;
		}

		$bootstrapClass::register(
			context: $context,
			adoption: new $adoptionClass(appId: $appId, options: $options)
		);

		return true;

	}//end register()
}//end class
