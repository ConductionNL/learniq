<?php

/**
 * Learniq Exemption Grant Handler
 *
 * Listens for OpenRegister's ObjectTransitionedEvent and, when an
 * ExemptionCase transitions to `granted`, creates a GradeEntry
 * (`sourceKind: exemption`, `value: null`) copying `curriculumPlanId`/
 * `componentId`/`learnerId` from the case, links `exemptionCaseId`, then
 * drives that GradeEntry through its *existing* `publish` transition — not a
 * raw field write — so the standard audit trail and `gradePublished`
 * notification fire unchanged. Back-links the case's
 * `resultingGradeEntryId`.
 *
 * ADR-031 legitimate exception: cross-object create+transition bridge — an
 * ExemptionCase grant must create a GradeEntry and drive it through the
 * existing publish path. This cannot be expressed as schema metadata
 * declarations. Same cross-schema-side-effect shape as `ExcuseApprovalHandler`.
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
 * @spec openspec/specs/exam-board/spec.md#requirement-a-granted-exemption-feeds-grading-through-the-existing-publish-path
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\LearnerRefResolverInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Bridges ExemptionCase.granted → GradeEntry (sourceKind: exemption) create + publish.
 *
 * @implements IEventListener<Event>
 * @spec       openspec/specs/exam-board/spec.md#requirement-a-granted-exemption-feeds-grading-through-the-existing-publish-path
 */
class ExemptionGrantHandler implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const EXEMPTION_CASE_SCHEMA = 'exemption-case';
	private const GRADE_ENTRY_SCHEMA = 'grade-entry';
	private const CURRICULUM_PLAN_SCHEMA = 'curriculum-plan';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access service.
	 * @param TransitionEngine $transitionEngine OR lifecycle engine used to dispatch the `publish` transition.
	 * @param LoggerInterface $logger PSR logger.
	 * @param LearnerRefResolverInterface $profiles The learner's user id from the case's LearnerProfile.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly TransitionEngine $transitionEngine,
		private readonly LoggerInterface $logger,
		private readonly LearnerRefResolverInterface $profiles,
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
	 * @spec openspec/specs/exam-board/spec.md#requirement-a-granted-exemption-feeds-grading-through-the-existing-publish-path
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return;
		}

		if ($this->schemas->eventSchema(event: $event) !== self::EXEMPTION_CASE_SCHEMA
			|| $event->getTo() !== 'granted'
		) {
			return;
		}

		$this->createAndPublishGradeEntry(event: $event);

	}//end handle()

	/**
	 * Create the exemption GradeEntry and drive it through the existing publish transition.
	 *
	 * @param ObjectTransitionedEvent $event The ExemptionCase-granted transition event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/exam-board/spec.md#requirement-a-granted-exemption-feeds-grading-through-the-existing-publish-path
	 */
	private function createAndPublishGradeEntry(ObjectTransitionedEvent $event): void {
		$exemption = $event->getObject()->jsonSerialize();
		$caseId = ($this->idOf(row: $exemption) ?? '');

		$userId = $this->gradedUserId(exemption: $exemption, caseId: $caseId);
		if ($userId === null) {
			return;
		}

		$gradeEntryId = $this->savedGradeEntryId(entry: $this->gradeEntryFor(exemption: $exemption, caseId: $caseId, userId: $userId));
		if ($gradeEntryId === null) {
			$this->logger->warning(
				'[ExemptionGrantHandler] ExemptionCase {id} — created GradeEntry has no id; not publishing.',
				['id' => $caseId]
			);
			return;
		}

		$this->publishAndLink(exemption: $exemption, caseId: $caseId, gradeEntryId: $gradeEntryId);

	}//end createAndPublishGradeEntry()

	/**
	 * The Nextcloud user the exemption grades, or null (logged) when the case
	 * lacks a required field or its learner has no user.
	 *
	 * @param array<string, mixed> $exemption   The granted ExemptionCase.
	 * @param mixed                $caseId The case's id, for the log.
	 *
	 * @return string|null
	 */
	private function gradedUserId(array $exemption, mixed $caseId): ?string {
		if ($this->hasRequiredFields(exemption: $exemption) === false) {
			$this->logger->warning(
				'[ExemptionGrantHandler] ExemptionCase {id} missing learnerId/curriculumPlanId/componentId — skipping.',
				['id' => $caseId]
			);
			return null;
		}

		// ExemptionCase.learnerId is the LearnerProfile uuid; GradeEntry.learnerId
		// is the Nextcloud user id (its learnerRef is stamped from it).
		$userId = $this->learnerUserId(exemption: $exemption);
		if ($userId === null) {
			$this->logger->warning(
				'[ExemptionGrantHandler] ExemptionCase {id}: learner {learner} has no Nextcloud user — no GradeEntry created.',
				['id' => $caseId, 'learner' => $exemption['learnerId']]
			);
		}

		return $userId;

	}//end gradedUserId()

	/**
	 * Whether the case names its learner, curriculum plan and component.
	 *
	 * @param array<string, mixed> $exemption The granted ExemptionCase.
	 *
	 * @return bool
	 */
	private function hasRequiredFields(array $exemption): bool {
		foreach (['learnerId', 'curriculumPlanId', 'componentId'] as $field) {
			if (($exemption[$field] ?? '') === '') {
				return false;
			}
		}

		return true;
	}//end hasRequiredFields()

	/**
	 * Save the concept GradeEntry and answer its id, or null when the saved row has none.
	 *
	 * @param array<string, mixed> $entry The GradeEntry to create.
	 *
	 * @return mixed
	 */
	private function savedGradeEntryId(array $entry): mixed {
		$saved = $this->objectService->saveObject(
			object: $entry,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::GRADE_ENTRY_SCHEMA))
		);

		return $this->idOf(row: $saved->jsonSerialize());
	}//end savedGradeEntryId()

	/**
	 * A row's id, or its uuid when it has no id, or null.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return mixed
	 */
	private function idOf(array $row): mixed {
		return ($row['id'] ?? ($row['uuid'] ?? null));
	}//end idOf()

	/**
	 * The concept exemption GradeEntry for a granted case.
	 *
	 * @param array<string, mixed> $exemption   The granted ExemptionCase.
	 * @param mixed                $caseId The case's id.
	 * @param string               $userId The learner's Nextcloud user id.
	 *
	 * @return array<string, mixed>
	 */
	private function gradeEntryFor(array $exemption, mixed $caseId, string $userId): array {
		return [
			'learnerId' => $userId,
			'curriculumPlanId' => $exemption['curriculumPlanId'],
			'componentId' => $exemption['componentId'],
			'sourceKind' => 'exemption',
			'exemptionCaseId' => $caseId,
			'value' => null,
			'gradeScaleId' => $exemption['gradeScaleId'] ?? $this->planGradeScaleId(planId: (string)$exemption['curriculumPlanId']),
			'grader' => $exemption['decidedBy'] ?? 'examboard',
			'gradedAt' => date(DATE_ATOM),
			'tenant_id' => $exemption['tenant_id'] ?? '',
			'lifecycle' => 'concept',
		];

	}//end gradeEntryFor()

	/**
	 * The grade scale of the plan the case is about. An ExemptionCase carries no
	 * scale of its own, so the exemption entry takes the plan's.
	 *
	 * @param string $planId The CurriculumPlan's uuid.
	 *
	 * @return string The scale's uuid, '' when the plan cannot be read.
	 */
	private function planGradeScaleId(string $planId): string {
		if ($planId === '') {
			return '';
		}

		try {
			$plan = $this->objectService->find(
				id: $planId,
				options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::CURRICULUM_PLAN_SCHEMA)
			);
		} catch (Throwable) {
			return '';
		}

		$scaleId = ($plan?->jsonSerialize()['gradeScaleId'] ?? '');

		if (is_string($scaleId) === true) {
			return $scaleId;
		}

		return '';
	}//end planGradeScaleId()

	/**
	 * Publish the GradeEntry through the existing transition and back-link the case.
	 *
	 * @param array<string, mixed> $exemption         The granted ExemptionCase.
	 * @param mixed                $caseId       The case's id, for the log.
	 * @param mixed                $gradeEntryId The created GradeEntry's id.
	 *
	 * @return void
	 */
	private function publishAndLink(array $exemption, mixed $caseId, mixed $gradeEntryId): void {
		// Drive the *existing* publish transition — not a raw field write — so
		// OR's lifecycle engine fires the gradePublished notification and audit
		// trail exactly as it would for any other published entry.
		$this->transitionEngine->transition((string)$gradeEntryId, 'publish');

		// Back-link the case to the GradeEntry it produced.
		$this->objectService->saveObject(
			object: array_merge($exemption, ['resultingGradeEntryId' => $gradeEntryId]),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::EXEMPTION_CASE_SCHEMA))
		);

		$this->logger->info(
			'[ExemptionGrantHandler] ExemptionCase {id} granted — created and published GradeEntry {gradeEntryId}.',
			['id' => $caseId, 'gradeEntryId' => $gradeEntryId]
		);

	}//end publishAndLink()

	/**
	 * The case's learner as a Nextcloud user id: the stamped learnerUserId,
	 * else the ncUserId of the profile learnerId names, else null.
	 *
	 * @param array<string, mixed> $exemption The ExemptionCase.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/exam-board/spec.md#requirement-a-granted-exemption-feeds-grading-through-the-existing-publish-path
	 */
	private function learnerUserId(array $exemption): ?string {
		$userId = ($exemption['learnerUserId'] ?? null);
		if (is_string($userId) === true && $userId !== '') {
			return $userId;
		}

		return $this->profiles->userIdOf(learnerRef: (string)($exemption['learnerId'] ?? ''));
	}//end learnerUserId()
}//end class
