<?php

/**
 * Learniq Trainer Step Task Sync
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * After a write that can open or close a workplace trainer's step (a
 * placement, a work process assessment, a placement agreement, a signature
 * on one, or the trainer herself once her portal account is remembered),
 * TrainerStepTasks brings her portal tasks in line.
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
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Bpv\TrainerStepTasks;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Routes a written object to the trainer step sync of its placement.
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 *
 * @template-implements IEventListener<Event>
 */
class TrainerStepTaskSync implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells the schemas apart.
	 * @param TrainerStepTasks                $steps          Writes the trainer's tasks.
	 * @param LoggerInterface                 $logger         Reports a sync that failed.
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly TrainerStepTasks $steps,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Sync the trainer steps a write can move; never breaks the write.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
	 */
	#[\Override]
	public function handle(Event $event): void {
		$entity = null;
		$before = null;
		try {
			if ($event instanceof ObjectTransitionedEvent === true) {
				// A lifecycle move (a placement going active, an agreement
				// going to signing, an assessment submitted) is a transition.
				$entity = $event->getObject();
				if ($this->schemaResolver->eventRegister(event: $event) === 'learniq') {
					$this->route(slug: $this->schemaResolver->eventSchema(event: $event), entity: $entity, before: null);
				}

				return;
			}

			if ($event instanceof ObjectUpdatedEvent === true) {
				$entity = $event->getNewObject();
				$before = $event->getOldObject();
			} else if ($event instanceof ObjectCreatedEvent === true) {
				$entity = $event->getObject();
			}

			if ($entity !== null) {
				$this->route(slug: $this->schemaResolver->guardSchemaSlug(entity: $entity), entity: $entity, before: $before);
			}
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[TrainerStepTaskSync] Could not sync the trainer steps for {id}: {msg}',
				['id' => $entity?->getUuid(), 'msg' => $exception->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Send the write to the sync that matches its schema.
	 *
	 * @param string            $slug   The written object's schema slug.
	 * @param ObjectEntity      $entity The written object.
	 * @param ObjectEntity|null $before The object before an update.
	 *
	 * @return void
	 */
	private function route(string $slug, ObjectEntity $entity, ?ObjectEntity $before): void {
		$data = ($entity->getObject() ?? []);
		switch ($slug) {
			case 'bpv-placement':
				$former = '';
				if ($before !== null) {
					$former = (string)(($before->getObject() ?? [])['practicalTrainerId'] ?? '');
				}

				$this->steps->syncPlacement(placementId: (string)$entity->getUuid(), formerTrainerId: $former);
				return;
			case 'werkproces-assessment':
				$this->steps->syncPlacement(placementId: trim((string)($data['bpvPlacementId'] ?? '')));
				return;
			case 'praktijkovereenkomst':
				$this->steps->syncAgreement(agreementId: (string)$entity->getUuid());
				return;
			case 'pok-signature':
				$this->steps->syncAgreement(agreementId: trim((string)($data['subjectId'] ?? '')));
				return;
			case 'praktijkopleider':
				$this->syncTrainerWhenRemembered(entity: $entity, before: $before);
				return;
		}//end switch
	}//end route()

	/**
	 * Sync a trainer's placements when her portal account was just remembered.
	 *
	 * @param ObjectEntity      $entity The trainer.
	 * @param ObjectEntity|null $before The trainer before the update.
	 *
	 * @return void
	 */
	private function syncTrainerWhenRemembered(ObjectEntity $entity, ?ObjectEntity $before): void {
		$now = trim((string)(($entity->getObject() ?? [])['portalSubjectRef'] ?? ''));
		$was = '';
		if ($before !== null) {
			$was = trim((string)(($before->getObject() ?? [])['portalSubjectRef'] ?? ''));
		}

		if ($now !== '' && $now !== $was) {
			$this->steps->syncTrainer(trainerId: (string)$entity->getUuid());
		}
	}//end syncTrainerWhenRemembered()
}//end class
