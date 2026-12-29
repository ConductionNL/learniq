<?php

/**
 * PortalInvitationReplies test
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Portal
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

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalInvitationReplies;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * A class that uses the trait the way the invitations do.
 */
final class PortalInvitationRepliesUser {

	use PortalInvitationReplies;

	/**
	 * @param IEventDispatcher $dispatcher The dispatcher the trait reads.
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
	) {
	}//end __construct()

	/**
	 * Expose dispatch().
	 *
	 * @param object $event The event.
	 *
	 * @return void
	 */
	public function send(object $event): void {
		$this->dispatch(event: $event);
	}//end send()

	/**
	 * Expose refused().
	 *
	 * @param string $reason The reason.
	 *
	 * @return array{status: string, reason: string}
	 */
	public static function refuse(string $reason): array {
		return self::refused(reason: $reason);
	}//end refuse()
}//end class

/**
 * The shared dispatch and refusal steps of the portal invitations.
 */
class PortalInvitationRepliesTest extends TestCase {

	/**
	 * A typed event reaches the dispatcher once.
	 *
	 * @return void
	 */
	public function testATypedEventIsDispatched(): void {
		$event = new Event();
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->with($this->identicalTo($event));

		(new PortalInvitationRepliesUser(dispatcher: $dispatcher))->send(event: $event);
	}//end testATypedEventIsDispatched()

	/**
	 * Something that is not an event never reaches the dispatcher.
	 *
	 * @return void
	 */
	public function testANonEventIsIgnored(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');

		(new PortalInvitationRepliesUser(dispatcher: $dispatcher))->send(event: new stdClass());
	}//end testANonEventIsIgnored()

	/**
	 * A refusal answers with the refused status and the reason given.
	 *
	 * @return void
	 */
	public function testARefusalCarriesItsReason(): void {
		self::assertSame(
			['status' => 'refused', 'reason' => 'not-found'],
			PortalInvitationRepliesUser::refuse(reason: 'not-found')
		);
	}//end testARefusalCarriesItsReason()
}//end class
