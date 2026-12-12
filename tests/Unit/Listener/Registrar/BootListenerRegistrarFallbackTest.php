<?php

/**
 * Tests for BootListenerRegistrar's fallback when OpenRegister's subscription helper is absent.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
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
 * @spec openspec/specs/competency/spec.md#requirement-coverage-is-recomputed-on-save-for-the-touched-frameworks-only-never-by-a-timedjob
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\Registrar\BootListenerRegistrar;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Learniq\Listener\Registrar\BootListenerRegistrar
 */
class BootListenerRegistrarFallbackTest extends TestCase {

	/**
	 * Without ObjectEventSubscription the listener is registered unfiltered, and loudly.
	 *
	 * Runs in its own process, with every autoloader removed while the method
	 * runs, so OpenRegister's subscription helper (a stub in this suite) is
	 * not loadable there; the other tests keep it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function testWithoutTheSubscriptionHelperTheListenerIsRegisteredUnfilteredWithAWarning(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects(self::once())->method('addServiceListener')->with('Some\\ObjectUpdatedEvent', 'Some\\Listener');
		$registrar = new BootListenerRegistrar();
		// Load the mock framework's invocation classes now, while autoloading still works.
		$warmUp = $this->createMock(IEventDispatcher::class);
		$warmUp->expects(self::once())->method('addServiceListener')->with('Warm\\Event', 'Warm\\Listener');
		$warmUp->addServiceListener('Warm\\Event', 'Warm\\Listener');
		self::assertFalse(class_exists('OCA\\OpenRegister\\Event\\ObjectEventSubscription', false), 'the helper must not be loaded yet');

		$warnings = [];
		set_error_handler(
			static function (int $level, string $message) use (&$warnings): bool {
				$warnings[] = [$level, $message];
				return true;
			}
		);
		$loaders = (spl_autoload_functions() ?: []);
		foreach ($loaders as $loader) {
			spl_autoload_unregister($loader);
		}

		try {
			$registrar->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				subscription: ['appId' => 'learniq', 'event' => 'Some\\ObjectUpdatedEvent', 'listener' => 'Some\\Listener', 'registers' => ['learniq'], 'schemas' => ['course']]
			);
		} finally {
			foreach ($loaders as $loader) {
				spl_autoload_register($loader);
			}

			restore_error_handler();
		}

		self::assertSame(
			[[E_USER_WARNING, '[learniq] OpenRegister ObjectEventSubscription unavailable: Some\\Listener fell back to an UNFILTERED registration for Some\\ObjectUpdatedEvent and will be invoked on every object write instance-wide.']],
			$warnings
		);
	}//end testWithoutTheSubscriptionHelperTheListenerIsRegisteredUnfilteredWithAWarning()
}//end class
