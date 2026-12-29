<?php

/**
 * Unit tests for ExchangeJobConcludedListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-exchange/spec.md#requirement-a-succeeded-swv-exchange-routes-its-support-request
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use Exception;
use OCA\Integriq\Event\ExchangeJobConcludedEvent;
use OCA\Learniq\Listener\ExchangeJobConcludedListener;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Only a succeeded swv exchange of a submitted support request is routed.
 */
#[CoversClass(ExchangeJobConcludedListener::class)]
class ExchangeJobConcludedListenerTest extends TestCase {

	/**
	 * A listener over a support request in the given lifecycle state.
	 *
	 * @param string|null     $lifecycle The request's lifecycle, or null when it does not exist.
	 * @param TransitionEngine $engine    The engine to watch.
	 * @param LoggerInterface  $logger    The logger to watch.
	 *
	 * @return ExchangeJobConcludedListener
	 */
	private function listener(?string $lifecycle, TransitionEngine $engine, LoggerInterface $logger): ExchangeJobConcludedListener {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn(
			($lifecycle === null) ? null : OrEntityFactory::make(['lifecycle' => $lifecycle], 'support-request')
		);

		return new ExchangeJobConcludedListener(objectService: $objects, transitionEngine: $engine, logger: $logger);
	}//end listener()

	/**
	 * A concluded event.
	 *
	 * @param string $owner  The owning app.
	 * @param string $target The exchange target.
	 * @param string $status The job status.
	 * @param string $ref    The owner reference.
	 *
	 * @return ExchangeJobConcludedEvent
	 */
	private function event(string $owner = 'learniq', string $target = 'swv', string $status = 'succeeded', string $ref = 'support-request/sr-1'): ExchangeJobConcludedEvent {
		return new ExchangeJobConcludedEvent($owner, 'job-1', $target, 'export', $ref, $status);
	}//end event()

	/**
	 * A succeeded swv exchange of a submitted request routes it once.
	 *
	 * @return void
	 */
	public function testASucceededSwvExchangeRoutesTheRequest(): void {
		$engine = $this->createMock(TransitionEngine::class);
		$engine->expects($this->once())->method('transition')->with('sr-1', 'routeToSwv');

		$this->listener(lifecycle: 'submitted', engine: $engine, logger: $this->createMock(LoggerInterface::class))->handle($this->event());
	}//end testASucceededSwvExchangeRoutesTheRequest()

	/**
	 * Anything but a succeeded swv job of learniq's own support request changes nothing.
	 *
	 * @return array<string, array{ExchangeJobConcludedEvent|Event}>
	 */
	public static function ignoredEvents(): array {
		$make = static fn (string $owner = 'learniq', string $target = 'swv', string $status = 'succeeded', string $ref = 'support-request/sr-1'): ExchangeJobConcludedEvent => new ExchangeJobConcludedEvent($owner, 'job-1', $target, 'export', $ref, $status);

		return [
			'another event'        => [new Event()],
			'another owner app'    => [$make(owner: 'other')],
			'another target'       => [$make(target: 'duo')],
			'a failed job'         => [$make(status: 'failed')],
			'another schema'       => [$make(ref: 'session/s-1')],
		];
	}//end ignoredEvents()

	/**
	 * Events outside the one case never reach the engine.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	#[DataProvider('ignoredEvents')]
	public function testOtherEventsAreIgnored(Event $event): void {
		$engine = $this->createMock(TransitionEngine::class);
		$engine->expects($this->never())->method('transition');

		$this->listener(lifecycle: 'submitted', engine: $engine, logger: $this->createMock(LoggerInterface::class))->handle($event);
	}//end testOtherEventsAreIgnored()

	/**
	 * A request that is not submitted, or is gone, is left alone, so a repeated conclusion changes nothing.
	 *
	 * @return void
	 */
	public function testARequestThatIsNotSubmittedIsLeftAlone(): void {
		foreach (['routed', null] as $lifecycle) {
			$engine = $this->createMock(TransitionEngine::class);
			$engine->expects($this->never())->method('transition');

			$this->listener(lifecycle: $lifecycle, engine: $engine, logger: $this->createMock(LoggerInterface::class))->handle($this->event());
		}
	}//end testARequestThatIsNotSubmittedIsLeftAlone()

	/**
	 * A failing transition is logged and does not escape.
	 *
	 * @return void
	 */
	public function testAFailingTransitionIsLogged(): void {
		$engine = $this->createMock(TransitionEngine::class);
		$engine->method('transition')->willThrowException(new Exception('no route'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not be routed'),
			['id' => 'sr-1', 'msg' => 'no route']
		);

		$this->listener(lifecycle: 'submitted', engine: $engine, logger: $logger)->handle($this->event());
	}//end testAFailingTransitionIsLogged()
}//end class
