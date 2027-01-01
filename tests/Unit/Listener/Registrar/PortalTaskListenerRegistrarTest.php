<?php

/**
 * Tests for PortalTaskListenerRegistrar.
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
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\Registrar\PortalTaskListenerRegistrar;
use OCA\Learniq\Listener\TrainerStepTaskSync;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalTaskListenerRegistrar::class)]
class PortalTaskListenerRegistrarTest extends TestCase {

	/**
	 * The trainer step task sync is subscribed once to transitions, narrowed to the learniq register.
	 *
	 * @return void
	 */
	public function testTheTrainerStepTaskSyncListensToLearniqTransitions(): void {
		ObjectEventSubscription::reset();
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::once())
			->method('registerEventListener')
			->with(ObjectTransitionedEvent::class, 'OCA\\OpenRegister\\Listener\\ObjectEventProxyListener');

		(new PortalTaskListenerRegistrar())->register($context);

		self::assertSame(
			[['listener' => TrainerStepTaskSync::class, 'registers' => ['learniq'], 'schemas' => null]],
			ObjectEventSubscription::subscriptionsFor(ObjectTransitionedEvent::class)
		);
	}//end testTheTrainerStepTaskSyncListensToLearniqTransitions()

	/**
	 * Only the transition event is wired here: created and updated belong to the boot listeners.
	 *
	 * @return void
	 */
	public function testNoCreatedOrUpdatedSubscriptionIsAdded(): void {
		ObjectEventSubscription::reset();
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::never())->method('registerService');

		(new PortalTaskListenerRegistrar())->register($context);

		self::assertSame(
			[],
			ObjectEventSubscription::subscriptionsFor(\OCA\OpenRegister\Event\ObjectCreatedEvent::class)
		);
		self::assertSame(
			[],
			ObjectEventSubscription::subscriptionsFor(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)
		);
	}//end testNoCreatedOrUpdatedSubscriptionIsAdded()
}//end class
