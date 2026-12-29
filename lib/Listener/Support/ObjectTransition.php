<?php

/**
 * Learniq lifecycle transition a listener reacts to.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener\Support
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
 * @spec exclude Listener plumbing, not a behavioural requirement: it says
 *       whether an event is one Learniq schema's move into one lifecycle state.
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener\Support;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\EventDispatcher\Event;

/**
 * One Learniq schema moving into one lifecycle state, such as a portfolio
 * moving to `graded`.
 *
 * @spec exclude Listener plumbing, not a behavioural requirement.
 */
final class ObjectTransition {

	private const LEARNIQ_REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param string $schema The schema slug in the learniq register.
	 * @param string $to     The lifecycle state the object moves into.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly string $schema,
		private readonly string $to,
	) {
	}//end __construct()

	/**
	 * Whether the event is this transition: an ObjectTransitionedEvent on the
	 * learniq register, on this schema, into this state.
	 *
	 * @param Event                           $event   The dispatched event.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the event's register and schema ids to slugs.
	 *
	 * @return bool True when the event is this transition.
	 *
	 * @psalm-assert-if-true ObjectTransitionedEvent $event
	 *
	 * @spec exclude Listener plumbing, not a behavioural requirement.
	 */
	public function matches(Event $event, ListenerSchemaResolverInterface $schemas): bool {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return false;
		}

		if ($schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return false;
		}

		if ($schemas->eventSchema(event: $event) !== $this->schema) {
			return false;
		}

		return $event->getTo() === $this->to;
	}//end matches()
}//end class
