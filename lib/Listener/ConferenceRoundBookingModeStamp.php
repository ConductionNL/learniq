<?php

/**
 * Learniq conference round booking mode stamp
 *
 * A new ConferenceRound without a `bookingMode` gets one: `direct` in a
 * primary school (segment `po`), where the parent picks a free time and the
 * teacher acknowledges it, and `preference` everywhere else, where parents
 * ask and the school plans (the flow secondary schools use).
 *
 * Only creates are stamped. A round stored before `bookingMode` existed keeps
 * no value and so keeps the preference flow it was created for
 * (ConferenceBookingMode reads a missing value as `preference`). A value the
 * creator chose is never changed.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\SegmentServiceInterface;
use OCA\Learniq\Service\ConferenceBookingMode;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fills `bookingMode` on a new conference round.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 */
class ConferenceRoundBookingModeStamp implements IEventListener {

	private const ROUND_SCHEMA = 'conference-round';

	private const PRIMARY_SEGMENT = 'po';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Entity schema id to slug.
	 * @param SegmentServiceInterface $segments The kind of school this instance runs as.
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly SegmentServiceInterface $segments,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stamp the booking mode on a round create that has none.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false || $event->isPropagationStopped() === true) {
			return;
		}

		if ($this->isRound(event: $event) === false) {
			return;
		}

		$payload = array_merge(($event->getObject()->getObject() ?? []), $event->getModifiedData());
		if ($this->hasChosenMode(payload: $payload) === true) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), ['bookingMode' => $this->defaultMode()]));
	}//end handle()

	/**
	 * Whether the object being created is a conference round. An entity whose
	 * schema cannot be resolved is not one.
	 *
	 * @param ObjectCreatingEvent $event The create event.
	 *
	 * @return bool
	 */
	private function isRound(ObjectCreatingEvent $event): bool {
		try {
			return $this->schemaResolver->guardSchemaSlug(entity: $event->getObject()) === self::ROUND_SCHEMA;
		} catch (Throwable $exception) {
			return false;
		}
	}//end isRound()

	/**
	 * Whether the round already names a booking mode this app knows.
	 *
	 * @param array<string, mixed> $payload The round's data with the pending changes.
	 *
	 * @return bool
	 */
	private function hasChosenMode(array $payload): bool {
		return in_array(($payload['bookingMode'] ?? null), [ConferenceBookingMode::DIRECT, ConferenceBookingMode::PREFERENCE], true);
	}//end hasChosenMode()

	/**
	 * Direct booking in a primary school, preference booking elsewhere. A
	 * segment that cannot be read gives the old flow.
	 *
	 * @return string
	 */
	private function defaultMode(): string {
		try {
			if ($this->segments->currentSegment() === self::PRIMARY_SEGMENT) {
				return ConferenceBookingMode::DIRECT;
			}
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[ConferenceRoundBookingModeStamp] The segment could not be read; the round books by preference: {msg}',
				['msg' => $exception->getMessage()]
			);
		}

		return ConferenceBookingMode::PREFERENCE;
	}//end defaultMode()
}//end class
