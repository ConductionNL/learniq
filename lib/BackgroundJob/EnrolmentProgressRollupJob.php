<?php

/**
 * Deferred Enrolment.progressPercent roll-up.
 *
 * @category BackgroundJob
 * @package  OCA\Learniq\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-enrolment-carries-a-declared-lesson-progress-roll-up
 */

declare(strict_types=1);

namespace OCA\Learniq\BackgroundJob;

use OCA\Learniq\Kernel\Contracts\EnrolmentProgressEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;

/**
 * Recomputes `Enrolment.progressPercent` out of band.
 *
 * WHY THIS EXISTS. `EnrolmentProgressRollupHandler` used to do this work
 * INSIDE the write that triggered it: creating a LessonCompletion ran a read
 * for the active Enrolment, an evaluation over the learner's lessons, and a
 * second `saveObject()` — all before the original write returned. ADR-078
 * makes post-`*ed` work async by default for exactly this shape, and gate-61
 * refuses it without either a deferral or a reasoned inline exception.
 *
 * A roll-up is the clearest case for deferring: nothing reads
 * `progressPercent` back in the same request, so the only thing the inline
 * version bought was a slower LessonCompletion write.
 *
 * DEDUPED PER learner+course. Ten lesson completions for one learner in one
 * request coalesce into ONE roll-up, because the roll-up recomputes from
 * scratch and running it ten times produces the same number nine times over.
 *
 * @psalm-suppress UnusedClass Enqueued by ListenerDeferralService at request
 *  shutdown, never constructed by name — psalm reads PHP and sees no caller.
 */
class EnrolmentProgressRollupJob extends ForwardedJob {

	/**
	 * The register these objects live in.
	 *
	 * @var string
	 */
	private const LEARNIQ_REGISTER = 'learniq';

	/**
	 * The schema the roll-up writes to.
	 *
	 * @var string
	 */
	private const ENROLMENT_SCHEMA = 'enrolment';

	/**
	 * @param ActorForwarding $forwarding Clock, session, user manager and tenant context.
	 * @param LoggerInterface            $logger        Logger; the base declares it protected.
	 * @param ObjectService              $objectService OR object access.
	 * @param EnrolmentProgressEvaluatorInterface $evaluator     progressPercent calculation engine.
	 */
	public function __construct(
		ActorForwarding $forwarding,
		LoggerInterface $logger,
		private readonly ObjectService $objectService,
		private readonly EnrolmentProgressEvaluatorInterface $evaluator,
	) {
		parent::__construct(forwarding: $forwarding, logger: $logger);
	}//end __construct()

	/**
	 * Recompute the roll-up for each deferred learner+course pair.
	 *
	 * One entry's failure must not lose the rest of the chunk, so each is
	 * wrapped: the alternative is a single missing Enrolment discarding every
	 * other roll-up buffered in the same request.
	 *
	 * @param DeferredListenerContext $context The buffered entries.
	 *
	 * @return void
	 *
	 * The write is the system's (see the comment at the save): the learner
	 * who triggers the roll-up may read their Enrolment but not update it.
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-enrolment-carries-a-declared-lesson-progress-roll-up
	 */
	#[\Override]
	protected function runDeferred(DeferredListenerContext $context): void {
		foreach ($context->getEntries() as $entry) {
			$learnerId = (string)($entry['learnerId'] ?? '');
			$courseId = (string)($entry['courseId'] ?? '');
			if ($learnerId === '' || $courseId === '') {
				continue;
			}

			try {
				$this->rollUp(learnerId: $learnerId, courseId: $courseId, enrolmentId: (string)($entry['enrolmentId'] ?? ''));
			} catch (\Throwable $e) {
				$logContext = ['file' => __FILE__, 'line' => __LINE__, 'learnerId' => $learnerId, 'courseId' => $courseId, 'error' => $e->getMessage()];
				$this->logger->warning(message: '[EnrolmentProgressRollupJob] Roll-up failed for entry', context: $logContext);
			}
		}

	}//end runDeferred()

	/**
	 * Recompute one learner's progressPercent onto their Enrolment of the course.
	 *
	 * @param string $learnerId   The learner.
	 * @param string $courseId    The course.
	 * @param string $enrolmentId The Enrolment the completion names, or ''.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-enrolment-carries-a-declared-lesson-progress-roll-up
	 */
	private function rollUp(string $learnerId, string $courseId, string $enrolmentId): void {
		$enrolment = $this->resolveEnrolment(learnerId: $learnerId, courseId: $courseId, enrolmentId: $enrolmentId);
		if ($enrolment === null) {
			// No Enrolment for this learner+course — nothing to
			// recompute onto. Skipped without error, as before.
			return;
		}

		// Handing the evaluator the enrolment scopes the count to its
		// own completions, so a retake starts at zero (learniq#945).
		$result = $this->evaluator->evaluate(learnerId: $learnerId, courseId: $courseId, enrolment: $enrolment);

		// Written as the system: the job runs as the learner whose
		// completion triggered it, and a learner may not update an
		// Enrolment (no learner write rule, decided 30 Nov 2026). Only
		// the server-computed progressPercent changes; the Enrolment
		// itself was resolved with the learner's own rights above.
		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::ENROLMENT_SCHEMA));
		$updated = array_merge($enrolment, ['progressPercent' => $result['progressPercent']]);
		$this->objectService->saveObject(object: $updated, options: $options, _rbac: false, _multitenancy: false);

	}//end rollUp()

	/**
	 * The Enrolment to roll up onto: the one the completion names, otherwise
	 * the learner's active Enrolment on the course.
	 *
	 * @param string $learnerId   The learner.
	 * @param string $courseId    The course.
	 * @param string $enrolmentId The completion's enrolmentId, or ''.
	 *
	 * @return array<string, mixed>|null The enrolment, or null.
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-a-lesson-completion-belongs-to-one-enrolment
	 */
	private function resolveEnrolment(string $learnerId, string $courseId, string $enrolmentId): ?array {
		if ($enrolmentId !== '') {
			try {
				$named = $this->objectService->find(
					id: $enrolmentId,
					options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::ENROLMENT_SCHEMA)
				);
			} catch (\Throwable $e) {
				$named = null;
			}

			if ($named !== null) {
				return $named->jsonSerialize();
			}
		}

		return $this->findActiveEnrolment(learnerId: $learnerId, courseId: $courseId);
	}//end resolveEnrolment()

	/**
	 * The learner's active Enrolment on a course, or null.
	 *
	 * @param string $learnerId The learner.
	 * @param string $courseId  The course.
	 *
	 * @return array<string, mixed>|null The enrolment, or null when none is active.
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-enrolment-carries-a-declared-lesson-progress-roll-up
	 */
	private function findActiveEnrolment(string $learnerId, string $courseId): ?array {
		$results = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::ENROLMENT_SCHEMA,
					'learnerId' => $learnerId,
					'courseId' => $courseId,
					'lifecycle' => 'active',
				],
				'limit' => 1,
			]
		);

		if (empty($results) === true) {
			return null;
		}

		$enrolment = $results[0];
		if (is_array($enrolment) === false) {
			$enrolment = $enrolment->jsonSerialize();
		}

		return $enrolment;

	}//end findActiveEnrolment()
}//end class
