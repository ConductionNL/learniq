<?php

/**
 * Learniq listener registrar golden tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\AppInfo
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo;

use OCA\Learniq\Listener\Registrar\BootListenerRegistrar;
use OCA\Learniq\Listener\Registrar\CaseListenerRegistrar;
use OCA\Learniq\Listener\Registrar\CollaborationListenerRegistrar;
use OCA\Learniq\Listener\Registrar\GradingListenerRegistrar;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\Learniq\Listener\Registrar\SafeguardingListenerRegistrar;
use OCA\Learniq\Listener\Registrar\SchedulingListenerRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins every registration the boot, grading, safeguarding and scheduling
 * registrars make, in order, against
 * tests/Unit/AppInfo/golden/ListenerRegistrars.json. With RECORD_GOLDEN=1 the
 * file is written instead of compared.
 */
#[CoversClass(\OCA\Learniq\Listener\Registrar\BootListenerRegistrar::class)]
#[CoversClass(\OCA\Learniq\Listener\Registrar\GradingListenerRegistrar::class)]
#[CoversClass(\OCA\Learniq\Listener\Registrar\SafeguardingListenerRegistrar::class)]
#[CoversClass(\OCA\Learniq\Listener\Registrar\SchedulingListenerRegistrar::class)]
#[CoversTrait(\OCA\Learniq\Listener\Registrar\RegistersEventListeners::class)]
#[UsesClass(\OCA\Learniq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Learniq\Listener\Registrar\GovernanceListenerRegistrar::class)]
#[UsesClass(\OCA\Learniq\Listener\Registrar\CaseListenerRegistrar::class)]
#[UsesClass(\OCA\Learniq\Listener\Registrar\CollaborationListenerRegistrar::class)]
#[UsesClass(\OCA\Learniq\Listener\Registrar\ConferenceListenerRegistrar::class)]
class ListenerRegistrarGoldenTest extends TestCase {

	private const GOLDEN = __DIR__ . '/golden/ListenerRegistrars.json';

	/**
	 * Every registration equals the recorded golden.
	 *
	 * @return void
	 */
	public function testRegistrationsMatchGolden(): void {
		ObjectEventSubscription::reset();
		$calls = [];
		$context = $this->createMock(IRegistrationContext::class);
		foreach (['registerEventListener', 'registerService', 'registerServiceAlias', 'registerMiddleware'] as $method) {
			$context->method($method)->willReturnCallback(
				static function (...$args) use (&$calls, $method): void {
					$calls[] = [$method, array_map(static fn ($arg) => is_string($arg) ? $arg : get_debug_type($arg), $args)];
				}
			);
		}

		(new GradingListenerRegistrar())->register($context);
		(new SafeguardingListenerRegistrar())->register($context);
		(new SchedulingListenerRegistrar())->register($context);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			static function (...$args) use (&$calls): void {
				$calls[] = ['addServiceListener', $args];
			}
		);
		$boot = new class extends BootListenerRegistrar {
			/**
			 * Every filtered registration.
			 *
			 * @var list<array<int,mixed>>
			 */
			public array $filtered = [];

			/**
			 * Record the filtered registration instead of subscribing it.
			 *
			 * @param IEventDispatcher    $dispatcher   The dispatcher.
			 * @param array<string,mixed> $subscription The app id, event class, listener class, register slugs and schema slugs.
			 *
			 * @return void
			 */
			public function registerFilteredObjectListener(IEventDispatcher $dispatcher, array $subscription): void {
				$this->filtered[] = [$subscription['appId'], $subscription['event'], $subscription['listener'], $subscription['registers'], $subscription['schemas']];
			}
		};
		$boot->register($dispatcher, 'learniq');
		$actual = ['context' => $calls, 'filtered' => $boot->filtered];

		$actual = json_decode((string)json_encode($actual, JSON_UNESCAPED_SLASHES), true);
		if (getenv('RECORD_GOLDEN') === '1') {
			file_put_contents(self::GOLDEN, json_encode($actual, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . "\n");
		}

		$this->assertSame(json_decode((string)file_get_contents(self::GOLDEN), true), $actual);
	}//end testRegistrationsMatchGolden()
	/**
	 * The grading handlers are narrowed to register learniq, in their table order.
	 *
	 * @return void
	 */
	public function testGradingHandlersAreNarrowedToLearniq(): void {
		ObjectEventSubscription::reset();
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerEventListener')
			->with('OCA\\OpenRegister\\Event\\ObjectTransitionedEvent', 'OCA\\OpenRegister\\Listener\\ObjectEventProxyListener');

		(new GradingListenerRegistrar())->register($context);

		$declared = ObjectEventSubscription::subscriptionsFor('OCA\\OpenRegister\\Event\\ObjectTransitionedEvent');
		$this->assertCount(13, $declared);
		$this->assertSame('OCA\\Learniq\\Listener\\CredentialIssuanceHandler', $declared[0]['listener']);
		foreach ($declared as $entry) {
			$this->assertSame(['learniq'], $entry['registers']);
			$this->assertNull($entry['schemas']);
		}
	}//end testGradingHandlersAreNarrowedToLearniq()

	/**
	 * The case-handling transition handlers are narrowed to register learniq;
	 * the three exchange listeners stay plain registrations.
	 *
	 * @return void
	 */
	public function testCaseTransitionHandlersAreNarrowedToLearniq(): void {
		ObjectEventSubscription::reset();
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = $listener;
			}
		);

		(new CaseListenerRegistrar())->register($context);

		$this->assertSame(
			[
				'OCA\\Learniq\\Listener\\ExchangeGateListener',
				'OCA\\Learniq\\Listener\\ExchangeJobConcludedListener',
				'OCA\\Learniq\\Listener\\ExchangeImportLandingListener',
				'OCA\\OpenRegister\\Listener\\ObjectEventProxyListener',
			],
			$registered
		);

		$declared = ObjectEventSubscription::subscriptionsFor('OCA\\OpenRegister\\Event\\ObjectTransitionedEvent');
		$this->assertSame(
			[
				'OCA\\Learniq\\Listener\\SupportRequestSubmitHandler',
				'OCA\\Learniq\\Lifecycle\\RolloverExecutionHandler',
				'OCA\\Learniq\\Listener\\LearnerMergeHandler',
				'OCA\\Learniq\\Listener\\BpvLeerbedrijfVerificationHandler',
				'OCA\\Learniq\\Listener\\FraudCaseDecisionHandler',
				'OCA\\Learniq\\Listener\\BsaProgressFlagHandler',
				'OCA\\Learniq\\Listener\\CompetencyAttainmentRollupHandler',
			],
			array_column($declared, 'listener')
		);
		foreach ($declared as $entry) {
			$this->assertSame(['learniq'], $entry['registers']);
			$this->assertNull($entry['schemas']);
		}
	}//end testCaseTransitionHandlersAreNarrowedToLearniq()

	/**
	 * The collaboration transition handlers, and the conference one it
	 * delegates to, are narrowed to register learniq; no transition listener
	 * stays a plain registration.
	 *
	 * @return void
	 */
	public function testCollaborationTransitionHandlersAreNarrowedToLearniq(): void {
		ObjectEventSubscription::reset();
		$transitionListeners = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$transitionListeners): void {
				if ($event === 'OCA\\OpenRegister\\Event\\ObjectTransitionedEvent') {
					$transitionListeners[] = $listener;
				}
			}
		);

		(new CollaborationListenerRegistrar())->register($context);

		$this->assertSame(['OCA\\OpenRegister\\Listener\\ObjectEventProxyListener'], $transitionListeners);
		$declared = ObjectEventSubscription::subscriptionsFor('OCA\\OpenRegister\\Event\\ObjectTransitionedEvent');
		$this->assertCount(13, $declared);
		$this->assertSame('OCA\\Learniq\\Listener\\ConferenceScheduleGenerator', $declared[0]['listener']);
		foreach ($declared as $entry) {
			$this->assertSame(['learniq'], $entry['registers']);
			$this->assertNull($entry['schemas']);
		}
	}//end testCollaborationTransitionHandlersAreNarrowedToLearniq()
}//end class
