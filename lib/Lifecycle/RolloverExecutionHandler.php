<?php

/**
 * Learniq Rollover Execution Handler
 *
 * Listens for the RolloverPlan `previewed → executing` (and `failed → executing`
 * retry) transition and runs the chunked, idempotent rollover via RolloverService,
 * then drives the plan to `completed` or `failed`.
 *
 * Per the fleet jobs-never-ran bug, learniq does NOT register a background job
 * via `IRegistrationContext::registerJob`; async work in this app is event-driven
 * off OpenRegister's `ObjectTransitionedEvent` (the same mechanism every other
 * Learniq bridge uses). OR's lifecycle engine fires this event when an admin
 * transitions the plan to `executing`; execution is idempotent and resumable so a
 * `failed` plan can be retried without duplicating already-created cohorts or
 * carried-over enrolments.
 *
 * ADR-031 legitimate exception: the cross-object orchestration (cohort creation,
 * learner movement, NC group sync, enrolment carry-over, OSO queueing) cannot be
 * expressed as declarative schema metadata.
 *
 * @category Lifecycle
 * @package  OCA\Learniq\Lifecycle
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
 * @spec openspec/changes/archive/2026-06-15-school-year-rollover/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\Learniq\Exception\RolloverInterruptedException;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\RolloverExecutionServiceInterface;
use OCA\Learniq\Kernel\Contracts\RolloverServiceInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the rollover when a RolloverPlan transitions to `executing`.
 *
 * @spec openspec/changes/archive/2026-06-15-school-year-rollover/tasks.md
 */
class RolloverExecutionHandler implements IEventListener {
	/**
	 * OpenRegister register slug.
	 */
	private const LEARNIQ_REGISTER = 'learniq';

	/**
	 * RolloverPlan schema slug.
	 */
	private const SCHEMA = 'rollover-plan';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access service.
	 * @param RolloverServiceInterface $rolloverService Rollover preview logic (the dry-run gate).
	 * @param RolloverExecutionServiceInterface $executionService Rollover execution logic (the writes).
	 * @param LoggerInterface $logger PSR logger.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly RolloverServiceInterface $rolloverService,
		private readonly RolloverExecutionServiceInterface $executionService,
		private readonly LoggerInterface $logger,
		private readonly ListenerSchemaResolverInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Handle an ObjectTransitionedEvent for a RolloverPlan reaching `executing`.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-school-year-rollover/tasks.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER
			|| $this->schemas->eventSchema(event: $event) !== self::SCHEMA
			|| $event->getTo() !== 'executing'
		) {
			return;
		}

		$plan = (array)$event->getObject()->jsonSerialize();
		$this->executePlan(plan: $plan);
	}//end handle()

	/**
	 * Execute the plan when it still matches its preview and record the outcome:
	 * completed with its progress, or failed with the progress so far.
	 *
	 * @param array<string,mixed> $plan The RolloverPlan entering executing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-school-year-rollover/tasks.md
	 */
	private function executePlan(array $plan): void {
		$planId = (string)($plan['id'] ?? ($plan['uuid'] ?? ''));

		// Guard: a plan may only execute from a matching preview (the dry-run gate).
		if ($this->rolloverService->previewMatchesMappings(plan: $plan) === false) {
			$this->logger->warning('[RolloverExecutionHandler] Preview does not match mappings — failing plan {p}.', ['p' => $planId]);
			$this->failPlan(plan: $plan, reason: 'Preview does not match current mappings');
			return;
		}

		try {
			$progress = $this->executionService->execute(plan: $plan);

			$plan['perMappingProgress'] = $progress;
			$plan['lifecycle'] = 'completed';
			$plan['executedAt'] = date('c');
			$this->objectService->saveObject(
				object: $plan,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::SCHEMA))
			);

			$this->logger->info('[RolloverExecutionHandler] Rollover plan {p} completed.', ['p' => $planId]);
		} catch (Throwable $e) {
			// Record progress so far + fail; the plan is resumable via `retry`.
			if ($e instanceof RolloverInterruptedException) {
				$plan['perMappingProgress'] = $e->getProgress();
			}

			$this->logger->error('[RolloverExecutionHandler] Rollover plan {p} failed: {m}.', ['p' => $planId, 'm' => $e->getMessage()]);
			$this->failPlan(plan: $plan, reason: $e->getMessage());
		}
	}//end executePlan()

	/**
	 * Transition a plan to `failed`, recording the reason.
	 *
	 * @param array<string,mixed> $plan The plan object.
	 * @param string $reason The failure reason.
	 *
	 * @return void
	 */
	private function failPlan(array $plan, string $reason): void {
		$plan['lifecycle'] = 'failed';
		$plan['failureReason'] = $reason;
		$this->objectService->saveObject(
			object: $plan,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::SCHEMA))
		);
	}//end failPlan()
}//end class
