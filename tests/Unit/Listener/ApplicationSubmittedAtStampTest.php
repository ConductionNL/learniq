<?php

/**
 * Stamping `submittedAt` on a submitted application.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/enrolment/spec.md#scenario-an-applicant-applies-before-the-deadline
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\ApplicationSubmittedAtStamp;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Pins that only a just-submitted application without a time is stamped, once, with the clock's time.
 */
#[CoversClass(ApplicationSubmittedAtStamp::class)]
class ApplicationSubmittedAtStampTest extends TestCase {

	/**
	 * The object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The schema resolver double.
	 *
	 * @var ListenerSchemaResolverInterface&MockObject
	 */
	private ListenerSchemaResolverInterface $resolver;

	/**
	 * Build the doubles; the clock stands at 2026-12-29T10:00:00Z.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects  = $this->createMock(ObjectService::class);
		$this->resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$this->resolver->method('eventRegister')->willReturn('learniq');
		$this->resolver->method('eventSchema')->willReturn('application');
	}//end setUp()

	/**
	 * The listener under test.
	 *
	 * @return ApplicationSubmittedAtStamp
	 */
	private function subject(): ApplicationSubmittedAtStamp {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1798538400);

		return new ApplicationSubmittedAtStamp($this->objects, $this->resolver, $time);
	}//end subject()

	/**
	 * A transitioned event for an application row moving to the given state.
	 *
	 * @param array<string, mixed> $row The application row
	 * @param string               $to  The state it moves to
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function event(array $row, string $to = 'submitted'): ObjectTransitionedEvent {
		return new ObjectTransitionedEvent(
			object: OrEntityFactory::make(data: $row, schema: 'application'),
			move: new TransitionMove(action: 'submit', from: 'draft', to: $to),
			scope: new RegisterSchemaRef(register: 'learniq', schema: 'application'),
			actor: new TransitionActor(userId: 'alice')
		);
	}//end event()

	/**
	 * A submitted application without a time is saved with the clock's time.
	 *
	 * @return void
	 */
	public function testSubmittedApplicationWithoutATimeIsStamped(): void {
		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $object): bool => $object['submittedAt'] === '2026-12-29T10:00:00+00:00' && $object['id'] === 'app-1'),
			$this->anything()
		);

		$this->subject()->handle($this->event(['id' => 'app-1', 'submittedAt' => '']));
	}//end testSubmittedApplicationWithoutATimeIsStamped()

	/**
	 * An application that already has a time keeps it.
	 *
	 * @return void
	 */
	public function testApplicationThatIsAlreadyStampedIsLeftAlone(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$this->subject()->handle($this->event(['id' => 'app-1', 'submittedAt' => '2026-12-01T09:00:00+00:00']));
	}//end testApplicationThatIsAlreadyStampedIsLeftAlone()

	/**
	 * Other events and other target states are ignored.
	 *
	 * @return void
	 */
	public function testOtherEventsAndStatesAreIgnored(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$this->subject()->handle(new Event());
		$this->subject()->handle($this->event(['id' => 'app-1'], to: 'withdrawn'));
	}//end testOtherEventsAndStatesAreIgnored()

	/**
	 * An object of another register or schema is ignored.
	 *
	 * @return void
	 */
	public function testOtherSchemasAreIgnored(): void {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('eventRegister')->willReturn('learniq');
		$resolver->method('eventSchema')->willReturn('course');
		$this->resolver = $resolver;
		$this->objects->expects($this->never())->method('saveObject');

		$this->subject()->handle($this->event(['id' => 'c-1']));
	}//end testOtherSchemasAreIgnored()
}//end class
