<?php

/**
 * Learniq Grade Rollup Handler
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Listens for OpenRegister's ObjectTransitionedEvent and handles two bridges:
 *
 * 1. GradeEntry → published: finds or creates the FinalGrade for the learner +
 *    curriculumPlan pair and recomputes it via GradeFormulaEvaluator. Also fans
 *    out the gradePublished notification to parents listed on the learner's
 *    LearnerProfile (the declarative x-openregister-notifications covers the
 *    learner directly; parents require a PHP bridge because OR's declarative
 *    notification system addresses a single field, not a related array).
 *
 * 2. AssessmentResult → graded: creates a concept GradeEntry bridging the
 *    auto-scored / teacher-scored result into the grading pipeline. Sets
 *    AssessmentResult.gradeEntryId. The teacher then reviews and publishes the
 *    concept entry via the GradebookView.
 *
 * ADR-031 legitimate exception: "Lifecycle handler — event-to-object-write bridge
 * that cannot be expressed as a schema declaration." Single responsibility:
 * translate ObjectTransitionedEvents into GradeEntry / FinalGrade writes.
 * No audit writes (OR's lifecycle engine handles those).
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-5
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-21
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-22
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\GradeFormulaEvaluatorInterface;
use OCA\Learniq\Kernel\Contracts\GradeVisibilityResolverInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Service\GradeNotice;
use OCA\Learniq\Service\SubjectStandingReader;
use OCA\Learniq\Support\FindOrNull;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Bridges GradeEntry.published → FinalGrade recompute and AssessmentResult.graded → GradeEntry creation.
 *
 * @implements IEventListener<Event>
 * @spec       openspec/specs/grading/spec.md#requirement-persist-grading-domain-objects-in-openregister
 */
class GradeRollupHandler implements IEventListener {
	use FindOrNull;

	private const LEARNIQ_REGISTER = 'learniq';
	private const GRADE_ENTRY_SCHEMA = 'grade-entry';
	private const FINAL_GRADE_SCHEMA = 'final-grade';
	private const ASSESSMENT_RESULT_SCHEMA = 'assessment-result';
	private const LEARNER_PROFILE_SCHEMA = 'learner-profile';
	private const CURRICULUM_PLAN_SCHEMA = 'curriculum-plan';
	private const PROGRAMME_SCHEMA = 'programme';
	private const GRADE_SCALE_SCHEMA = 'grade-scale';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 * @param GradeFormulaEvaluatorInterface $evaluator Formula evaluation engine.
	 * @param GradeVisibilityResolverInterface $visibilityResolver Scheduled-visibility-window resolver.
	 * @param ITimeFactory $timeFactory NC time source (injectable "now" for tests).
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 * @param LoggerInterface        $logger  Logs a roll-up that failed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly GradeFormulaEvaluatorInterface $evaluator,
		private readonly GradeVisibilityResolverInterface $visibilityResolver,
		private readonly ITimeFactory $timeFactory,
		private readonly ListenerSchemaResolverInterface $schemas,
		private readonly LoggerInterface $logger=new NullLogger(),
	) {
	}//end __construct()

	/**
	 * Handle an ObjectTransitionedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-5
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false
			|| $this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER
		) {
			return;
		}

		// The transition is committed before this runs. A roll-up that fails
		// must not throw: Nextcloud's dispatcher stops at a throwing listener,
		// so the listeners after this one on the same event (the correction
		// bookkeeping among them) would never run (live pass D9).
		try {
			$this->rollUpAfter(event: $event);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[GradeRollupHandler] The grade roll-up after a transition failed; the transition stands: {error}',
				['error' => $exception->getMessage(), 'exception' => $exception]
			);
		}

	}//end handle()

	/**
	 * Roll up after a published grade entry or a graded assessment result.
	 *
	 * @param ObjectTransitionedEvent $event The transition.
	 *
	 * @return void
	 */
	private function rollUpAfter(ObjectTransitionedEvent $event): void {
		if ($this->schemas->eventSchema(event: $event) === self::GRADE_ENTRY_SCHEMA
			&& $event->getTo() === 'published'
		) {
			$this->handleGradeEntryPublished(event: $event);
			return;
		}

		if ($this->schemas->eventSchema(event: $event) === self::ASSESSMENT_RESULT_SCHEMA
			&& $event->getTo() === 'graded'
		) {
			$this->handleAssessmentResultGraded(event: $event);
		}
	}//end rollUpAfter()

	/**
	 * Recompute FinalGrade and fan out parent notifications when a GradeEntry publishes.
	 *
	 * @param ObjectTransitionedEvent $event The transition event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-5
	 * @spec openspec/specs/grading/spec.md#requirement-persist-grading-domain-objects-in-openregister
	 */
	private function handleGradeEntryPublished(ObjectTransitionedEvent $event): void {
		$entry = $event->getObject()->jsonSerialize();
		$learnerId = $entry['learnerId'] ?? '';
		$curriculumPlanId = $entry['curriculumPlanId'] ?? '';
		$tenantId = $entry['tenant_id'] ?? '';

		if ($learnerId === '' || $curriculumPlanId === '') {
			return;
		}

		// FinalGrade recompute is unaffected by / does not wait on visibleFrom —
		// it recomputes at publish, not at visibleFrom (spec: "Roll-up is a
		// declared calculation, not a TimedJob").
		$average = $this->recomputeFinalGrade(
			learnerId: $learnerId,
			curriculumPlanId: $curriculumPlanId,
			tenantId: $tenantId,
			entry: $entry
		);

		// Her own message about the grade (vaartveld/Berichten), saved with
		// the resolved visibleFrom so it shows when the grade does.
		$entry = array_merge($entry, $this->pupilNotice(entry: $entry, average: $average));

		$visibleFrom = $this->resolveAndPersistVisibleFrom(curriculumPlanId: $curriculumPlanId, entry: $entry);

		$this->fanOutParentNotifications(gradeEntry: $entry, release: ['learnerId' => $learnerId, 'visibleFrom' => $visibleFrom]);

	}//end handleGradeEntryPublished()

	/**
	 * Resolve the effective `visibleFrom` for this publish and persist it onto the GradeEntry.
	 *
	 * An explicit teacher override (already present on `$entry['visibleFrom']`, set by the
	 * frontend as part of the same publish action) wins; otherwise the value is resolved from
	 * the governing CurriculumPlan's `gradeVisibilityPolicy`.
	 *
	 * The write below only ever changes the `visibleFrom` field — `lifecycle` stays `published`
	 * — so it does not re-trigger the `publish` transition (no recursive ObjectTransitionedEvent),
	 * and it reuses `$entry`'s own `id` so OpenRegister updates the existing row in place rather
	 * than creating a duplicate (the concern #183 flags for `fanOutParentNotifications()` below
	 * does not apply here since we never strip or omit the id).
	 *
	 * @param string $curriculumPlanId Plan UUID governing this entry.
	 * @param array $entry The published GradeEntry data (event snapshot).
	 *
	 * @return string ISO-8601 resolved `visibleFrom`.
	 *
	 * @spec openspec/changes/archive/2026-07-13-grade-visibility-scheduling/specs/grading/spec.md#scenario-curriculumplan-supplies-the-default-visibility-policy-when-a-teacher-does-not-override
	 */
	private function resolveAndPersistVisibleFrom(string $curriculumPlanId, array $entry): string {
		$policy = $this->fetchGradeVisibilityPolicy(curriculumPlanId: $curriculumPlanId);

		$override = $entry['visibleFrom'] ?? null;
		if (is_string($override) === false || $override === '') {
			$override = null;
		}

		$resolved = $this->visibilityResolver->resolve(
			override: $override,
			policy: $policy,
			publishedAt: $this->timeFactory->now()
		);

		$visibleFrom = $resolved->format(\DATE_ATOM);

		$this->objectService->saveObject(
			object: array_merge($entry, ['visibleFrom' => $visibleFrom]),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::GRADE_ENTRY_SCHEMA))
		);

		return $visibleFrom;
	}//end resolveAndPersistVisibleFrom()

	/**
	 * Fetch the governing CurriculumPlan's `gradeVisibilityPolicy`, if any.
	 *
	 * @param string $curriculumPlanId Plan UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-07-13-grade-visibility-scheduling/specs/grading/spec.md#scenario-curriculumplan-supplies-the-default-visibility-policy-when-a-teacher-does-not-override
	 */
	private function fetchGradeVisibilityPolicy(string $curriculumPlanId): ?array {
		// A system read: the publishing teacher may not read the plan (D9).
		$find = fn () => $this->objectService
			->find(
				id: $curriculumPlanId,
				options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::CURRICULUM_PLAN_SCHEMA),
				_rbac: false
			);
		$plan = $this->findOrNull(find: $find);
		if ($plan === null) {
			return null;
		}

		$planData = $plan->jsonSerialize();

		$policy = $planData['gradeVisibilityPolicy'] ?? null;
		if (is_array($policy) === false) {
			return null;
		}

		return $policy;
	}//end fetchGradeVisibilityPolicy()

	/**
	 * Find or create the FinalGrade, evaluate, and persist.
	 *
	 * @param string $learnerId NC user ID.
	 * @param string $curriculumPlanId Plan UUID.
	 * @param string $tenantId Tenant ID.
	 * @param array $entry The published GradeEntry.
	 *
	 * @return mixed The recomputed final grade's value (her new average), or null.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-21
	 * @spec openspec/specs/grading/spec.md#requirement-the-final-grade-roll-up-writes-only-declared-properties
	 */
	private function recomputeFinalGrade(
		string $learnerId,
		string $curriculumPlanId,
		string $tenantId,
		array $entry,
	): mixed {
		$result = $this->evaluator->evaluate(
			curriculumPlanId: $curriculumPlanId,
			learnerId: $learnerId
		);

		$existingObj = $this->storedFinalGrade(learnerId: $learnerId, curriculumPlanId: $curriculumPlanId);

		// FinalGrade declares no cohortId and no reader uses one (the programme
		// KPI filters on programmeId), so a row written before this was fixed
		// drops it on recompute instead of carrying an undeclared key forward.
		$existingData = $existingObj ?? [];
		unset($existingData['cohortId']);

		$data = array_merge(
			$existingData,
			[
				'learnerId' => $learnerId,
				'curriculumPlanId' => $curriculumPlanId,
				'programmeId' => $this->programmeFor(curriculumPlanId: $curriculumPlanId, current: ($existingObj['programmeId'] ?? null)),
				'courseId' => $entry['courseId'] ?? ($existingObj['courseId'] ?? null),
				'gradeScaleId' => $entry['gradeScaleId'] ?? ($existingObj['gradeScaleId'] ?? null),
				'tenant_id' => $tenantId,
				'value' => $result['value'],
				'passed' => $result['passed'],
				'breakdown' => $result['breakdown'],
				'lastRecomputedAt' => $result['lastRecomputedAt'],
			]
		);

		// What her next test does, in fields a sentence can read (vaartveld/Detail),
		// and which of her final grades for this course is the current one.
		$standing = new SubjectStandingReader(objectService: $this->objectService, logger: $this->logger);
		$data = $standing->stamp(finalGrade: $data, entry: $entry);

		$this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::FINAL_GRADE_SCHEMA))
		);

		$standing->retireOthersQuietly(learnerId: $learnerId, courseId: ($data['courseId'] ?? null), curriculumPlanId: $curriculumPlanId);

		return $data['value'] ?? null;

	}//end recomputeFinalGrade()

	/**
	 * The pupil's own notice of a published grade: the line, the text with
	 * her mark and her new average, and the flag her inbox lists it by
	 * (board vaartveld/Berichten). Bookkeeping fields, so a locked period
	 * does not refuse them (PublishedGradeFreezeListener).
	 *
	 * @param array<string, mixed> $entry   The published GradeEntry.
	 * @param mixed                $average Her recomputed final grade for the subject, or null.
	 *
	 * @return array{noticeSubject: string, noticeText: string, pupilNotice: true}
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-a-new-grade-of-hers-in-her-messages
	 */
	private function pupilNotice(array $entry, mixed $average): array {
		$courseName = (string) ($entry['courseName'] ?? '');
		$label = (string) ($entry['componentLabel'] ?? '');

		return [
			'noticeSubject' => (new GradeNotice())->subject(componentLabel: $label, courseName: $courseName),
			'noticeText' => (new GradeNotice())->text(
				value: ($entry['value'] ?? null),
				average: $average,
				courseName: $courseName,
				scaleKind: $this->scaleKind(scaleId: ($entry['gradeScaleId'] ?? null))
			),
			'pupilNotice' => true,
		];
	}//end pupilNotice()

	/**
	 * The kind of a grade scale ("numeric", "band", ...), or '' when it cannot be read.
	 *
	 * @param mixed $scaleId The GradeScale uuid.
	 *
	 * @return string
	 */
	private function scaleKind(mixed $scaleId): string {
		if (is_string($scaleId) === false || $scaleId === '') {
			return '';
		}

		// A system read: the publishing teacher may not read the scale.
		$find = fn () => $this->objectService
			->find(
				id: $scaleId,
				options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::GRADE_SCALE_SCHEMA),
				_rbac: false
			);
		return (string) ($this->findRowOrNull(find: $find)['kind'] ?? '');
	}//end scaleKind()

	/**
	 * The stored FinalGrade for a learner and plan as an array, or null when there is none.
	 *
	 * @param string $learnerId        NC user ID.
	 * @param string $curriculumPlanId Plan UUID.
	 *
	 * @return array<string, mixed>|null
	 */
	private function storedFinalGrade(string $learnerId, string $curriculumPlanId): ?array {
		$existing = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::FINAL_GRADE_SCHEMA,
					'learnerId' => $learnerId,
					'curriculumPlanId' => $curriculumPlanId,
				],
				'limit' => 1,
			]
		);

		if (empty($existing) === true) {
			return null;
		}

		if (is_array($existing[0]) === true) {
			return $existing[0];
		}

		return $existing[0]->jsonSerialize();

	}//end storedFinalGrade()

	/**
	 * The Programme a final grade belongs to: the one whose curriculum plan it
	 * was computed from. The programme KPI filters FinalGrade on programmeId,
	 * so a roll-up that never wrote it left every programme at zero. A plan no
	 * programme uses keeps what the row had (null for a course-level grade).
	 *
	 * @param string $curriculumPlanId Plan UUID.
	 * @param mixed $current The programmeId already on the row, if any.
	 *
	 * @return string|null The Programme UUID, or null.
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-the-final-grade-roll-up-writes-the-programme-it-belongs-to
	 */
	private function programmeFor(string $curriculumPlanId, mixed $current): ?string {
		$programmeId = $this->planProgrammeId(curriculumPlanId: $curriculumPlanId);
		if ($programmeId !== null) {
			return $programmeId;
		}

		if (is_string($current) === true && $current !== '') {
			return $current;
		}

		return null;
	}//end programmeFor()

	/**
	 * The id of the programme that uses a curriculum plan, or null.
	 *
	 * @param string $curriculumPlanId The curriculum plan.
	 *
	 * @return string|null
	 */
	private function planProgrammeId(string $curriculumPlanId): ?string {
		$programmes = $this->objectService->findAll($this->programmeQuery(curriculumPlanId: $curriculumPlanId));
		if (empty($programmes) === true) {
			return null;
		}

		return $this->programmeId(programme: $programmes[0]);
	}//end planProgrammeId()

	/**
	 * The read for the programme that uses a curriculum plan.
	 *
	 * @param string $curriculumPlanId The curriculum plan.
	 *
	 * @return array<string, mixed>
	 */
	private function programmeQuery(string $curriculumPlanId): array {
		return [
			'filters' => [
				'register' => self::LEARNIQ_REGISTER,
				'schema' => self::PROGRAMME_SCHEMA,
				'curriculumPlanId' => $curriculumPlanId,
			],
			'limit' => 1,
		];
	}//end programmeQuery()

	/**
	 * A programme's id (or uuid) when it is a non-empty string, or null.
	 *
	 * @param mixed $programme The programme row or entity.
	 *
	 * @return string|null
	 */
	private function programmeId(mixed $programme): ?string {
		if (is_array($programme) === false) {
			$programme = $programme->jsonSerialize();
		}

		$id = ($programme['id'] ?? ($programme['uuid'] ?? null));
		if (is_string($id) === true && $id !== '') {
			return $id;
		}

		return null;
	}//end programmeId()

	/**
	 * Resolve LearnerProfile.parentIds and fire the gradePublished notification for each parent.
	 *
	 * The declarative x-openregister-notifications on GradeEntry targets the learnerId only.
	 * Parents require an explicit PHP bridge per the design doc (§3.2).
	 * Notification is best-effort — a failure here does not roll back the FinalGrade recompute.
	 *
	 * @param array                                         $gradeEntry Published GradeEntry data.
	 * @param array{learnerId: string, visibleFrom: string} $release    The pupil's NC user ID and the ISO-8601 resolved
	 *                                                                  visibleFrom, stamped onto every fanned-out
	 *                                                                  GradeNotification so parent notifications fire
	 *                                                                  on the same schedule as the learner's.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-22
	 * @spec openspec/specs/grading/spec.md#requirement-persist-grading-domain-objects-in-openregister
	 */
	private function fanOutParentNotifications(array $gradeEntry, array $release): void {
		$learnerId = $release['learnerId'];
		$visibleFrom = $release['visibleFrom'];
		// LearnerProfile keys the pupil on ncUserId; it has no learnerId, and a
		// filter on an undeclared property matches nothing. Read without RBAC:
		// the publisher may not read LearnerProfile, and only parentIds is used.
		$profile = $this->parentProfile(learnerId: $learnerId);
		if ($profile === null) {
			return;
		}

		$parentIds = $profile['parentIds'] ?? [];

		if (empty($parentIds) === true) {
			return;
		}

		// Each parent receives a gradePublished notification.
		// OR's notification subsystem respects the parent's own notification preference
		// (instant vs daily-digest) stored via UserService::getNotificationPreferences().
		//
		// #183: do NOT re-save the GradeEntry object to send parent notifications —
		// that would either create duplicate GradeEntry records (if OR strips the id)
		// or re-trigger lifecycle events (if OR preserves the id). Instead, use a
		// dedicated 'grade-notification' schema so the canonical GradeEntry is never
		// touched during fan-out. If a dedicated notification schema is not yet available,
		// use OR's _notification side-channel on a fresh record with no GradeEntry data
		// to avoid contaminating the gradebook. Here we write a minimal notification
		// record (no grade fields, no uuid that matches the original GradeEntry).
		$sourceId = $gradeEntry['id'] ?? ($gradeEntry['uuid'] ?? '');
		foreach ($parentIds as $parentId) {
			if (empty($parentId) === true) {
				continue;
			}

			// Write a lightweight, isolated notification record.
			// The record has no id (fresh insert) and only the fields needed for the
			// notification — it is NOT the GradeEntry object itself. Fixes #183.
			$this->objectService->saveObject(
				object: [
					'event' => 'gradePublished',
					'recipient' => $parentId,
					'sourceId' => $sourceId,
					'learnerId' => $gradeEntry['learnerId'] ?? '',
					// The portal inbox reads a notice through the child it is about, and shows the
					// subject's name, never the grade (school-portals-use-the-new-blocks).
					'learnerRef' => ($profile['id'] ?? ($profile['uuid'] ?? ($gradeEntry['learnerRef'] ?? null))),
					'courseId' => $gradeEntry['courseId'] ?? null,
					'courseName' => $gradeEntry['courseName'] ?? null,
					'idempotencyKey' => $sourceId . '-parent-' . $parentId,
					'visibleFrom' => $visibleFrom,
					'tenant_id' => $gradeEntry['tenant_id'] ?? '',
					'_notification' => [
						'event' => 'gradePublished',
						'recipient' => $parentId,
						'sourceId' => $sourceId,
						'idempotencyKey' => $sourceId . '-parent-' . $parentId,
					],
				],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: 'grade-notification'))
			);
		}//end foreach

	}//end fanOutParentNotifications()

	/**
	 * The pupil's LearnerProfile as an array, or null when there is none.
	 *
	 * @param string $learnerId The pupil's Nextcloud user id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-persist-grading-domain-objects-in-openregister
	 */
	private function parentProfile(string $learnerId): ?array {
		$profiles = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::LEARNER_PROFILE_SCHEMA,
					'ncUserId' => $learnerId,
				],
				'limit' => 1,
			],
			_rbac: false
		);

		if (empty($profiles) === true) {
			return null;
		}

		$profile = $profiles[0];
		if (is_array($profiles[0]) === false) {
			$profile = $profiles[0]->jsonSerialize();
		}

		return $profile;
	}//end parentProfile()

	/**
	 * Create a concept GradeEntry when an AssessmentResult reaches `graded`.
	 *
	 * Bridges the auto-scored / teacher-scored result into the grading pipeline
	 * so the teacher can review and publish it via the GradebookView.
	 * Sets AssessmentResult.gradeEntryId after creation.
	 *
	 * @param ObjectTransitionedEvent $event The transition event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-21
	 */
	private function handleAssessmentResultGraded(ObjectTransitionedEvent $event): void {
		$result = $event->getObject()->jsonSerialize();

		$learnerId = $result['learnerId'] ?? '';
		$totalScore = $result['totalScore'] ?? null;
		$tenantId = $result['tenant_id'] ?? '';
		$componentId = $result['gradeEntryComponentId'] ?? null;
		$planId = $result['curriculumPlanId'] ?? null;
		$scaleId = $result['gradeScaleId'] ?? null;

		if ($this->needsGradeEntry(result: $result) === false) {
			return;
		}

		$gradeEntry = [
			'learnerId' => $learnerId,
			'curriculumPlanId' => $planId,
			'componentId' => $componentId,
			'sourceKind' => 'assessment-result',
			'assessmentResultId' => $result['id'] ?? null,
			'value' => (float)$totalScore,
			'gradeScaleId' => $scaleId ?? '',
			'grader' => 'auto',
			'gradedAt' => (new DateTimeImmutable())->format(\DATE_ATOM),
			'tenant_id' => $tenantId,
			'lifecycle' => 'concept',
		];

		$saved = $this->objectService->saveObject(
			object: $gradeEntry,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::GRADE_ENTRY_SCHEMA))
		);

		$savedData = $saved->jsonSerialize();

		$gradeEntryId = $savedData['id'] ?? null;

		if ($gradeEntryId === null) {
			return;
		}

		// Back-link the GradeEntry to the AssessmentResult.
		$this->objectService->saveObject(
			object: array_merge($result, ['gradeEntryId' => $gradeEntryId]),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::ASSESSMENT_RESULT_SCHEMA))
		);

	}//end handleAssessmentResultGraded()

	/**
	 * Whether a graded AssessmentResult should get a GradeEntry: it carries a learner,
	 * a score, a component and a plan (otherwise no meaningful entry can be made), and
	 * has no gradeEntryId yet (otherwise it would be a duplicate).
	 *
	 * @param array<string, mixed> $result The AssessmentResult.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-21
	 */
	private function needsGradeEntry(array $result): bool {
		$complete = ($result['learnerId'] ?? '') !== ''
			&& ($result['totalScore'] ?? null) !== null
			&& ($result['gradeEntryComponentId'] ?? null) !== null
			&& ($result['curriculumPlanId'] ?? null) !== null;

		return $complete === true && ($result['gradeEntryId'] ?? null) === null;
	}//end needsGradeEntry()
}//end class
