<?php

/**
 * Learniq Elective Offer Copies Stamp
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Keeps an optional-lesson offer's next-lesson copies (ElectiveOfferCopies)
 * current, so the pupil's portal reads the next date, the room and the
 * places left from the offer alone:
 *
 * - on every create and update of an `elective-offer` it writes fresh copies
 *   into the same write;
 * - after every create and update of an `elective-sign-up` it saves the
 *   sign-up's offer again when its copies changed, so a sign-up or a
 *   withdrawal moves the places-left line at once.
 *
 * A failure to read or save is logged and never blocks the write it follows.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-her-schools-open-support-lessons-and-signs-herself-up
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\ElectiveServiceInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Service\ElectiveLessonRows;
use OCA\Learniq\Service\ElectiveOfferCopies;
use OCA\Learniq\Service\ElectiveService;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes an offer's next-lesson copies.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-her-schools-open-support-lessons-and-signs-herself-up
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It listens to the four object events
 * (creating, updating, created, updated) and saves through OpenRegister's value objects;
 * each dependency is one capability the stamp needs.
 */
class ElectiveOfferCopiesStamp implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemas    Entity schema id to slug.
	 * @param ElectiveServiceInterface        $electives  Reads the offer of a sign-up.
	 * @param ElectiveOfferCopies             $copies     Computes the copies.
	 * @param ElectiveLessonRows              $lessonRows Brings the offer's lesson rows in line.
	 * @param ObjectService                   $objects    Saves the offer again.
	 * @param LoggerInterface                 $logger     PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemas,
		private readonly ElectiveServiceInterface $electives,
		private readonly ElectiveOfferCopies $copies,
		private readonly ElectiveLessonRows $lessonRows,
		private readonly ObjectService $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stamp an offer write, or refresh the offer of a saved sign-up.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-her-schools-open-support-lessons-and-signs-herself-up
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent) {
			$this->stampOffer(event: $event);
			return;
		}

		if ($event instanceof ObjectCreatedEvent) {
			$this->refreshOfferOf(entity: $event->getObject());
			$this->syncLessonRowsOf(entity: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatedEvent) {
			$this->refreshOfferOf(entity: $event->getNewObject());
			$this->syncLessonRowsOf(entity: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Write fresh copies into an offer's own create or update.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write.
	 *
	 * @return void
	 */
	private function stampOffer(ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		if ($event->isPropagationStopped() === true) {
			return;
		}

		$entity = $this->entityOf(event: $event);

		if ($this->slug(entity: $entity) !== ElectiveService::OFFER_SCHEMA) {
			return;
		}

		$offer = array_merge(($entity->getObject() ?? []), $event->getModifiedData());
		$offer['id'] = (string)($entity->getUuid() ?? '');
		try {
			$copies = $this->copies->copies(offer: $offer, now: new DateTimeImmutable());
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[ElectiveOfferCopiesStamp] The next lesson of an offer could not be read: {msg}',
				['msg' => $exception->getMessage()]
			);
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), $copies));
	}//end stampOffer()

	/**
	 * The object an event is about: the new state of an update.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event.
	 *
	 * @return mixed
	 */
	private function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): mixed {
		if ($event instanceof ObjectUpdatingEvent) {
			return $event->getNewObject();
		}

		return $event->getObject();
	}//end entityOf()

	/**
	 * Save a sign-up's offer again when its copies changed; the save's own
	 * updating event stamps the fresh copies.
	 *
	 * @param object $entity The saved sign-up.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-her-schools-open-support-lessons-and-signs-herself-up
	 */
	private function refreshOfferOf(object $entity): void {
		if ($this->slug(entity: $entity) !== ElectiveServiceInterface::SIGN_UP_SCHEMA) {
			return;
		}

		$offerId = (string)((($entity->getObject() ?? [])['offerId'] ?? ''));
		if ($offerId === '') {
			return;
		}

		try {
			$offer = $this->electives->offer(offerId: $offerId);
			if ($offer === null) {
				return;
			}

			$copies = $this->copies->copies(offer: $offer, now: new DateTimeImmutable());
			if ($this->copies->differ(offer: $offer, copies: $copies) === false) {
				return;
			}

			// The offer is saved as stored: its copies are read-only
			// properties, which OpenRegister lets only the write's own
			// ObjectUpdatingEvent set, so stampOffer() writes the fresh ones.
			$this->objects->saveObject(
				object: $offer,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: ElectiveServiceInterface::REGISTER, schema: ElectiveService::OFFER_SCHEMA),
					uuid: $offerId
				),
				_rbac: false
			);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[ElectiveOfferCopiesStamp] The places left of an offer could not be refreshed: {msg}',
				['msg' => $exception->getMessage()]
			);
		}
	}//end refreshOfferOf()

	/**
	 * After an offer or one of its sign-ups is written, bring the offer's
	 * lesson rows in line (ElectiveLessonRows): one row per coming lesson,
	 * with its places left, for the pupil's portal. A failure is logged and
	 * never stops the write itself.
	 *
	 * @param object $entity The written object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-signs-up-for-one-lesson-of-a-support-lesson
	 */
	private function syncLessonRowsOf(object $entity): void {
		$slug = $this->slug(entity: $entity);
		$offerId = '';
		if ($slug === ElectiveService::OFFER_SCHEMA) {
			$offerId = (string)($entity->getUuid() ?? '');
		} else if ($slug === ElectiveServiceInterface::SIGN_UP_SCHEMA) {
			$offerId = (string)((($entity->getObject() ?? [])['offerId'] ?? ''));
		}

		if ($offerId === '') {
			return;
		}

		try {
			$offer = $this->electives->offer(offerId: $offerId);
			if ($offer === null) {
				return;
			}

			$this->lessonRows->sync(offer: $offer, now: new DateTimeImmutable());
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[ElectiveOfferCopiesStamp] The lesson rows of an offer could not be refreshed: {msg}',
				['msg' => $exception->getMessage()]
			);
		}
	}//end syncLessonRowsOf()

	/**
	 * The entity's schema slug, '' when it cannot be read.
	 *
	 * @param object $entity The entity.
	 *
	 * @return string
	 */
	private function slug(object $entity): string {
		try {
			return $this->schemas->guardSchemaSlug(entity: $entity);
		} catch (Throwable $exception) {
			return '';
		}
	}//end slug()
}//end class
