<?php

/**
 * Learniq Assessment Scoring Handler
 *
 * Lifecycle guard/handler for the AssessmentResult schema's `submit` transition.
 * On submit, auto-scores each response by comparing it against the parent Item's
 * correctResponse. Items with interactionType `extendedText` or a null
 * correctResponse are left with autoScore null (they require teacher manual scoring).
 *
 * This is a legitimate PHP exception per ADR-031 §"Calculation engine": auto-scoring
 * is a domain algorithm above what schema metadata can express. It runs as a `requires:`
 * guard on the `submit` transition that refuses the submit (fail-closed) when the parent
 * Assessment cannot be resolved, preventing client-controlled autoScore values from
 * persisting (wave-12 WF3). The scores are written by the transition's
 * AssessmentAutoScoreAction, which calls score() (learniq#983).
 *
 * Referenced from the AssessmentResult schema's
 * x-openregister-lifecycle.transitions.submit.requires in learniq_register.json.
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\Learniq\Kernel\Contracts\AssessmentScoringHandlerInterface;
use OCA\Learniq\Support\ResultArrays;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;

/**
 * Runs auto-scoring on AssessmentResult submit transition.
 *
 * Evaluates each response against the matching Item's correctResponse:
 * - For choice/textEntry/hotspot/order/match/gapMatch/inlineChoice: compares the
 *   response value to correctResponse and awards maxScore (or 0) accordingly.
 * - For extendedText or null correctResponse: leaves autoScore null (needs teacher).
 *
 * The guard allows the submit when there is nothing to score or the Assessment resolves,
 * and refuses it (fail-closed) when the parent Assessment cannot be resolved, so
 * client-controlled autoScore values cannot persist.
 */
class AssessmentScoringHandler implements LifecycleGuardInterface, AssessmentScoringHandlerInterface {

	/**
	 * Interaction types that can be auto-scored.
	 */
	private const AUTO_SCORABLE = ['choice', 'textEntry', 'hotspot', 'order', 'match', 'gapMatch', 'inlineChoice'];

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object service for Assessment and Item lookups.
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
	 * OpenRegister lifecycle guard entry-point for the `submit` transition.
	 *
	 * Refuses the submit when the parent Assessment cannot be resolved, so a
	 * client-controlled autoScore can never persist (wave-12 WF3). The scores
	 * themselves are written by {@see \OCA\Learniq\Lifecycle\Action\AssessmentAutoScoreAction},
	 * because OpenRegister hands a guard the object by value (learniq#983).
	 *
	 * @param array<string,mixed> $object The AssessmentResult as it would be saved.
	 * @param string $action The transition, `submit`.
	 * @param string $userId The caller, or '' without a session.
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		$assessmentId = $object['assessmentId'] ?? null;
		if ($assessmentId === null || empty($object['responses'] ?? []) === true) {
			return GuardResult::allow();
		}

		if ($this->findAssessment(assessmentId: (string)$assessmentId, tenantId: (string)($object['tenant_id'] ?? '')) === null) {
			return GuardResult::deny('The assessment this attempt belongs to could not be found, so the answers can not be scored.');
		}

		return GuardResult::allow();
	}//end check()

	/**
	 * Auto-score every response of an AssessmentResult.
	 *
	 * Returns the result with `autoScore` set on each response that names an
	 * item. Items requiring manual scoring get autoScore null.
	 *
	 * @param array<string,mixed> $result The AssessmentResult data array.
	 *
	 * @return array<string,mixed>|null The scored result, the result unchanged when there is
	 *                                  nothing to score, or null (fail-closed) when the parent
	 *                                  Assessment cannot be resolved.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	#[\Override]
	public function score(array $result): ?array {
		$assessmentId = $result['assessmentId'] ?? null;
		$responses = $result['responses'] ?? [];

		if ($assessmentId === null || empty($responses) === true) {
			return $result;
		}

		$tenantId = (string)($result['tenant_id'] ?? '');

		$assessment = $this->findAssessment(assessmentId: (string)$assessmentId, tenantId: $tenantId);
		if ($assessment === null) {
			return null;
		}

		$scoring = new ResponseScoring(tenantId: $tenantId, pointsByItemId: $this->pointsByItemId(itemRefs: ($assessment['itemRefs'] ?? [])));
		$result['responses'] = $this->scoredResponses(responses: $responses, scoring: $scoring);

		return $result;
	}//end score()

	/**
	 * Each response with its auto score, keys kept, and the count logged.
	 *
	 * @param array<mixed,mixed> $responses The result's responses.
	 * @param ResponseScoring    $scoring   The tenant and per-item points.
	 *
	 * @return array<mixed,mixed>
	 */
	private function scoredResponses(array $responses, ResponseScoring $scoring): array {
		$scored = [];
		foreach ($responses as $key => $response) {
			$scored[$key] = $this->withAutoScore(response: $response, scoring: $scoring);
		}

		$this->logger->info(
			'[AssessmentScoringHandler] Auto-scored {count} responses for AssessmentResult.',
			['count' => count($scored)]
		);

		return $scored;
	}//end scoredResponses()

	/**
	 * One response with its auto score; a response that names no item stays as it came.
	 *
	 * @param mixed           $response The learner's response row.
	 * @param ResponseScoring $scoring  The tenant and per-item points.
	 *
	 * @return mixed
	 */
	private function withAutoScore(mixed $response, ResponseScoring $scoring): mixed {
		$itemId = $response['itemId'] ?? null;
		if ($itemId === null) {
			return $response;
		}

		$response['autoScore'] = $this->autoScoreFor(
			itemId: $itemId,
			response: $response,
			tenantId: $scoring->tenantId,
			pointsByItemId: $scoring->pointsByItemId,
		);

		return $response;
	}//end withAutoScore()

	/**
	 * Resolve the parent Assessment within the result's own tenant.
	 *
	 * @param string $assessmentId The Assessment uuid.
	 * @param string $tenantId Tenant UUID, or '' when unknown.
	 *
	 * @return array<string,mixed>|null The Assessment, or null when unreachable.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	private function findAssessment(string $assessmentId, string $tenantId): ?array {
		// H1: scope Assessment lookup to the same tenant.
		$query = new TenantScopedQuery(schema: 'exam', tenantId: $tenantId);
		// OpenRegister answers findAll() with ObjectEntity instances; read them as arrays.
		$assessments = (new ResultArrays())->arraysOf(objects: $this->objectService->findAll($query->forIds(ids: [$assessmentId], limit: 1)));

		if (empty($assessments) === true) {
			// Fail-CLOSED: if the parent Assessment is unreachable (different tenant,
			// deleted, or attacker-supplied bogus assessmentId), block the submit
			// rather than allowing client-controlled autoScore values through.
			// See wave-12 WF3.
			$this->logger->warning(
				'[AssessmentScoringHandler] Assessment {id} not found or out-of-tenant; blocking submit transition (fail-closed).',
				['id' => $assessmentId]
			);
			return null;
		}

		return $assessments[0];
	}//end findAssessment()

	/**
	 * Build the itemId => points-override map from an Assessment's itemRefs.
	 *
	 * @param array<int,array<string,mixed>> $itemRefs The Assessment's itemRefs.
	 *
	 * @return array<string,mixed> Map of itemId => points override (may be null).
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	private function pointsByItemId(array $itemRefs): array {
		$pointsByItemId = [];
		foreach ($itemRefs as $itemRef) {
			$itemId = $itemRef['itemId'] ?? null;
			if ($itemId !== null) {
				$pointsByItemId[$itemId] = ($itemRef['points'] ?? null);
			}
		}

		return $pointsByItemId;
	}//end pointsByItemId()

	/**
	 * Resolve the autoScore for one response.
	 *
	 * Fails closed in both directions: an unreachable Item scores 0.0 rather
	 * than leaving the client-supplied value intact, and an item that only a
	 * human can score gets null rather than a machine guess.
	 *
	 * @param string $itemId The item the response answers.
	 * @param array<string,mixed> $response The learner's response row.
	 * @param string $tenantId Tenant UUID, or '' when unknown.
	 * @param array<string,mixed> $pointsByItemId Per-item points overrides from the Assessment.
	 *
	 * @return float|null The auto score, or null when the item needs manual scoring.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	private function autoScoreFor(string $itemId, array $response, string $tenantId, array $pointsByItemId): ?float {
		// H1: scope Item lookup to the same tenant.
		$query = new TenantScopedQuery(schema: 'item', tenantId: $tenantId);
		$items = (new ResultArrays())->arraysOf(objects: $this->objectService->findAll($query->forIds(ids: [$itemId], limit: 1)));

		if (empty($items) === true) {
			// Item unreachable — zero out autoScore rather than leaving the client value
			// intact, so an out-of-tenant item reference cannot carry an attacker-supplied
			// score through.
			return 0.0;
		}

		$item = $items[0];
		$interactionType = ($item['interactionType'] ?? '');
		$correctResponse = ($item['correctResponse'] ?? null);

		// An extendedText interaction always needs a human, and so does any item
		// with nothing to score against.
		if ($interactionType === 'extendedText' || $correctResponse === null) {
			return null;
		}

		if (in_array($interactionType, self::AUTO_SCORABLE, true) === false) {
			return null;
		}

		return $this->scoreResponse(
			interactionType: $interactionType,
			args: [
				'learnerResponse' => ($response['response'] ?? null),
				'correctResponse' => $correctResponse,
				'maxScore' => (float)($pointsByItemId[$itemId] ?? $item['maxScore'] ?? 0),
			]
		);
	}//end autoScoreFor()

	/**
	 * Score a single response against the item's correctResponse.
	 *
	 * For choice, textEntry, inlineChoice: exact match wins full marks.
	 * For order, match, gapMatch: partial scoring by matched count / total.
	 * For hotspot: treats correctResponse as array of accepted identifiers.
	 * Unknown interactions return 0.
	 *
	 * @param string $interactionType QTI 2.1 interaction type.
	 * @param array{learnerResponse: mixed, correctResponse: mixed, maxScore: float} $args The learnerResponse, correctResponse, maxScore.
	 *
	 * @return float Score in range [0, maxScore].
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	private function scoreResponse(string $interactionType, array $args): float {
		$learnerResponse = $args['learnerResponse'];
		$correctResponse = $args['correctResponse'];
		$maxScore = $args['maxScore'];

		$learnerResponse = $this->responseValue(response: $learnerResponse);
		if ($learnerResponse === null || $correctResponse === null) {
			return 0.0;
		}

		return match ($interactionType) {
			'choice', 'textEntry', 'inlineChoice' => $this->scoreExactMatch(
				learnerResponse: $learnerResponse,
				correctResponse: $correctResponse,
				maxScore: $maxScore
			),
			'order', 'match', 'gapMatch' => $this->scorePositionalMatch(
				learnerResponse: $learnerResponse,
				correctResponse: $correctResponse,
				maxScore: $maxScore
			),
			'hotspot' => $this->scoreHotspot(
				learnerResponse: $learnerResponse,
				correctResponse: $correctResponse,
				maxScore: $maxScore
			),
			default => 0.0,
		};
	}//end scoreResponse()

	/**
	 * The answer itself. Responses are stored as `{value: X}` (TakeAssessmentView
	 * and the portal write it, ItemAnalysisService and AssessmentScoringView read
	 * it), so X is what is compared; a bare value is returned as is.
	 *
	 * @param mixed $response The stored response.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/assessment/spec.md#requirement-auto-scoring-reads-the-stored-answer-shape
	 */
	private function responseValue(mixed $response): mixed {
		if (is_array($response) === true && count($response) === 1 && array_key_exists('value', $response) === true) {
			return $response['value'];
		}

		return $response;
	}//end responseValue()

	/**
	 * All-or-nothing scoring: the response matches the declared answer exactly,
	 * compared case- and whitespace-insensitively when both sides are strings.
	 *
	 * @param mixed $learnerResponse Learner's response value.
	 * @param mixed $correctResponse Item's declared correct response.
	 * @param float $maxScore Maximum points for this item.
	 *
	 * @return float Either the full maxScore or 0.0.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	private function scoreExactMatch(mixed $learnerResponse, mixed $correctResponse, float $maxScore): float {
		$learner = $learnerResponse;
		if (is_string($learnerResponse) === true) {
			$learner = mb_strtolower(trim($learnerResponse));
		}

		$correct = $correctResponse;
		if (is_string($correctResponse) === true) {
			$correct = mb_strtolower(trim($correctResponse));
		}

		if ($learner === $correct) {
			return $maxScore;
		}

		return 0.0;
	}//end scoreExactMatch()

	/**
	 * Partial scoring by position: award marks proportionally for each element
	 * the learner placed where the declared answer expects it.
	 *
	 * @param mixed $learnerResponse Learner's response value.
	 * @param mixed $correctResponse Item's declared correct response.
	 * @param float $maxScore Maximum points for this item.
	 *
	 * @return float Score in range [0, maxScore], rounded to 2 decimals.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	private function scorePositionalMatch(mixed $learnerResponse, mixed $correctResponse, float $maxScore): float {
		if (is_array($learnerResponse) === false || is_array($correctResponse) === false) {
			return 0.0;
		}

		$totalExpected = count($correctResponse);
		if ($totalExpected === 0) {
			return 0.0;
		}

		$correctCount = 0;
		foreach ($correctResponse as $idx => $expected) {
			if (isset($learnerResponse[$idx]) === true && $learnerResponse[$idx] === $expected) {
				$correctCount++;
			}
		}

		return round((((float)$correctCount / (float)$totalExpected) * (float)$maxScore), 2);
	}//end scorePositionalMatch()

	/**
	 * Partial scoring for hotspot interactions.
	 *
	 * #185: award marks proportionally for the fraction of required hotspots the
	 * learner hit, rather than full marks for any single hit. Wrong hits do not
	 * subtract.
	 *
	 * @param mixed $learnerResponse Learner's response value.
	 * @param mixed $correctResponse Item's declared correct response.
	 * @param float $maxScore Maximum points for this item.
	 *
	 * @return float Score in range [0, maxScore], rounded to 2 decimals.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-8
	 */
	private function scoreHotspot(mixed $learnerResponse, mixed $correctResponse, float $maxScore): float {
		$required = $correctResponse;
		if (is_array($required) === false) {
			$required = [$required];
		}

		$chosen = $learnerResponse;
		if (is_array($chosen) === false) {
			$chosen = [$chosen];
		}

		$totalRequired = count($required);
		if ($totalRequired === 0) {
			return 0.0;
		}

		$hits = count(array_intersect($chosen, $required));

		return round((((float)$hits / (float)$totalRequired) * (float)$maxScore), 2);
	}//end scoreHotspot()
}//end class
