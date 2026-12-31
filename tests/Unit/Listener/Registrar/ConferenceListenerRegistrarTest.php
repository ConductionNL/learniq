<?php

/**
 * Tests for ConferenceListenerRegistrar.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\ConferenceFreeSlotGenerator;
use OCA\Learniq\Listener\Registrar\ConferenceListenerRegistrar;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConferenceListenerRegistrar::class)]
class ConferenceListenerRegistrarTest extends TestCase {

	/**
	 * A direct conference round turns availability into free times through exactly one transition listener.
	 *
	 * @return void
	 */
	public function testTheFreeSlotGeneratorIsWiredToTransitionsOnce(): void {
		ObjectEventSubscription::reset();
		$context = $this->createMock(IRegistrationContext::class);
		// The generator is narrowed to the learniq register, so it goes through
		// OpenRegister's subscription: the context only gets the proxy listener.
		$context->expects(self::once())
			->method('registerEventListener')
			->with(ObjectTransitionedEvent::class, 'OCA\\OpenRegister\\Listener\\ObjectEventProxyListener');

		(new ConferenceListenerRegistrar())->register($context);

		self::assertSame(
			[['listener' => ConferenceFreeSlotGenerator::class, 'registers' => ['learniq'], 'schemas' => null]],
			ObjectEventSubscription::subscriptionsFor(ObjectTransitionedEvent::class)
		);
	}//end testTheFreeSlotGeneratorIsWiredToTransitionsOnce()

	/**
	 * The registrar wires nothing but event listeners onto the registration context.
	 *
	 * @return void
	 */
	public function testNothingElseIsRegistered(): void {
		ObjectEventSubscription::reset();
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::never())->method('registerService');
		$context->expects(self::never())->method('registerMiddleware');
		$context->expects(self::atLeastOnce())->method('registerEventListener');

		(new ConferenceListenerRegistrar())->register($context);
	}//end testNothingElseIsRegistered()
}//end class
