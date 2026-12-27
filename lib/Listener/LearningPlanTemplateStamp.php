<?php

/**
 * Learniq LearningPlanTemplateStamp
 *
 * A new learning plan that names a template starts from it: the plan takes
 * the template's kind and opens with the template's sections. Only on create,
 * and only when the plan has no sections of its own yet, so an edit never
 * overwrites what a coordinator has filled in.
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

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies the kind and the sections of a learning plan template into a new plan.
 *
 * @spec openspec/specs/learning-plan/spec.md
 */
class LearningPlanTemplateStamp implements IEventListener {

	private const REGISTER = 'learniq';

	private const PLAN_SCHEMA = 'learning-plan';

	private const TEMPLATE_SCHEMA = 'learning-plan-template';

	private const ACTIVE = 'active';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Names the schema of the written object
	 * @param ObjectService                   $objectService  Reads the template
	 * @param LoggerInterface                 $logger         Logger
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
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
		if ($this->isPlan(entity: $entity) === false) {
			return;
		}

		$template = $this->activeTemplateFor(plan: array_merge(($entity->getObject() ?? []), $event->getModifiedData()));
		if ($template === null) {
			return;
		}

		$stamp = ['sections' => array_values((array)($template['sections'] ?? []))];
		if (is_string($template['kind'] ?? null) === true && $template['kind'] !== '') {
			$stamp['kind'] = $template['kind'];
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), $stamp));
	}//end handle()

	/**
	 * The active template a new plan names, when the plan has no sections yet.
	 *
	 * @param array<string, mixed> $plan The plan as written
	 *
	 * @return array<string, mixed>|null
	 */
	private function activeTemplateFor(array $plan): ?array {
		$templateId = $plan['templateId'] ?? null;
		if (is_string($templateId) === false || $templateId === '' || empty($plan['sections']) === false) {
			return null;
		}

		$template = $this->templateOf(templateId: $templateId);
		if ($template === null || ($template['lifecycle'] ?? null) !== self::ACTIVE) {
			return null;
		}

		return $template;
	}//end activeTemplateFor()

	/**
	 * Whether the written object is a learning plan.
	 *
	 * @param ObjectEntity $entity The written object
	 *
	 * @return bool
	 */
	private function isPlan(ObjectEntity $entity): bool {
		try {
			return $this->schemaResolver->guardSchemaSlug(entity: $entity) === self::PLAN_SCHEMA;
		} catch (Throwable) {
			// Not knowing the schema is not knowing it is ours: never break another app's writes.
			return false;
		}
	}//end isPlan()

	/**
	 * The template as an array, or null when it cannot be read.
	 *
	 * @param string $templateId The template UUID
	 *
	 * @return array<string, mixed>|null
	 */
	private function templateOf(string $templateId): ?array {
		try {
			$found = $this->objectService->find(
				id: $templateId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::TEMPLATE_SCHEMA),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[LearningPlanTemplateStamp] The template {id} could not be read, the plan starts empty: {msg}',
				['id' => $templateId, 'msg' => $exception->getMessage()]
			);
			return null;
		}

		if ($found === null) {
			return null;
		}

		return (array)($found->getObject() ?? []);
	}//end templateOf()
}//end class
