<?php

/**
 * Learniq reader of a write event.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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
 * @spec exclude Listener plumbing, not a behavioural requirement: whether an
 *       event is a write of an object whose schema we know.
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use Throwable;

/**
 * Reads the write behind a dispatched event, so each stamp listener can bail
 * out on every other event.
 *
 * @spec exclude Listener plumbing, not a behavioural requirement.
 */
final class SchemaWriteReader {

	/**
	 * The write behind an event, or null for any other event, a stopped
	 * write, or a write whose schema can not be resolved.
	 *
	 * @param Event                           $event          The dispatched event.
	 * @param ListenerSchemaResolverInterface $schemaResolver Entity schema id to slug.
	 *
	 * @return SchemaWrite|null
	 *
	 * @spec exclude Listener plumbing, not a behavioural requirement.
	 */
	public function read(Event $event, ListenerSchemaResolverInterface $schemaResolver): ?SchemaWrite {
		if ($this->isOpenWrite(event: $event) === false) {
			return null;
		}

		try {
			$slug = $schemaResolver->guardSchemaSlug(entity: (new WrittenObject())->entityOf(event: $event));
		} catch (Throwable) {
			// Not knowing the schema is not knowing it is ours: never touch
			// another app's writes.
			return null;
		}

		return new SchemaWrite(event: $event, slug: $slug);
	}//end read()

	/**
	 * Whether the event is an object create or update that no listener has stopped.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true ObjectCreatingEvent|ObjectUpdatingEvent $event
	 * @psalm-assert-if-true ObjectCreatingEvent|ObjectUpdatingEvent $event
	 *
	 * @spec exclude Listener plumbing, not a behavioural requirement.
	 */
	private function isOpenWrite(Event $event): bool {
		return ($event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent)
			&& $event->isPropagationStopped() === false;
	}//end isOpenWrite()
}//end class
