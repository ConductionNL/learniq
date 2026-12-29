<?php

/**
 * Tests for ExchangeJobConcludedListener: only a succeeded swv exchange routes its submitted support request.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ExchangeJobConcludedListener.
 */
#[CoversClass(\OCA\Learniq\Listener\ExchangeJobConcludedListener::class)]
class ExchangeJobConcludedListenerTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The transition engine.
	 *
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine $engine;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectService::class);
		$this->engine = $this->createMock(TransitionEngine::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * The listener under test.
	 *
	 * @return ExchangeJobConcludedListener
	 */
	private function listener(): ExchangeJobConcludedListener {
		return new ExchangeJobConcludedListener($this->objects, $this->engine, $this->logger);
	}

	/**
	 * A concluded event with defaults that should route the request.
	 *
	 * @param string $ownerApp The owning app.
	 * @param string $target   The exchange target.
	 * @param string $status   The job status.
	 * @param string $ownerRef The owner's reference.
	 *
	 * @return ExchangeJobConcludedEvent
	 */
	private function event(
		string $ownerApp = 'learniq',
		string $target = 'swv',
		string $status = 'succeeded',
		string $ownerRef = 'support-request/sr-1'
	): ExchangeJobConcludedEvent {
		return new ExchangeJobConcludedEvent($ownerApp, 'job-1', $target, 'export', $ownerRef, $status);
	}

	/**
	 * A succeeded swv job moves its submitted support request.
	 *
	 * @return void
	 */
	public function testSucceededSwvJobRoutesSubmittedRequest(): void {
		$this->objects->method('find')->willReturn(
			OrEntityFactory::make(['lifecycle' => 'submitted'], 'support-request', 'learniq', 'sr-1')
		);
		$this->engine->expects(self::once())->method('transition')->with('sr-1', 'routeToSwv');

		$this->listener()->handle($this->event());
	}

	/**
	 * A request that is no longer submitted is left alone, so a repeated conclusion changes nothing.
	 *
	 * @return void
	 */
	public function testRequestOutsideSubmittedIsLeftAlone(): void {
		$this->objects->method('find')->willReturn(
			OrEntityFactory::make(['lifecycle' => 'routed'], 'support-request', 'learniq', 'sr-1')
		);
		$this->engine->expects(self::never())->method('transition');

		$this->listener()->handle($this->event());
	}

	/**
	 * A missing support request is left alone.
	 *
	 * @return void
	 */
	public function testMissingRequestIsLeftAlone(): void {
		$this->objects->method('find')->willReturn(null);
		$this->engine->expects(self::never())->method('transition');

		$this->listener()->handle($this->event());
	}

	/**
	 * Events of another app, target or status, or with another reference, do nothing.
	 *
	 * @return void
	 */
	public function testOtherConclusionsDoNothing(): void {
		$this->objects->expects(self::never())->method('find');
		$this->engine->expects(self::never())->method('transition');
		$listener = $this->listener();

		$listener->handle($this->event(ownerApp: 'other'));
		$listener->handle($this->event(target: 'duo'));
		$listener->handle($this->event(status: 'failed'));
		$listener->handle($this->event(ownerRef: 'application/a-1'));
		$listener->handle(new Event());
	}

	/**
	 * A refused transition is logged and does not escape the listener.
	 *
	 * @return void
	 */
	public function testRefusedTransitionIsLogged(): void {
		$this->objects->method('find')->willReturn(
			OrEntityFactory::make(['lifecycle' => 'submitted'], 'support-request', 'learniq', 'sr-1')
		);
		$this->engine->method('transition')->willThrowException(new Exception('guard says no'));
		$this->logger->expects(self::once())->method('warning')->with(
			self::stringContains('could not be routed'),
			self::callback(static fn (array $context): bool => $context['id'] === 'sr-1' && $context['msg'] === 'guard says no')
		);

		$this->listener()->handle($this->event());
	}
}
