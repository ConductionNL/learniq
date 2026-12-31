<?php

/**
 * Unit tests for ElectiveListenerRegistrar: what the elective registrar wires at boot.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\ExamPeriodNoticeHandler;
use OCA\Learniq\Listener\Registrar\ElectiveListenerRegistrar;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Listener\Registrar\ElectiveListenerRegistrar::class)]
#[UsesClass(\OCA\Learniq\Listener\Registrar\ExamScheduleListenerRegistrar::class)]
class ElectiveListenerRegistrarTest extends TestCase {

	/**
	 * The elective registrar hands over to the exam schedule registrar and wires nothing of its own:
	 * the offer and sign-up listeners are filtered boot listeners elsewhere.
	 *
	 * @return void
	 */
	public function testOnlyTheExamScheduleListenerIsRegistered(): void {
		ObjectEventSubscription::reset();
		$registered = [];

		$context = $this->createMock(type: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);
		$context->expects($this->never())->method('registerService');
		$context->expects($this->never())->method('registerMiddleware');

		(new ElectiveListenerRegistrar())->register(context: $context);

		// The listener is narrowed to the learniq register, so it goes through
		// OpenRegister's subscription: the context only gets the proxy listener.
		$this->assertSame(
			expected: [[ObjectTransitionedEvent::class, 'OCA\\OpenRegister\\Listener\\ObjectEventProxyListener']],
			actual: $registered
		);
		$this->assertSame(
			expected: [['listener' => ExamPeriodNoticeHandler::class, 'registers' => ['learniq'], 'schemas' => null]],
			actual: ObjectEventSubscription::subscriptionsFor(ObjectTransitionedEvent::class)
		);
	}//end testOnlyTheExamScheduleListenerIsRegistered()
}//end class
