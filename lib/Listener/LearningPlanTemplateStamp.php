<?php

/**
 * Learniq LearningPlanTemplateStamp
 *
 * A new learning plan that names a template starts from it. Only on create,
 * so an edit never overwrites what a coordinator has filled in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/learning-plan/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Service\LearningPlanTemplateCopy;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;

/**
 * Copies the kind and the sections of a learning plan template into a new plan.
 *
 * @spec openspec/specs/learning-plan/spec.md
 */
class LearningPlanTemplateStamp implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param LearningPlanTemplateCopy        $copy           What a plan takes from its template
	 * @param ListenerSchemaResolverInterface $schemaResolver Names the schema of the written object
	 */
	public function __construct(
		private readonly LearningPlanTemplateCopy $copy,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
	) {
	}//end __construct()

	/**
	 * Start a new plan from its template.
	 *
	 * @param Event $event The pre-write event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false || $event->isPropagationStopped() === true) {
			return;
		}

		$entity = (new WrittenObject())->entityOf(event: $event);
		if ($this->isPlan(entity: $entity) === true) {
			$plan = array_merge(($entity->getObject() ?? []), $event->getModifiedData());
			$event->setModifiedData(array_merge($event->getModifiedData(), $this->copy->fieldsFor(plan: $plan)));
		}
	}//end handle()

	/**
	 * Whether the written object is a learning plan; not knowing the schema is not knowing it is ours.
	 *
	 * @param object $entity The written object
	 *
	 * @return bool
	 */
	private function isPlan(object $entity): bool {
		try {
			return $this->schemaResolver->guardSchemaSlug(entity: $entity) === 'learning-plan';
		} catch (Throwable) {
			return false;
		}
	}//end isPlan()
}//end class
