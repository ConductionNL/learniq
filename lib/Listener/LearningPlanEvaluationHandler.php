<?php

/**
 * Learniq Learning Plan Evaluation Handler
 *
 * IEventListener for OpenRegister's ObjectTransitionedEvent. When a
 * LearningPlanEvaluation transitions to `recorded`, this handler:
 *
 * 1. Reads the parent LearningPlan's current goals array.
 * 2. For each goalOutcome in the evaluation, updates the corresponding goal's
 *    `status` field:
 *      - 'met'       → goal.status = 'met'
 *      - 'adjusted'  → goal.status = 'adjusted'
 *      - 'dropped'   → goal.status = 'dropped'
 *      - 'continued' → goal.status unchanged (left as 'open')
 * 3. Writes `LearningPlan.nextReviewAt` from the evaluation's `nextReviewAt`.
 * 4. Persists the updated LearningPlan via ObjectService::saveObject.
 *
 * ADR-031 legitimate exception: "Lifecycle handler — event-to-object-write bridge
 * that cannot be expressed as a schema declaration." Single responsibility:
 * translate an evaluation record event into LearningPlan goal-status updates.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-23
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Updates LearningPlan goal statuses and next-review date when an evaluation is recorded.
 *
 * @implements IEventListener<Event>
 */
class LearningPlanEvaluationHandler implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const EVALUATION_SCHEMA = 'learning-plan-evaluation';
	private const LEARNING_PLAN_SCHEMA = 'learning-plan';

	/**
	 * Outcome values that cause a goal status update.
	 * 'continued' is intentionally absent — it leaves status as 'open'.
	 *
	 * @var array<string,string>
	 */
	private const OUTCOME_TO_STATUS = [
		'met' => 'met',
		'adjusted' => 'adjusted',
		'dropped' => 'dropped',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
		private readonly ListenerSchemaResolverInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Handle an ObjectTransitionedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-23
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return;
		}

		if ($this->schemas->eventSchema(event: $event) !== self::EVALUATION_SCHEMA) {
			return;
		}

		if ($event->getTo() !== 'recorded') {
			return;
		}

		$this->handleEvaluationRecorded(event: $event);

	}//end handle()

	/**
	 * Apply evaluation goal outcomes to the parent LearningPlan.
	 *
	 * @param ObjectTransitionedEvent $event The transition event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-23
	 */
	private function handleEvaluationRecorded(ObjectTransitionedEvent $event): void {
		$evaluation = $event->getObject()->jsonSerialize();
		$planId = $evaluation['learningPlanId'] ?? '';
		if ($planId === '') {
			$this->logger->warning('[LearningPlanEvaluationHandler] Evaluation has no learningPlanId — skipping.');
			return;
		}

		$plan = $this->fetchPlan(planId: $planId);
		if ($plan === null) {
			return;
		}

		$updated = $this->updatedPlan(plan: $plan, evaluation: $evaluation);
		if ($updated === null) {
			$this->logger->info('[LearningPlanEvaluationHandler] No changes needed for LearningPlan {id}.', ['id' => $planId]);
			return;
		}

		$this->savePlan(plan: $updated, planId: $planId);

	}//end handleEvaluationRecorded()

	/**
	 * The plan with the evaluation's goal outcomes and next review date applied, or null when nothing changed.
	 *
	 * @param array<string, mixed> $plan       The parent LearningPlan.
	 * @param array<string, mixed> $evaluation The recorded evaluation.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-23
	 */
	private function updatedPlan(array $plan, array $evaluation): ?array {
		$outcomeMap = $this->buildOutcomeMap(goalOutcomes: ($evaluation['goalOutcomes'] ?? []));
		$applied = $this->applyOutcomesToGoals(goals: ($plan['goals'] ?? []), outcomeMap: $outcomeMap);
		$plan['goals'] = $applied['goals'];
		$nextReviewAt = $evaluation['nextReviewAt'] ?? null;
		if ($nextReviewAt !== null) {
			$plan['nextReviewAt'] = $nextReviewAt;
		}

		if ($applied['changed'] === false && $nextReviewAt === null) {
			return null;
		}

		return $plan;

	}//end updatedPlan()

	/**
	 * Save the updated LearningPlan and log it.
	 *
	 * @param array<string, mixed> $plan   The updated LearningPlan.
	 * @param mixed                $planId Its id, for the log line.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-23
	 */
	private function savePlan(array $plan, mixed $planId): void {
		$target = new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::LEARNING_PLAN_SCHEMA);
		$this->objectService->saveObject(object: $plan, options: new ObjectSaveOptions(target: $target));
		$this->logger->info('[LearningPlanEvaluationHandler] Updated LearningPlan {id} after evaluation recorded.', ['id' => $planId]);

	}//end savePlan()

	/**
	 * The parent LearningPlan as an array, or null (logged) when it does not exist.
	 *
	 * @param mixed $planId The evaluation's learningPlanId.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-23
	 */
	private function fetchPlan(mixed $planId): ?array {
		$plans = $this->objectService->findAll(
			[
				'ids' => [$planId],
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::LEARNING_PLAN_SCHEMA,
				],
				'limit' => 1,
			]
		);

		if (empty($plans) === true) {
			$this->logger->warning(
				'[LearningPlanEvaluationHandler] LearningPlan {id} not found — skipping.',
				['id' => $planId]
			);
			return null;
		}

		$plan = $plans[0];
		if (is_array($plans[0]) === false) {
			$plan = $plans[0]->jsonSerialize();
		}

		return $plan;
	}//end fetchPlan()

	/**
	 * Build the goalId => outcome map for O(1) lookups.
	 *
	 * An outcome row naming no goal cannot be applied to anything, so it is
	 * dropped rather than defaulted onto an arbitrary goal.
	 *
	 * @param array<int,array<string,mixed>> $goalOutcomes The evaluation's goalOutcomes rows.
	 *
	 * @return array<string,mixed> Map of goalId => outcome.
	 *
	 * @spec openspec/changes/learning-plan/specs/learning-plan/spec.md#requirement-learningplanevaluation-schema-persistence-and-goal-status-update
	 */
	private function buildOutcomeMap(array $goalOutcomes): array {
		$outcomeMap = [];
		foreach ($goalOutcomes as $outcome) {
			$goalId = $outcome['goalId'] ?? null;
			if ($goalId !== null) {
				$outcomeMap[$goalId] = ($outcome['outcome'] ?? 'continued');
			}
		}

		return $outcomeMap;
	}//end buildOutcomeMap()

	/**
	 * Apply the recorded outcomes to the plan's goals.
	 *
	 * A goal the evaluation did not mention is left alone, and so is one whose
	 * outcome is `continued` — only an outcome that maps to a different status
	 * changes anything, which is what makes the `changed` flag meaningful.
	 *
	 * @param array<int,array<string,mixed>> $goals The LearningPlan's goals.
	 * @param array<string,mixed> $outcomeMap Map of goalId => outcome.
	 *
	 * @return array{goals: array<int,array<string,mixed>>, changed: bool}
	 *
	 * @spec openspec/changes/learning-plan/specs/learning-plan/spec.md#requirement-learningplanevaluation-schema-persistence-and-goal-status-update
	 */
	private function applyOutcomesToGoals(array $goals, array $outcomeMap): array {
		$changed = false;

		foreach ($goals as $key => $goal) {
			$newStatus = self::statusFor(goal: $goal, outcomeMap: $outcomeMap);
			if ($newStatus !== null && ($goal['status'] ?? 'open') !== $newStatus) {
				$goals[$key]['status'] = $newStatus;
				$changed = true;
			}
		}

		return [
			'goals' => $goals,
			'changed' => $changed,
		];

	}//end applyOutcomesToGoals()

	/**
	 * The status the recorded outcome gives a goal, or null when it gives none.
	 *
	 * @param mixed               $goal       One of the plan's goals.
	 * @param array<string,mixed> $outcomeMap Map of goalId => outcome.
	 *
	 * @return string|null
	 */
	private static function statusFor(mixed $goal, array $outcomeMap): ?string {
		$goalId = $goal['goalId'] ?? null;
		if ($goalId === null) {
			return null;
		}

		$outcome = ($outcomeMap[$goalId] ?? null);
		if ($outcome === null || isset(self::OUTCOME_TO_STATUS[$outcome]) === false) {
			// Unmentioned, or 'continued' — leave the status as-is.
			return null;
		}

		return self::OUTCOME_TO_STATUS[$outcome];
	}//end statusFor()
}//end class
