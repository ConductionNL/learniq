<?php
/**
 * Learniq CaseListenerRegistrar tests
 *
 * The data-exchange, case-handling and study-progress bridges are each
 * subscribed to the event they react to, once.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-exchange/spec.md#requirement-learniq-asks-integriq-to-carry-an-exchange
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Lifecycle\RolloverExecutionHandler;
use OCA\Learniq\Listener\BpvLeerbedrijfVerificationHandler;
use OCA\Learniq\Listener\BsaProgressFlagHandler;
use OCA\Learniq\Listener\CompetencyAttainmentRollupHandler;
use OCA\Learniq\Listener\ExchangeGateListener;
use OCA\Learniq\Listener\ExchangeImportLandingListener;
use OCA\Learniq\Listener\ExchangeJobConcludedListener;
use OCA\Learniq\Listener\FraudCaseDecisionHandler;
use OCA\Learniq\Listener\LearnerMergeHandler;
use OCA\Learniq\Listener\Registrar\CaseListenerRegistrar;
use OCA\Learniq\Listener\SupportRequestSubmitHandler;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the case-handling registrar.
 */
class CaseListenerRegistrarTest extends TestCase {

	/**
	 * Run the registrar and return every event listener pair it registered, in order.
	 *
	 * @return list<array{0: string, 1: string}> The event and listener class names.
	 */
	private function registrations(): array {
		$calls = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$calls): void {
				$calls[] = [$event, $listener];
			}
		);

		ObjectEventSubscription::reset();
		(new CaseListenerRegistrar())->register($context);

		// Transition handlers narrowed to register learniq are filtered
		// subscriptions behind OpenRegister's proxy listener (learniq#3608).
		$calls = array_values(array_filter($calls, static fn (array $call): bool => str_ends_with($call[1], 'ObjectEventProxyListener') === false));
		foreach (ObjectEventSubscription::subscriptionsFor(ObjectTransitionedEvent::class) as $entry) {
			$calls[] = [ObjectTransitionedEvent::class, $entry['listener']];
		}

		return $calls;
	}//end registrations()

	/**
	 * The three data-exchange listeners each listen to their own event.
	 *
	 * @return void
	 */
	public function testDataExchangeListenersListenToTheirOwnEvents(): void {
		$calls = $this->registrations();

		$this->assertContains([ExchangeGateListener::GATE_EVENT, ExchangeGateListener::class], $calls);
		$this->assertContains([ExchangeJobConcludedListener::CONCLUDED_EVENT, ExchangeJobConcludedListener::class], $calls);
		$this->assertContains([ExchangeImportLandingListener::RECEIVED_EVENT, ExchangeImportLandingListener::class], $calls);
	}//end testDataExchangeListenersListenToTheirOwnEvents()

	/**
	 * Every transition handler is registered once on the transitioned event, data exchange first.
	 *
	 * @return void
	 */
	public function testTransitionHandlersAreRegisteredOnceInOrder(): void {
		$transitioned = array_values(
			array_map(
				static fn (array $call): string => $call[1],
				array_filter(
					$this->registrations(),
					static fn (array $call): bool => $call[0] === ObjectTransitionedEvent::class
				)
			)
		);

		$this->assertSame(
			[
				SupportRequestSubmitHandler::class,
				RolloverExecutionHandler::class,
				LearnerMergeHandler::class,
				BpvLeerbedrijfVerificationHandler::class,
				FraudCaseDecisionHandler::class,
				BsaProgressFlagHandler::class,
				CompetencyAttainmentRollupHandler::class,
			],
			$transitioned
		);
	}//end testTransitionHandlersAreRegisteredOnceInOrder()

	/**
	 * The registrar registers exactly the ten listeners and holds no state between runs.
	 *
	 * @return void
	 */
	public function testTenListenersAreRegisteredAndRegistrationIsRepeatable(): void {
		$this->assertCount(10, $this->registrations());
		$this->assertSame($this->registrations(), $this->registrations());
	}//end testTenListenersAreRegisteredAndRegistrationIsRepeatable()
}//end class
