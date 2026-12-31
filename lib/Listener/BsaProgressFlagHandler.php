<?php

/**
 * Learniq BSA Progress Flag Handler
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Listens for OpenRegister's ObjectTransitionedEvent on the same GradeEntry
 * `-> published` transition GradeRollupHandler already reacts to (a learner's
 * cumulative earned credits can only change when a GradeEntry publishes and
 * FinalGrade recomputes). For the affected learner, resolves the Programme(s)
 * their published Course belongs to, finds every `active` BsaTrajectory for
 * that Programme, computes `ectsEarned` via BsaProgressEvaluator, and — once
 * the trajectory's `windowOpensAt` has passed and `ectsEarned` falls below
 * `interimNormEcts` — creates a `BsaProgressFlag` (`open`), idempotency-keyed
 * so re-crossing the same trajectory doesn't duplicate flags.
 *
 * ADR-031 legitimate exception: new-object creation in response to a
 * calculatedChange-equivalent recompute cannot be expressed as schema
 * metadata declarations — mirrors AttendanceFlagCreationHandler's role for
 * AttendanceThreshold, and GradeRollupHandler's role for FinalGrade. It is
 * NOT a TimedJob — it fires off the real GradeEntry.published event, exactly
 * like GradeRollupHandler (ADR-022).
 *
 * IMPORTANT: This handler ONLY creates the flag. It NEVER auto-acts against
 * the learner — the study-advisor's intervention (drafting a BsaWarning) is a
 * separate, human-initiated step. Human-in-the-loop throughout, mirroring the
 * AttendanceFlag rule.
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
 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\BsaProgressEvaluatorInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Creates a BsaProgressFlag when a learner's ectsEarned falls below their
 * BsaTrajectory's interimNormEcts once the interim-check window has opened.
 *
 * @implements IEventListener<Event>
 */
class BsaProgressFlagHandler implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const GRADE_ENTRY_SCHEMA = 'grade-entry';
	private const COURSE_SCHEMA = 'course';
	private const BSA_TRAJECTORY_SCHEMA = 'bsa-trajectory';
	private const BSA_PROGRESS_FLAG_SCHEMA = 'bsa-progress-flag';

	/**
	 * BsaProgressFlag lifecycle states that count as "still open" for
	 * idempotency purposes — a resolved flag does not block a fresh one.
	 *
	 * @var string[]
	 */
	private const OPEN_FLAG_STATES = ['open', 'in-handling', 'warned'];

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access.
	 * @param BsaProgressEvaluatorInterface $evaluator ectsEarned calculation engine.
	 * @param ITimeFactory $timeFactory NC time source (injectable "now" for tests).
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly BsaProgressEvaluatorInterface $evaluator,
		private readonly ITimeFactory $timeFactory,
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
	 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false || $this->isPublishedGradeEntry(event: $event) === false) {
			return;
		}

		$this->checkEntry(entry: $event->getObject()->jsonSerialize());

	}//end handle()

	/**
	 * Whether the transition publishes a learniq GradeEntry.
	 *
	 * @param ObjectTransitionedEvent $event The transition.
	 *
	 * @return bool
	 */
	private function isPublishedGradeEntry(ObjectTransitionedEvent $event): bool {
		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return false;
		}

		return $this->schemas->eventSchema(event: $event) === self::GRADE_ENTRY_SCHEMA && $event->getTo() === 'published';
	}//end isPublishedGradeEntry()

	/**
	 * Check the learner of a published GradeEntry against every Programme of its Course.
	 *
	 * @param array<string,mixed> $entry The GradeEntry.
	 *
	 * @return void
	 */
	private function checkEntry(array $entry): void {
		$learnerId = $entry['learnerId'] ?? '';
		$courseId = $entry['courseId'] ?? null;
		$tenantId = $entry['tenant_id'] ?? '';

		if ($learnerId === '' || $courseId === null) {
			// Cohort-only GradeEntries (no courseId) carry no Programme scope
			// to check trajectories against — nothing to do.
			return;
		}

		foreach ($this->resolveProgrammeIds(courseId: $courseId) as $programmeId) {
			$this->checkProgramme(programmeId: $programmeId, learnerId: $learnerId, tenantId: $tenantId);
		}
	}//end checkEntry()

	/**
	 * Resolve the Programme(s) a Course belongs to.
	 *
	 * The Course is resolved by id, which is already tenant-unique, so no
	 * tenant argument is needed to scope the lookup.
	 *
	 * @param string $courseId UUID of the Course.
	 *
	 * @return array<int, string>
	 */
	private function resolveProgrammeIds(string $courseId): array {
		$course = $this->objectService->find(
			id: $courseId,
			options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::COURSE_SCHEMA)
		);

		if ($course === null) {
			return [];
		}

		$courseData = $course->jsonSerialize();

		$programmeIds = $courseData['programmeIds'] ?? [];
		if (is_array($programmeIds) === false) {
			return [];
		}

		return array_values(array_filter($programmeIds, static fn ($id) => is_string($id) && $id !== ''));
	}//end resolveProgrammeIds()

	/**
	 * Check every active BsaTrajectory for a Programme against the learner's
	 * recomputed ectsEarned, creating a flag when at risk.
	 *
	 * @param string $programmeId Programme UUID.
	 * @param string $learnerId NC user ID of the learner.
	 * @param string $tenantId Tenant ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
	 */
	private function checkProgramme(string $programmeId, string $learnerId, string $tenantId): void {
		$trajectories = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::BSA_TRAJECTORY_SCHEMA,
					'programmeId' => $programmeId,
					'lifecycle' => 'active',
				],
			]
		);

		foreach ($trajectories as $trajectory) {
			if (is_array($trajectory) === false) {
				$trajectory = $trajectory->jsonSerialize();
			}

			$this->checkTrajectory(trajectory: $trajectory, learner: ['learnerId' => $learnerId, 'tenantId' => $tenantId]);
		}

	}//end checkProgramme()

	/**
	 * Evaluate a single BsaTrajectory for a learner and create a flag if at risk.
	 *
	 * @param array<string,mixed>                       $trajectory BsaTrajectory data.
	 * @param array{learnerId: string, tenantId: string} $learner    NC user ID of the learner and the tenant ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
	 */
	private function checkTrajectory(array $trajectory, array $learner): void {
		$now = $this->timeFactory->now();
		$facts = $this->checkableFacts(trajectory: $trajectory, now: $now);
		if ($facts === null) {
			return;
		}

		$learnerId = $learner['learnerId'];
		$ectsEarned = $this->evaluator->evaluate(programmeId: $facts['programmeId'], learnerId: $learnerId)['ectsEarned'];
		if ($ectsEarned >= $facts['ectsRequiredAtCheck']) {
			// Not at risk.
			return;
		}

		if ($this->hasOpenFlag(learnerId: $learnerId, bsaTrajectoryId: $facts['bsaTrajectoryId']) === true) {
			// Idempotency: do not duplicate an already-open flag for this
			// learner + trajectory.
			return;
		}

		$flag = [
			'learnerId' => $learnerId,
			'programmeId' => $facts['programmeId'],
			'bsaTrajectoryId' => $facts['bsaTrajectoryId'],
			'academicYear' => $facts['academicYear'],
			'ectsEarned' => $ectsEarned,
			'ectsRequiredAtCheck' => $facts['ectsRequiredAtCheck'],
			'flaggedAt' => $now->format(\DATE_ATOM),
			'lifecycle' => 'open',
			'tenant_id' => $learner['tenantId'],
		];
		$target = new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::BSA_PROGRESS_FLAG_SCHEMA);
		$this->objectService->saveObject(object: $flag, options: new ObjectSaveOptions(target: $target));

	}//end checkTrajectory()

	/**
	 * The flag facts of a trajectory that can be checked now, or null when it has
	 * no interim norm, its window has not opened, or it lacks a programme or id.
	 *
	 * @param array<string,mixed> $trajectory BsaTrajectory data.
	 * @param DateTimeImmutable   $now        The current moment.
	 *
	 * @return array{programmeId: mixed, bsaTrajectoryId: mixed, academicYear: mixed, ectsRequiredAtCheck: float}|null
	 *
	 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
	 */
	private function checkableFacts(array $trajectory, DateTimeImmutable $now): ?array {
		$interimNormEcts = $trajectory['interimNormEcts'] ?? null;
		if ($interimNormEcts === null || $this->windowHasOpened(trajectory: $trajectory, now: $now) === false) {
			// No interim pace threshold configured, no usable windowOpensAt,
			// or the interim-check window has not opened yet.
			return null;
		}

		$programmeId = $trajectory['programmeId'] ?? '';
		$bsaTrajectoryId = $trajectory['id'] ?? ($trajectory['uuid'] ?? '');
		if ($programmeId === '' || $bsaTrajectoryId === '') {
			return null;
		}

		return [
			'programmeId' => $programmeId,
			'bsaTrajectoryId' => $bsaTrajectoryId,
			'academicYear' => $trajectory['academicYear'] ?? '',
			'ectsRequiredAtCheck' => (float)$interimNormEcts,
		];
	}//end checkableFacts()

	/**
	 * Whether a trajectory's interim-check window has opened at the given moment.
	 *
	 * A missing, empty, or unparsable `windowOpensAt` counts as "not opened" —
	 * the handler never flags a learner off a date it cannot read.
	 *
	 * @param array<string,mixed> $trajectory BsaTrajectory data.
	 * @param DateTimeImmutable $now The current moment.
	 *
	 * @return bool True when the window has opened and the check may proceed.
	 *
	 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
	 */
	private function windowHasOpened(array $trajectory, DateTimeImmutable $now): bool {
		$windowOpensAt = $trajectory['windowOpensAt'] ?? null;
		if (is_string($windowOpensAt) === false || $windowOpensAt === '') {
			return false;
		}

		try {
			$windowOpensAtDate = new DateTimeImmutable($windowOpensAt);
		} catch (\Exception) {
			return false;
		}

		return $now >= $windowOpensAtDate;
	}//end windowHasOpened()

	/**
	 * Check whether a still-open BsaProgressFlag already exists for this
	 * learner + trajectory.
	 *
	 * @param string $learnerId NC user ID of the learner.
	 * @param string $bsaTrajectoryId UUID of the BsaTrajectory.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
	 */
	private function hasOpenFlag(string $learnerId, string $bsaTrajectoryId): bool {
		foreach (self::OPEN_FLAG_STATES as $state) {
			$existing = $this->objectService->findAll(
				[
					'filters' => [
						'register' => self::LEARNIQ_REGISTER,
						'schema' => self::BSA_PROGRESS_FLAG_SCHEMA,
						'learnerId' => $learnerId,
						'bsaTrajectoryId' => $bsaTrajectoryId,
						'lifecycle' => $state,
					],
					'limit' => 1,
				]
			);

			if (empty($existing) === false) {
				return true;
			}
		}

		return false;
	}//end hasOpenFlag()
}//end class
