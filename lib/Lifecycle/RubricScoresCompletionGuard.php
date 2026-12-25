<?php

/**
 * Learniq Rubric Scores Completion Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shared lifecycle guard for PeerReview's `submit` (assigned -> submitted) and
 * SelfAssessment's `submit` (draft -> submitted) transitions. Blocks the transition
 * unless `rubricScores` covers every `criterionId` declared on the linked
 * Assignment's Rubric. For SelfAssessment, additionally blocks the transition
 * unless `learnerId` is one of the linked Submission's own `learnerIds` — a
 * self-assessment can only ever be authored by a participant in the work it
 * assesses.
 *
 * One shared class rather than two near-duplicates: PeerReview.submit and
 * SelfAssessment.submit need the identical rubric-coverage check (design.md
 * "Rejected Alternatives" — two near-duplicate completion guards). The two
 * schemas are distinguished structurally: SelfAssessment rows carry a
 * `learnerId` field PeerReview rows never carry (PeerReview instead carries
 * `reviewerId`) — the additional Submission-membership check only runs when
 * `learnerId` is present on the transitioning object.
 *
 * Legitimate PHP per ADR-031: "Lifecycle guard — business rule that must run before
 * a state transition and cannot be expressed as a schema declaration"; JSON Schema
 * alone cannot express "every criterionId in a cross-object Rubric is present in
 * this array" nor "this scalar field is a member of another object's array field".
 *
 * @category Lifecycle
 * @package  OCA\Learniq\Lifecycle
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/assignments/spec.md#scenario-submit-is-blocked-when-rubric-coverage-is-incomplete
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;

/**
 * Guards PeerReview.submit and SelfAssessment.submit.
 *
 * @spec openspec/specs/assignments/spec.md#requirement-peerreview-captures-one-reviewers-rubric-based-assessment-with-its-own-lifecycle
 * @spec openspec/specs/assignments/spec.md#requirement-self-assessment-lets-a-learner-score-their-own-submission-against-the-assignments-rubric
 */
class RubricScoresCompletionGuard implements LifecycleTransitionGuardInterface {
	use DecidesOnStoredOwnership;

	/**
	 * The fields that say whose object this is; read from the stored object, not the payload.
	 *
	 * @return array<int, string>
	 */
	#[\Override]
	protected function storedOwnershipFields(): array {
		return ['reviewerId', 'learnerId', 'assignmentId', 'submissionId'];
	}//end storedOwnershipFields()

	private const LEARNIQ_REGISTER = 'learniq';
	private const ASSIGNMENT_SCHEMA = 'assignment';
	private const RUBRIC_SCHEMA = 'rubric';
	private const SUBMISSION_SCHEMA = 'submission';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access service.
	 * @param LoggerInterface $logger PSR logger.
	 * @param LearnerCaller $learnerCaller Decides whether the caller is the person named on the row.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
		private readonly LearnerCaller $learnerCaller,
	) {
	}//end __construct()

	/**
	 * OpenRegister lifecycle guard entry-point for `submit`.
	 *
	 * Only the person the row names submits it: the reviewer on a PeerReview,
	 * the learner on a SelfAssessment (administrators and system calls are not
	 * refused). A SelfAssessment may be created by any signed-in user, so this
	 * is where one made in someone else's name is stopped.
	 *
	 * @param array<string,mixed> $object The PeerReview/SelfAssessment as it would be saved.
	 * @param string $action The transition, `submit`.
	 * @param string $userId The caller, or '' without a session.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/nextcloud-app/spec.md#requirement-a-learner-runs-the-transitions-on-their-own-rows
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		$named = ($object['reviewerId'] ?? null);
		if (array_key_exists('learnerId', $object) === true) {
			$named = $object['learnerId'];
		}

		if ($this->learnerCaller->isNamed(userId: $userId, named: $named) === false) {
			return GuardResult::deny(sprintf('Only the person this assessment belongs to can %s it.', $action));
		}

		if ($this->allows(object: $object) === false) {
			return GuardResult::deny('Score every rubric criterion before submitting.');
		}

		return GuardResult::allow();
	}//end check()

	/**
	 * Allow the `submit` transition unless rubric coverage is incomplete (or, for a
	 * SelfAssessment, `learnerId` is not a member of the linked Submission's
	 * `learnerIds`).
	 *
	 * @param array<string,mixed> $object The PeerReview/SelfAssessment data array.
	 *
	 * @return bool True if the transition is allowed; false blocks it.
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-submit-is-blocked-when-rubric-coverage-is-incomplete
	 */
	private function allows(array $object): bool {
		$assignmentId = $this->requiredAssignmentId(object: $object);
		if ($assignmentId === null) {
			return false;
		}

		if ($this->coversRubric(object: $object, assignmentId: $assignmentId) === false) {
			return false;
		}

		// SelfAssessment rows carry a `learnerId`; PeerReview rows never do (they
		// carry `reviewerId` instead) — the discriminator is structural, per this
		// class's docblock.
		if (array_key_exists('learnerId', $object) === true) {
			return $this->selfAssessmentAllowed(object: $object);
		}

		return true;
	}//end allows()

	/**
	 * The row's assignmentId, or null (logged, fail closed) when it has none.
	 *
	 * @param array<string,mixed> $object The PeerReview/SelfAssessment data array.
	 *
	 * @return string|null The assignment UUID, or null to deny.
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-submit-is-blocked-when-rubric-coverage-is-incomplete
	 */
	private function requiredAssignmentId(array $object): ?string {
		$assignmentId = $object['assignmentId'] ?? null;
		if ($this->isId(value: $assignmentId) === false) {
			$this->logger->info(
				'[RubricScoresCompletionGuard] {id} has no assignmentId — denying submit (fail closed).',
				['id' => $this->objectIdOf(object: $object)]
			);
			return null;
		}

		return $assignmentId;
	}//end requiredAssignmentId()

	/**
	 * Whether the row scores every criterion of its assignment's rubric; logs when not.
	 *
	 * @param array<string,mixed> $object       The PeerReview/SelfAssessment data array.
	 * @param string              $assignmentId UUID of the Assignment.
	 *
	 * @return bool True when the coverage is complete.
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-submit-is-blocked-when-rubric-coverage-is-incomplete
	 */
	private function coversRubric(array $object, string $assignmentId): bool {
		$rubricScores = $object['rubricScores'] ?? [];
		$criterionIds = $this->fetchRequiredCriterionIds(assignmentId: $assignmentId);

		if ($this->coversAllCriteria(rubricScores: $rubricScores, requiredCriterionIds: $criterionIds) === false) {
			$this->logger->info(
				'[RubricScoresCompletionGuard] {id} rubricScores does not cover every criterionId of the linked Rubric — blocking submit.',
				['id' => $this->objectIdOf(object: $object)]
			);
			return false;
		}

		return true;
	}//end coversRubric()

	/**
	 * Whether a SelfAssessment's learner is on its Submission; logs when not.
	 *
	 * @param array<string,mixed> $object The SelfAssessment data array.
	 *
	 * @return bool True when the learner is on the linked Submission.
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-self-assessment-lets-a-learner-score-their-own-submission-against-the-assignments-rubric
	 */
	private function selfAssessmentAllowed(array $object): bool {
		if ($this->isLearnerOnSubmission(object: $object) === false) {
			$this->logger->info(
				'[RubricScoresCompletionGuard] {id} learnerId is not a member of the linked Submission.learnerIds — blocking submit.',
				['id' => $this->objectIdOf(object: $object)]
			);
			return false;
		}

		return true;
	}//end selfAssessmentAllowed()

	/**
	 * The id the log lines name the row by.
	 *
	 * @param array<string,mixed> $object The PeerReview/SelfAssessment data array.
	 *
	 * @return mixed The id, the uuid, or ''.
	 */
	private function objectIdOf(array $object) {
		return $object['id'] ?? ($object['uuid'] ?? '');
	}//end objectIdOf()

	/**
	 * Resolve the set of criterionId values the linked Assignment's Rubric declares.
	 *
	 * @param string $assignmentId UUID of the Assignment.
	 *
	 * @return array<int,string> Required criterionIds. Empty when the Assignment has
	 *                           no rubricId or the Rubric cannot be resolved — an
	 *                           empty requirement set is trivially satisfied by any
	 *                           rubricScores array, including an empty one.
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-submit-is-blocked-when-rubric-coverage-is-incomplete
	 */
	private function fetchRequiredCriterionIds(string $assignmentId): array {
		$assignment = $this->fetchObject(id: $assignmentId, schema: self::ASSIGNMENT_SCHEMA);
		if ($assignment === null) {
			return [];
		}

		$rubricId = $assignment['rubricId'] ?? null;
		if ($this->isId(value: $rubricId) === false) {
			return [];
		}

		$rubric = $this->fetchObject(id: $rubricId, schema: self::RUBRIC_SCHEMA);
		if ($rubric === null) {
			return [];
		}

		return $this->criterionIdsIn(rows: ($rubric['criteria'] ?? []));
	}//end fetchRequiredCriterionIds()

	/**
	 * The criterionId of every row that carries one, as strings, in order.
	 *
	 * @param iterable<mixed>|mixed $rows Rubric criteria or rubricScores.
	 *
	 * @return array<int,string> The criterionIds.
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-submit-is-blocked-when-rubric-coverage-is-incomplete
	 */
	private function criterionIdsIn($rows): array {
		$criterionIds = [];
		foreach ($rows as $row) {
			if (is_array($row) === true && isset($row['criterionId']) === true) {
				$criterionIds[] = (string)$row['criterionId'];
			}
		}

		return $criterionIds;
	}//end criterionIdsIn()

	/**
	 * Check that rubricScores covers every required criterionId.
	 *
	 * @param array<int,mixed> $rubricScores The transitioning object's rubricScores array.
	 * @param array<int,string> $requiredCriterionIds Every criterionId the linked Rubric declares.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/assignments/spec.md#scenario-submit-is-blocked-when-rubric-coverage-is-incomplete
	 */
	private function coversAllCriteria(array $rubricScores, array $requiredCriterionIds): bool {
		if (empty($requiredCriterionIds) === true) {
			return true;
		}

		$scoredCriterionIds = $this->criterionIdsIn(rows: $rubricScores);
		foreach ($requiredCriterionIds as $criterionId) {
			if (in_array($criterionId, $scoredCriterionIds, true) === false) {
				return false;
			}
		}

		return true;
	}//end coversAllCriteria()

	/**
	 * Check that a SelfAssessment's `learnerId` is a member of the linked
	 * Submission's `learnerIds`.
	 *
	 * @param array<string,mixed> $object The SelfAssessment data array.
	 *
	 * @return bool True when learnerId is a member (or submissionId/learnerId is
	 *              missing and there is nothing to check against — fails closed
	 *              instead: an unresolvable Submission denies the transition).
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-self-assessment-lets-a-learner-score-their-own-submission-against-the-assignments-rubric
	 */
	private function isLearnerOnSubmission(array $object): bool {
		$submissionId = $object['submissionId'] ?? null;
		$learnerId = $object['learnerId'] ?? null;

		if ($this->isId(value: $submissionId) === false || $this->isId(value: $learnerId) === false) {
			return false;
		}

		return $this->submissionLists(submissionId: $submissionId, learnerId: $learnerId);
	}//end isLearnerOnSubmission()

	/**
	 * Whether the Submission lists the learner; an unresolvable one does not.
	 *
	 * @param string $submissionId UUID of the Submission.
	 * @param string $learnerId    The learner.
	 *
	 * @return bool True when the learner is a member of its learnerIds.
	 *
	 * @spec openspec/specs/assignments/spec.md#requirement-self-assessment-lets-a-learner-score-their-own-submission-against-the-assignments-rubric
	 */
	private function submissionLists(string $submissionId, string $learnerId): bool {
		$submission = $this->fetchObject(id: $submissionId, schema: self::SUBMISSION_SCHEMA);
		if ($submission === null) {
			return false;
		}

		$learnerIds = $submission['learnerIds'] ?? [];
		if (is_array($learnerIds) === false) {
			return false;
		}

		return in_array($learnerId, $learnerIds, true) === true;
	}//end submissionLists()

	/**
	 * Whether a value is a usable id: a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty string.
	 */
	private function isId($value): bool {
		return is_string($value) === true && $value !== '';
	}//end isId()

	/**
	 * Fetch an object by id/schema, normalising to an array whether OR returns an
	 * array or an object exposing jsonSerialize().
	 *
	 * @param string $id UUID of the object.
	 * @param string $schema Schema slug.
	 *
	 * @return array<string,mixed>|null
	 */
	private function fetchObject(string $id, string $schema): ?array {
		$obj = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: $schema)
		);

		if ($obj === null) {
			return null;
		}

		return $obj->jsonSerialize();
	}//end fetchObject()
}//end class
