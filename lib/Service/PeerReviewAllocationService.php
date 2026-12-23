<?php

/**
 * Learniq Peer Review Allocation Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Batch-matching engine that allocates `PeerReview` rows for an Assignment's
 * Submissions. Draws its reviewer pool from the Assignment's own submitters
 * (mutual peer review among people who actually did the work, not the whole
 * cohort roster), excludes every learner listed in a Submission's own
 * `learnerIds` from reviewing that Submission (covers group submissions — no
 * group member reviews their own group's work), and supports `round-robin`
 * (deterministic cyclic assignment), `random` (shuffled assignment, same
 * exclusion rule), and `manual` (a no-op — the teacher creates `PeerReview`
 * rows by hand through the ordinary manifest create form).
 *
 * Reads and writes as the system (`_rbac: false`): its one caller,
 * PeerReviewController::allocate(), has already checked that the caller is an
 * admin or a teacher of the Assignment's cohort, and PeerReview create is not
 * open to that teacher's `instructors` group (peer-review-allocation-trigger).
 * Only handed-in Submissions (submitted, late, returned) are reviewed or
 * supply reviewers.
 *
 * Idempotent: re-running allocate() only tops up Submissions short of
 * `peerReviewersPerSubmission` reviewers and never duplicates an existing
 * (reviewer, submission) pair.
 *
 * ADR-031 legitimate exception: batch-matching problem over a *set* of objects
 * that OR's per-object calculation/aggregation engine cannot express — the
 * same rationale GradeFormulaEvaluator/BsaProgressEvaluator already establish
 * for "cross-object logic JSON-logic can't express." Invoked (admin-only, or
 * a caller holding write access to the Assignment's Course/Cohort) by
 * PeerReviewController::allocate().
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/assignments/spec.md#requirement-reviewer-allocation-runs-as-a-dedicated-service-supporting-round-robin-random-and-manual-strategies
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\PeerReviewAllocationServiceInterface;
use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * Allocates PeerReview rows for an Assignment's Submissions.
 *
 * @spec openspec/specs/assignments/spec.md#requirement-reviewer-allocation-runs-as-a-dedicated-service-supporting-round-robin-random-and-manual-strategies
 * @spec openspec/specs/assignments/spec.md#requirement-allocation-reads-and-writes-as-the-system-after-the-controllers-check
 */
class PeerReviewAllocationService implements PeerReviewAllocationServiceInterface {

	private const LEARNIQ_REGISTER = 'learniq';
	private const ASSIGNMENT_SCHEMA = 'assignment';
	private const SUBMISSION_SCHEMA = 'submission';
	private const PEER_REVIEW_SCHEMA = 'peer-review';

	/**
	 * Submission lifecycles that count as handed-in work: only these are
	 * reviewed, and only their learners review. A draft is not handed in.
	 */
	private const HANDED_IN_STATES = ['submitted', 'late', 'returned'];

	/**
	 * Explicit read limits instead of OpenRegister's default page.
	 */
	private const SUBMISSION_LIMIT = 1000;
	private const REVIEW_LIMIT = 5000;

	private const DEFAULT_STRATEGY = 'round-robin';
	private const DEFAULT_REVIEWERS = 2;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object query/persistence.
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Allocate PeerReview rows for every Submission of an Assignment.
	 *
	 * @param string $assignmentId UUID of the Assignment to allocate reviewers for.
	 *
	 * @return array{strategy: string, submissionsProcessed: int, createdCount: int}
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-round-robin-allocates-the-configured-reviewer-count-while-excluding-self
	 * @spec openspec/specs/assignments/spec.md#scenario-manual-strategy-performs-no-automatic-allocation
	 * @spec openspec/specs/assignments/spec.md#scenario-re-running-allocation-is-idempotent
	 */
	#[\Override]
	public function allocate(string $assignmentId): array {
		$assignment = $this->fetchObject(id: $assignmentId, schema: self::ASSIGNMENT_SCHEMA);
		if ($assignment === null) {
			$this->logger->warning(
				'[PeerReviewAllocationService] Assignment {id} not found — nothing to allocate.',
				['id' => $assignmentId]
			);
			return $this->result(strategy: self::DEFAULT_STRATEGY, submissionsProcessed: 0, createdCount: 0);
		}

		return $this->allocateFor(assignment: $assignment, assignmentId: $assignmentId);
	}//end allocate()

	/**
	 * Allocate reviewers for a found assignment by its strategy.
	 *
	 * @param array<string,mixed> $assignment   The assignment.
	 * @param string              $assignmentId Its id.
	 *
	 * @return array{strategy: string, submissionsProcessed: int, createdCount: int}
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-round-robin-allocates-the-configured-reviewer-count-while-excluding-self
	 * @spec openspec/specs/assignments/spec.md#scenario-manual-strategy-performs-no-automatic-allocation
	 * @spec openspec/specs/assignments/spec.md#scenario-re-running-allocation-is-idempotent
	 */
	private function allocateFor(array $assignment, string $assignmentId): array {
		$strategy = $this->resolveStrategy(assignment: $assignment);
		if ($strategy === 'manual') {
			// No-op — the teacher creates PeerReview rows by hand.
			return $this->result(strategy: $strategy, submissionsProcessed: 0, createdCount: 0);
		}

		$submissions = $this->fetchOrderedSubmissions(assignmentId: $assignmentId);
		if (empty($submissions) === true) {
			return $this->result(strategy: $strategy, submissionsProcessed: 0, createdCount: 0);
		}

		$pool = $this->buildReviewerPool(submissions: $submissions);
		if ($strategy === 'random') {
			shuffle($pool);
		}

		if (empty($pool) === true) {
			return $this->result(strategy: $strategy, submissionsProcessed: count($submissions), createdCount: 0);
		}

		$createdCount = $this->allocateAcrossSubmissions(
			submissions: $submissions,
			rotation: new PeerReviewRotation(
				assignmentId: $assignmentId,
				pool: $pool,
				reviewersPerSub: $this->resolveReviewersPerSub(assignment: $assignment)
			)
		);

		return $this->result(strategy: $strategy, submissionsProcessed: count($submissions), createdCount: $createdCount);
	}//end allocateFor()

	/**
	 * Walk every Submission in order, topping up short-of-quota reviewer counts.
	 * The reviewer-pool cursor is shared and advances across submissions
	 * (round-robin cycling), never resetting per submission.
	 *
	 * @param array<int,array<string,mixed>> $submissions Ordered Submissions.
	 * @param PeerReviewRotation             $rotation    The pool, quota and shared cursor.
	 *
	 * @return int Total PeerReview rows created.
	 */
	private function allocateAcrossSubmissions(array $submissions, PeerReviewRotation $rotation): int {
		$existingBySubmission = $this->indexExistingBySubmission(
			existingReviews: $this->fetchExistingReviews(assignmentId: $rotation->assignmentId)
		);

		$createdCount = 0;

		foreach ($submissions as $submission) {
			$submissionId = (string)$submission['id'];
			$alreadyAssigned = $existingBySubmission[$submissionId] ?? [];
			$needed = $rotation->reviewersPerSub - count($alreadyAssigned);
			if ($needed <= 0) {
				continue;
			}

			$excluded = array_merge(
				$this->normalizeLearnerIds(submission: $submission),
				$alreadyAssigned
			);

			$createdCount += $this->assignReviewersToSubmission(
				need: new PeerReviewNeed(submission: $submission, submissionId: $submissionId, needed: $needed, excluded: $excluded),
				rotation: $rotation
			);
		}//end foreach

		return $createdCount;
	}//end allocateAcrossSubmissions()

	/**
	 * Assign up to the needed reviewers to one Submission, cycling through the
	 * pool from the rotation's cursor (advanced in place), skipping excluded and
	 * already-picked-this-round candidates.
	 *
	 * @param PeerReviewNeed     $need     The Submission, its shortfall and its excluded reviewers.
	 * @param PeerReviewRotation $rotation The pool and shared cursor.
	 *
	 * @return int PeerReview rows created.
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-round-robin-allocates-the-configured-reviewer-count-while-excluding-self
	 */
	private function assignReviewersToSubmission(PeerReviewNeed $need, PeerReviewRotation $rotation): int {
		$poolSize = count($rotation->pool);
		$maxAttempts = $poolSize * 2;
		$assignedIds = [];
		$assignedCount = 0;
		$attempts = 0;

		while ($assignedCount < $need->needed && $attempts < $maxAttempts) {
			$candidate = $rotation->pool[$rotation->cursor % $poolSize];
			$rotation->cursor++;
			$attempts++;

			$isExcluded = in_array($candidate, $need->excluded, true) === true;
			$isDuplicate = in_array($candidate, $assignedIds, true) === true;
			if ($isExcluded === true || $isDuplicate === true) {
				continue;
			}

			$assignedIds[] = $candidate;
			$assignedCount++;

			$this->objectService->saveObject(
				object: [
					'assignmentId' => $rotation->assignmentId,
					'submissionId' => $need->submissionId,
					'reviewerId' => $candidate,
					'rubricScores' => [],
					'lifecycle' => 'assigned',
					'tenant_id' => $need->submission['tenant_id'] ?? '',
				],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::PEER_REVIEW_SCHEMA)),
				_rbac: false
			);
		}//end while

		return $assignedCount;
	}//end assignReviewersToSubmission()

	/**
	 * Resolve the Assignment's allocation strategy, defaulting to round-robin.
	 *
	 * @param array<string,mixed> $assignment The Assignment data array.
	 *
	 * @return string
	 */
	private function resolveStrategy(array $assignment): string {
		$strategy = $assignment['peerReviewAllocationStrategy'] ?? self::DEFAULT_STRATEGY;
		if (is_string($strategy) === false || $strategy === '') {
			return self::DEFAULT_STRATEGY;
		}

		return $strategy;
	}//end resolveStrategy()

	/**
	 * Resolve the Assignment's reviewers-per-submission target, defaulting to 2.
	 *
	 * @param array<string,mixed> $assignment The Assignment data array.
	 *
	 * @return int
	 */
	private function resolveReviewersPerSub(array $assignment): int {
		$count = (int)($assignment['peerReviewersPerSubmission'] ?? self::DEFAULT_REVIEWERS);
		if ($count < 1) {
			return self::DEFAULT_REVIEWERS;
		}

		return $count;
	}//end resolveReviewersPerSub()

	/**
	 * Build the allocate() return shape.
	 *
	 * @param string $strategy Strategy applied.
	 * @param int $submissionsProcessed Number of Submissions considered.
	 * @param int $createdCount Number of PeerReview rows created.
	 *
	 * @return array{strategy: string, submissionsProcessed: int, createdCount: int}
	 */
	private function result(string $strategy, int $submissionsProcessed, int $createdCount): array {
		return [
			'strategy' => $strategy,
			'submissionsProcessed' => $submissionsProcessed,
			'createdCount' => $createdCount,
		];
	}//end result()

	/**
	 * Fetch every Submission for the Assignment, ordered by submittedAt then id
	 * for deterministic round-robin cycling.
	 *
	 * @param string $assignmentId UUID of the Assignment.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-reviewer-allocation-runs-as-a-dedicated-service-supporting-round-robin-random-and-manual-strategies
	 * @spec openspec/specs/assignments/spec.md#requirement-allocation-reads-and-writes-as-the-system-after-the-controllers-check
	 */
	private function fetchOrderedSubmissions(string $assignmentId): array {
		$results = $this->objectService->findAll(
			config: [
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::SUBMISSION_SCHEMA,
					'assignmentId' => $assignmentId,
				],
				'limit' => self::SUBMISSION_LIMIT,
			],
			_rbac: false
		);

		$submissions = [];
		foreach ($results as $result) {
			$submission = $this->toArray(value: $result);
			// A handed-in submission without an id can carry no review, so it neither counts nor lends reviewers.
			if (in_array(($submission['lifecycle'] ?? null), self::HANDED_IN_STATES, true) === true
				&& (string)($submission['id'] ?? '') !== ''
			) {
				$submissions[] = $submission;
			}
		}

		usort($submissions, static fn (array $a, array $b): int => self::compareSubmissions(a: $a, b: $b));

		return $submissions;
	}//end fetchOrderedSubmissions()

	/**
	 * Order two submissions by submittedAt, then by id.
	 *
	 * @param array<string,mixed> $a One submission.
	 * @param array<string,mixed> $b The other submission.
	 *
	 * @return int Negative, zero or positive, as strcmp.
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-reviewer-allocation-runs-as-a-dedicated-service-supporting-round-robin-random-and-manual-strategies
	 */
	private static function compareSubmissions(array $a, array $b): int {
		$aSubmittedAt = (string)($a['submittedAt'] ?? '');
		$bSubmittedAt = (string)($b['submittedAt'] ?? '');
		if ($aSubmittedAt !== $bSubmittedAt) {
			return strcmp($aSubmittedAt, $bSubmittedAt);
		}

		return strcmp((string)($a['id'] ?? ''), (string)($b['id'] ?? ''));
	}//end compareSubmissions()

	/**
	 * Build the reviewer pool: the union of every Submission's learnerIds,
	 * de-duplicated and sorted for deterministic cycling.
	 *
	 * @param array<int,array<string,mixed>> $submissions Ordered Submissions.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-reviewer-allocation-runs-as-a-dedicated-service-supporting-round-robin-random-and-manual-strategies
	 */
	private function buildReviewerPool(array $submissions): array {
		$pool = [];
		foreach ($submissions as $submission) {
			foreach ($this->normalizeLearnerIds(submission: $submission) as $learnerId) {
				if (in_array($learnerId, $pool, true) === false) {
					$pool[] = $learnerId;
				}
			}
		}

		sort($pool);

		return $pool;
	}//end buildReviewerPool()

	/**
	 * Normalize a Submission's learnerIds into a clean string array.
	 *
	 * @param array<string,mixed> $submission The Submission data array.
	 *
	 * @return array<int,string>
	 */
	private function normalizeLearnerIds(array $submission): array {
		$learnerIds = $submission['learnerIds'] ?? [];
		if (is_array($learnerIds) === false) {
			return [];
		}

		$normalized = [];
		foreach ($learnerIds as $learnerId) {
			if (is_string($learnerId) === true && $learnerId !== '') {
				$normalized[] = $learnerId;
			}
		}

		return $normalized;
	}//end normalizeLearnerIds()

	/**
	 * Fetch every existing PeerReview for the Assignment (any lifecycle state —
	 * there is no `cancelled` state, so `assigned`/`submitted`/`released` all
	 * count toward the per-Submission quota and must never be duplicated).
	 *
	 * @param string $assignmentId UUID of the Assignment.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-re-running-allocation-is-idempotent
	 */
	private function fetchExistingReviews(string $assignmentId): array {
		$filters = ['register' => self::LEARNIQ_REGISTER, 'schema' => self::PEER_REVIEW_SCHEMA, 'assignmentId' => $assignmentId];
		$results = $this->objectService->findAll(config: ['filters' => $filters, 'limit' => self::REVIEW_LIMIT], _rbac: false);

		$reviews = [];
		foreach ($results as $result) {
			$reviews[] = $this->toArray(value: $result);
		}

		return $reviews;
	}//end fetchExistingReviews()

	/**
	 * Index existing PeerReviews by submissionId -> list of reviewerId already
	 * assigned to that submission.
	 *
	 * @param array<int,array<string,mixed>> $existingReviews Every existing PeerReview for the Assignment.
	 *
	 * @return array<string,array<int,string>>
	 */
	private function indexExistingBySubmission(array $existingReviews): array {
		$index = [];
		foreach ($existingReviews as $review) {
			$submissionId = (string)($review['submissionId'] ?? '');
			$reviewerId = (string)($review['reviewerId'] ?? '');
			if ($submissionId === '' || $reviewerId === '') {
				continue;
			}

			$index[$submissionId][] = $reviewerId;
		}

		return $index;
	}//end indexExistingBySubmission()

	/**
	 * Fetch an object by id/schema, normalising to an array whether OR returns an
	 * array or an object exposing jsonSerialize().
	 *
	 * @param string $id UUID of the object.
	 * @param string $schema Schema slug.
	 *
	 * @return array<string,mixed>|null Null when no such object exists.
	 */
	private function fetchObject(string $id, string $schema): ?array {
		try {
			$obj = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: $schema));
		} catch (DoesNotExistException) {
			$obj = null;
		}

		if ($obj === null) {
			return null;
		}

		return $this->toArray(value: $obj);
	}//end fetchObject()

	/**
	 * Normalise a value that may be an array or an object exposing jsonSerialize()
	 * into a plain array.
	 *
	 * @param mixed $value The value to normalise.
	 *
	 * @return array<string,mixed>
	 */
	private function toArray(mixed $value): array {
		return (new SerialisedRow())->asArray(object: $value);
	}//end toArray()
}//end class
