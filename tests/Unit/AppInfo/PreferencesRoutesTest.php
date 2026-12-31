<?php

/**
 * Tests for the routes of the generic per-user preferences endpoint.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

/**
 * The preferences endpoint is served by the AppHost generic controller, so the
 * code of its three scenarios (authentication, key sanitising, clearing an empty
 * value) lives in OpenRegister. What Learniq owes is the route table: both
 * verbs must reach `preferences#...` on one key segment, and Learniq must not
 * ship a controller of its own that would shadow the generic one.
 *
 * @spec openspec/specs/preferences-api/spec.md#scenario-unauthenticated-read-rejected
 * @spec openspec/specs/preferences-api/spec.md#scenario-key-is-sanitized
 * @spec openspec/specs/preferences-api/spec.md#scenario-empty-value-clears-the-preference
 */
class PreferencesRoutesTest extends TestCase {

	/**
	 * The routes whose handler is a `preferences#` method.
	 *
	 * @return array<string, array<string, mixed>> The entries, keyed by their handler name.
	 */
	private function preferenceRoutes(): array {
		$table = require __DIR__ . '/../../../appinfo/routes.php';
		$found = [];
		foreach ($table['routes'] as $route) {
			if (str_starts_with((string) $route['name'], 'preferences#') === true) {
				$found[(string) $route['name']] = $route;
			}
		}

		return $found;
	}//end preferenceRoutes()

	/**
	 * Reading a preference is a GET on the key, handled by getPreference.
	 *
	 * @return void
	 */
	public function testAPreferenceIsReadWithAGetOnItsKey(): void {
		$routes = $this->preferenceRoutes();

		$this->assertArrayHasKey('preferences#getPreference', $routes);
		$this->assertSame('GET', $routes['preferences#getPreference']['verb']);
		$this->assertSame('/api/preferences/{key}', $routes['preferences#getPreference']['url']);
	}//end testAPreferenceIsReadWithAGetOnItsKey()

	/**
	 * Writing or clearing a preference is a PUT on the same key, handled by setPreference.
	 *
	 * @return void
	 */
	public function testAPreferenceIsWrittenOrClearedWithAPutOnItsKey(): void {
		$routes = $this->preferenceRoutes();

		$this->assertArrayHasKey('preferences#setPreference', $routes);
		$this->assertSame('PUT', $routes['preferences#setPreference']['verb']);
		$this->assertSame('/api/preferences/{key}', $routes['preferences#setPreference']['url']);
	}//end testAPreferenceIsWrittenOrClearedWithAPutOnItsKey()

	/**
	 * Only those two routes exist, so no other verb reaches a preference.
	 *
	 * @return void
	 */
	public function testNoOtherRouteReachesAPreference(): void {
		$this->assertSame(
			['preferences#getPreference', 'preferences#setPreference'],
			array_keys($this->preferenceRoutes())
		);
	}//end testNoOtherRouteReachesAPreference()

	/**
	 * Learniq ships no PreferencesController, so the generic one answers the routes.
	 *
	 * @return void
	 */
	public function testTheGenericControllerAnswersBecauseLearniqShipsNone(): void {
		$this->assertFileDoesNotExist(__DIR__ . '/../../../lib/Controller/PreferencesController.php');
	}//end testTheGenericControllerAnswersBecauseLearniqShipsNone()
}//end class
