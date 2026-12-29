<?php

/**
 * A support request is routed to the SWV once the exchange job that sent it has succeeded.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-exchange/spec.md#requirement-a-succeeded-swv-exchange-routes-its-support-request
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Integriq\Event\ExchangeJobConcludedEvent;
use OCA\Learniq\Listener\ExchangeJobConcludedListener;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Listener\ExchangeJobConcludedListener::class)]
#[UsesClass(\OCA\Learniq\Support\EventGetter::class)]
class ExchangeJobConcludedListenerTest extends TestCase {

	/**
	 * The object service mock.
	 *
	 * @var MockObject&ObjectService
	 */
	private MockObject $objects;

	/**
	 * The transition engine mock.
	 *
	 * @var MockObject&TransitionEngine
	 */
	private MockObject $engine;

	/**
	 * The logger mock.
	 *
	 * @var MockObject&LoggerInterface
	 */
	private MockObject $logger;

	/**
	 * A listener over mocks; the found request has the given lifecycle, or none is found for null.
	 *
	 * @param string|null $lifecycle The lifecycle of the request the object service finds.
	 *
	 * @return ExchangeJobConcludedListener
	 */
	private function listener(?string $lifecycle='submitted'): ExchangeJobConcludedListener {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		if ($lifecycle !== null) {
			$this->objects->method('find')->willReturn(OrEntityFactory::make(['id' => 'req-1', 'lifecycle' => $lifecycle], 'support-request'));
		}

		$this->engine = $this->createMock(originalClassName: TransitionEngine::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new ExchangeJobConcludedListener($this->objects, $this->engine, $this->logger);
	}//end listener()

	/**
	 * A concluded job event.
	 *
	 * @param string $ownerApp The owner app.
	 * @param string $target   The target.
	 * @param string $ownerRef The owner reference.
	 * @param string $status   The status.
	 *
	 * @return ExchangeJobConcludedEvent
	 */
	private function event(
		string $ownerApp='learniq',
		string $target='swv',
		string $ownerRef='support-request/req-1',
		string $status='succeeded'
	): ExchangeJobConcludedEvent {
		return new ExchangeJobConcludedEvent($ownerApp, 'job-1', $target, 'export', $ownerRef, $status);
	}//end event()

	/**
	 * A submitted request whose job to the SWV succeeded is routed to the SWV.
	 *
	 * @return void
	 */
	public function testASucceededSwvJobRoutesTheRequest(): void {
		$listener = $this->listener();
		$this->engine->expects($this->once())->method('transition')->with('req-1', 'routeToSwv');

		$listener->handle($this->event());
	}//end testASucceededSwvJobRoutesTheRequest()

	/**
	 * A request that is no longer submitted, or is gone, is left alone.
	 *
	 * @return void
	 */
	public function testARequestThatIsNotSubmittedIsLeftAlone(): void {
		$moved = $this->listener('routed-to-swv');
		$this->engine->expects($this->never())->method('transition');
		$moved->handle($this->event());

		$gone = $this->listener(null);
		$this->engine->expects($this->never())->method('transition');
		$gone->handle($this->event());
	}//end testARequestThatIsNotSubmittedIsLeftAlone()

	/**
	 * Jobs of another app, another target, another status or another kind of owner are ignored.
	 *
	 * @return void
	 */
	public function testOtherJobsAreIgnored(): void {
		$listener = $this->listener();
		$this->objects->expects($this->never())->method('find');
		$this->engine->expects($this->never())->method('transition');

		$listener->handle($this->event(ownerApp: 'other'));
		$listener->handle($this->event(target: 'lti'));
		$listener->handle($this->event(status: 'failed'));
		$listener->handle($this->event(ownerRef: 'enrolment/req-1'));
		$listener->handle(new Event());
	}//end testOtherJobsAreIgnored()

	/**
	 * A failing transition is logged as a warning and does not stop the write.
	 *
	 * @return void
	 */
	public function testAFailingTransitionIsLoggedNotThrown(): void {
		$listener = $this->listener();
		$this->engine->method('transition')->willThrowException(new RuntimeException('guard said no'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not be routed'),
			['id' => 'req-1', 'msg' => 'guard said no']
		);

		$listener->handle($this->event());
	}//end testAFailingTransitionIsLoggedNotThrown()
}//end class
