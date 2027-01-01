<?php

/**
 * Tests for QueryListenerRegistrar.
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
 * @spec openspec/specs/school-structure/spec.md#requirement-learniq-lists-the-teaching-activities-a-school-year-needs
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Event\HourPlanActivitiesQueryEvent;
use OCA\Learniq\Listener\HourPlanActivitiesQueryListener;
use OCA\Learniq\Listener\LearniqFlowNodeListener;
use OCA\Learniq\Listener\PortalClaimScopeListener;
use OCA\Learniq\Listener\Registrar\QueryListenerRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(QueryListenerRegistrar::class)]
class QueryListenerRegistrarTest extends TestCase {

	/**
	 * Register the listeners on a mock context and return every event/listener pair it received.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function registeredPairs(): array {
		$pairs   = [];
		$context = $this->createStub(type: IRegistrationContext::class);
		$context->method('registerEventListener')
			->willReturnCallback(
				static function (string $event, string $listener) use (&$pairs): void {
					$pairs[] = [$event, $listener];
				}
			);

		(new QueryListenerRegistrar())->register($context);

		return $pairs;
	}//end registeredPairs()

	/**
	 * The hour plan query reaches the listener that lists a school year's teaching activities.
	 *
	 * @return void
	 */
	public function testTheHourPlanQueryReachesItsListener(): void {
		self::assertContains(
			needle: [HourPlanActivitiesQueryEvent::class, HourPlanActivitiesQueryListener::class],
			haystack: $this->registeredPairs()
		);
	}//end testTheHourPlanQueryReachesItsListener()

	/**
	 * The portal claim scope question and the flow node request each reach their own listener.
	 *
	 * @return void
	 */
	public function testThePortalAndFlowNodeQueriesReachTheirListeners(): void {
		$pairs = $this->registeredPairs();

		self::assertContains(needle: [PortalClaimScopeListener::EVENT, PortalClaimScopeListener::class], haystack: $pairs);
		self::assertContains(needle: [LearniqFlowNodeListener::EVENT, LearniqFlowNodeListener::class], haystack: $pairs);
	}//end testThePortalAndFlowNodeQueriesReachTheirListeners()

	/**
	 * Exactly these three listeners are wired, each once, and nothing else is registered.
	 *
	 * @return void
	 */
	public function testExactlyThreeListenersAndNothingElse(): void {
		$context = $this->createMock(type: IRegistrationContext::class);
		$context->expects(self::exactly(count: 3))->method('registerEventListener');
		$context->expects(self::never())->method('registerService');
		$context->expects(self::never())->method('registerMiddleware');

		(new QueryListenerRegistrar())->register($context);

		self::assertCount(expectedCount: 3, haystack: array_unique(array: array_map(callback: 'serialize', array: $this->registeredPairs())));
	}//end testExactlyThreeListenersAndNothingElse()
}//end class
