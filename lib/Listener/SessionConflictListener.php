<?php

/**
 * Learniq Session Conflict Listener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * IEventListener for Session create/update (OR's `ObjectCreatedEvent` and
 * `ObjectUpdatedEvent`, filtered to register=learniq, schema=session).
 * Delegates the actual pairwise overlap scan to
 * {@see \OCA\Learniq\Timetabling\TimetableConflictDetector} — this class'
 * only responsibility is filtering the incoming OR event to the right
 * schema and invoking the detector for the single changed Session, per the
 * timetabling spec's "Detection MUST run as an OR-event-driven scan (on
 * Session create/update...)" requirement.
 *
 * ObjectUpdatedEvent has no prior learniq listener precedent (verified: every
 * other event-driven listener in this app's lib/AppInfo/Application.php
 * registers against `ObjectCreatedEvent`, `ObjectCreatingEvent`, or
 * `ObjectTransitionedEvent` only) — it is, however, a real, already-shipped
 * OpenRegister event class (`OCA\OpenRegister\Event\ObjectUpdatedEvent`,
 * `getObject()`/`getOldObject()`), the natural analogue needed here since a
 * Session's `roomId`/`startsAt`/`endsAt` can be edited via the generic OR
 * object-update endpoint without going through any lifecycle transition.
 *
 * ADR-031 legitimate exception: cross-object write bridge dispatcher — the
 * actual conflict-detection algorithm lives in TimetableConflictDetector,
 * not here.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/timetabling/spec.md#requirement-conflict-detection-flags-double-bookings-and-capacity-overruns-without-resolving-them
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\TimetableConflictDetectorInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Triggers TimetableConflictDetector for a single created/updated Session.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/timetabling/spec.md#requirement-conflict-detection-flags-double-bookings-and-capacity-overruns-without-resolving-them
 */
class SessionConflictListener implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const SESSION_SCHEMA = 'session';

	/**
	 * Constructor.
	 *
	 * @param TimetableConflictDetectorInterface $detector The pairwise overlap scan engine.
	 * @param ListenerSchemaResolverInterface $schemaResolver Resolves the entity's register/schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TimetableConflictDetectorInterface $detector,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
	) {
	}//end __construct()

	/**
	 * Handle an ObjectCreatedEvent or ObjectUpdatedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#scenario-two-sessions-imported-for-the-same-room-at-overlapping-times-are-flagged-not-auto-moved
	 */
	#[\Override]
	public function handle(Event $event): void {
		$object = null;
		if ($event instanceof ObjectCreatedEvent === true) {
			$object = $event->getObject();
		}

		if ($event instanceof ObjectUpdatedEvent === true) {
			$object = $event->getObject();
		}

		if ($object === null) {
			return;
		}

		if ($this->schemaResolver->registerSlug(entity: $object) !== self::LEARNIQ_REGISTER
			|| $this->schemaResolver->schemaSlug(entity: $object) !== self::SESSION_SCHEMA
		) {
			return;
		}

		$this->detector->scan([$object->jsonSerialize()]);

	}//end handle()
}//end class
