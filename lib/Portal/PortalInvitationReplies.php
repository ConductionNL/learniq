<?php

/**
 * Learniq PortalInvitationReplies
 *
 * The two steps every portal invitation shares: handing portaliq one typed
 * event, and answering a refused invitation.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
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
 *
 * @spec exclude Shared plumbing of the portal invitations; the invitations carry the behaviour of their own specs.
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

use OCP\EventDispatcher\Event;

/**
 * Dispatches portaliq's typed events and builds the refused answer.
 *
 * The using class holds the event dispatcher as `$this->dispatcher`.
 *
 * @spec exclude Shared plumbing of the portal invitations.
 */
trait PortalInvitationReplies {

	/**
	 * Dispatch one typed event; anything that is not an event is ignored.
	 *
	 * @param object $event The event.
	 *
	 * @return void
	 */
	private function dispatch(object $event): void {
		if ($event instanceof Event === true) {
			$this->dispatcher->dispatchTyped($event);
		}
	}//end dispatch()

	/**
	 * A refusal answer.
	 *
	 * @param string $reason The refusal reason.
	 *
	 * @return array{status: string, reason: string}
	 */
	private static function refused(string $reason): array {
		return ['status' => 'refused', 'reason' => $reason];
	}//end refused()
}//end trait
