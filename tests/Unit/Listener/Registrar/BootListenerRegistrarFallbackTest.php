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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Learniq\AppInfo\OpenRegisterAutoloader::class)]
#[CoversClass(\OCA\Learniq\Listener\Registrar\BootListenerRegistrar::class)]
class BootListenerRegistrarFallbackTest extends TestCase {

	/**
	 * Without ObjectEventSubscription the listener is registered unfiltered, and loudly.
	 *
	 * The registrar is told the helper class is a name that does not exist, so
	 * the fallback runs the same way on a standalone suite and on a real server,
	 * where OpenRegister has already loaded the true helper.
	 *
	 * @return void
	 */
	public function testWithoutTheSubscriptionHelperTheListenerIsRegisteredUnfilteredWithAWarning(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects(self::once())->method('addServiceListener')->with('Some\\ObjectUpdatedEvent', 'Some\\Listener');
		$registrar = new class () extends BootListenerRegistrar {
			protected function subscriptionClass(): string {
				return '\\Learniq\\Tests\\NoSuchObjectEventSubscription';
			}
		};

		$warnings = [];
		set_error_handler(
			static function (int $level, string $message) use (&$warnings): bool {
				$warnings[] = [$level, $message];
				return true;
			}
		);
		try {
			$registrar->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				subscription: ['appId' => 'learniq', 'event' => 'Some\\ObjectUpdatedEvent', 'listener' => 'Some\\Listener', 'registers' => ['learniq'], 'schemas' => ['course']]
			);
		} finally {
			restore_error_handler();
		}

		self::assertSame(
			[[E_USER_WARNING, '[learniq] OpenRegister ObjectEventSubscription unavailable: Some\\Listener fell back to an UNFILTERED registration for Some\\ObjectUpdatedEvent and will be invoked on every object write instance-wide.']],
			$warnings
		);
	}//end testWithoutTheSubscriptionHelperTheListenerIsRegisteredUnfilteredWithAWarning()
}//end class
