<?php

/**
 * Learniq Assessment Grade Guard
 *
 * Lifecycle guard for the AssessmentResult schema's `grade` transition. Enforces that
 * every item that requires manual scoring has a non-null manualScore in the result's
 * responses before the AssessmentResult may move from `submitted` to `graded`.
 *
 * Auto-scored-only attempts (no extendedText or null correctResponse items) may be
 * graded immediately because AssessmentScoringHandler sets all autoScores on submit.
 *
 * Legitimate PHP per ADR-031: "Lifecycle guard — business rule that must run before
 * a state transition and cannot be expressed as a schema declaration." Requires a
 * cross-schema query (AssessmentResult → Assessment → Item) to determine which
 * items need manual scoring.
 * Referenced from the AssessmentResult schema's x-openregister-lifecycle.transitions.grade.requires
 * in learniq_register.json.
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\Learniq\Support\ResultArrays;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;

/**
 * Guards the AssessmentResult `grade` transition.
 *
 * Only allows `submitted → graded` once every item flagged `needsManualScoring`
 * has a non-null `manualScore` in the result's responses. Attempts consisting
 * entirely of auto-scored items pass immediately (AssessmentScoringHandler already
 * set all autoScores on the submit transition).
 */
class AssessmentGradeGuard implements LifecycleGuardInterface {

	/**
	 * Reason shown to the caller when the transition is refused.
	 *
	 * @var string
	 */
	private const DENIAL = 'Every item that needs manual scoring must have a score before the result can be graded.';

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
	 * Authorise or deny the transition this guard is named on (LifecycleGuardInterface).
	 *
	 * @param array<string,mixed> $object The object at its target state, transition inputs merged in.
	 * @param string $action The transition action being applied.
	 * @param string $userId The uid of the caller.
	 *
	 * @return GuardResult Allow, or deny with the reason shown to the caller.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is LifecycleGuardInterface's.
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($this->allows(result: $object) === true) {
			return GuardResult::allow();
		}

		return GuardResult::deny(self::DENIAL);
	}//end check()

	/**
	 * The rule behind check(), answered as a boolean.
	 *
	 * Called by OpenRegister's lifecycle engine before executing the `grade`
	 * transition on an AssessmentResult object.
	 *
	 * @param array<string,mixed> $result The object at its target state, transition inputs merged in.
	 *
	 * @return bool True if all manual-scoring items have scores; false blocks the transition.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
	 */
	private function allows(array $result): bool {
		$assessmentId = $result['assessmentId'] ?? null;
		if ($assessmentId === null) {
			$this->logger->info(
				'[AssessmentGradeGuard] AssessmentResult has no assessmentId; blocking grade.'
			);
			return false;
		}

		$itemRefs = $this->assessmentItemRefs(assessmentId: $assessmentId, tenantId: ($result['tenant_id'] ?? ''));
		if ($itemRefs === null) {
			return false;
		}

		return $this->everyManualItemScored(result: $result, itemRefs: $itemRefs);
	}//end allows()

	/**
	 * The itemRefs of the result's Assessment, looked up in the result's own
	 * tenant (H1); null when the Assessment can not be found.
	 *
	 * @param mixed  $assessmentId The Assessment id on the result.
	 * @param string $tenantId     Tenant UUID, or '' when unknown.
	 *
	 * @return array<int,array<string,mixed>>|null
	 */
	private function assessmentItemRefs(mixed $assessmentId, string $tenantId): ?array {
		$query = new TenantScopedQuery(schema: 'exam', tenantId: $tenantId);
		// OpenRegister answers findAll() with ObjectEntity instances; read them as arrays.
		$assessments = (new ResultArrays())->arraysOf(objects: $this->objectService->findAll($query->forIds(ids: [$assessmentId], limit: 1)));

		if (empty($assessments) === true) {
			$this->logger->info(
				'[AssessmentGradeGuard] Assessment {id} not found; blocking grade.',
				['id' => $assessmentId]
			);
			return null;
		}

		$assessment = $assessments[0];

		return $assessment['itemRefs'] ?? [];
	}//end assessmentItemRefs()

	/**
	 * Whether every item that needs manual scoring has a manual or an auto
	 * score in the result.
	 *
	 * @param array<string,mixed>            $result   The AssessmentResult.
	 * @param array<int,array<string,mixed>> $itemRefs The Assessment's itemRefs.
	 *
	 * @return bool
	 */
	private function everyManualItemScored(array $result, array $itemRefs): bool {
		$unscored = $this->unscoredItem(result: $result, itemRefs: $itemRefs);
		if ($unscored === null) {
			return true;
		}

		$this->logger->info(
			'[AssessmentGradeGuard] Item {itemId} (interactionType={type}) needs manual scoring but '
			. 'neither manualScore nor autoScore is set; blocking grade.',
			['itemId' => $unscored['itemId'], 'type' => $unscored['interactionType']]
		);
		return false;
	}//end everyManualItemScored()

	/**
	 * The first item that needs manual scoring but has no score, or null.
	 *
	 * @param array<string,mixed>            $result   The AssessmentResult.
	 * @param array<int,array<string,mixed>> $itemRefs The Assessment's itemRefs.
	 *
	 * @return array{itemId: string, interactionType: string}|null
	 */
	private function unscoredItem(array $result, array $itemRefs): ?array {
		// #196: collect all item IDs in one pass, then bulk-fetch in a single OR query
		// rather than issuing one query per item (which causes N+1 under load).
		$allItemIds = $this->collectItemIds(itemRefs: $itemRefs);
		if (empty($allItemIds) === true) {
			return null;
		}

		return $this->findUnscoredItem(
			itemRefs: $itemRefs,
			itemByUuid: $this->fetchItemsByUuid(itemIds: $allItemIds, tenantId: ($result['tenant_id'] ?? '')),
			responseByItemId: $this->indexResponsesByItemId(responses: ($result['responses'] ?? [])),
		);
	}//end unscoredItem()

	/**
	 * Index an AssessmentResult's responses by the item they answer.
	 *
	 * @param array<int,array<string,mixed>> $responses The result's responses.
	 *
	 * @return array<string,array<string,mixed>> Map of itemId => response.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
	 */
	private function indexResponsesByItemId(array $responses): array {
		$responseByItemId = [];
		foreach ($responses as $response) {
			$itemId = $response['itemId'] ?? null;
			if ($itemId !== null) {
				$responseByItemId[$itemId] = $response;
			}
		}

		return $responseByItemId;
	}//end indexResponsesByItemId()

	/**
	 * Collect the item UUIDs an Assessment's itemRefs point at.
	 *
	 * @param array<int,array<string,mixed>> $itemRefs The Assessment's itemRefs.
	 *
	 * @return array<int,string> Referenced item UUIDs, in reference order.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
	 */
	private function collectItemIds(array $itemRefs): array {
		$allItemIds = [];
		foreach ($itemRefs as $itemRef) {
			$itemId = $itemRef['itemId'] ?? null;
			if ($itemId !== null) {
				$allItemIds[] = $itemId;
			}
		}

		return $allItemIds;
	}//end collectItemIds()

	/**
	 * Bulk-fetch the referenced Items in one tenant-scoped query and index them
	 * by UUID (#196 — one query, not one per item).
	 *
	 * @param array<int,string> $itemIds Referenced item UUIDs.
	 * @param string $tenantId Tenant UUID, or '' when unknown.
	 *
	 * @return array<string,array<string,mixed>> Map of item UUID => item data.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
	 */
	private function fetchItemsByUuid(array $itemIds, string $tenantId): array {
		// H1: scope the Item lookup to the same tenant.
		$query = new TenantScopedQuery(schema: 'item', tenantId: $tenantId);
		$fetchedItems = $this->objectService->findAll($query->forIds(ids: array_values($itemIds), limit: (count($itemIds) + 1)));

		return $this->indexItemsByUuid(fetchedItems: $fetchedItems);
	}//end fetchItemsByUuid()

	/**
	 * Fetched Items keyed by uuid (else id); entities are serialised and rows
	 * without either are skipped.
	 *
	 * @param array<int,mixed> $fetchedItems Item rows or entities.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function indexItemsByUuid(array $fetchedItems): array {
		$itemByUuid = [];
		foreach ($fetchedItems as $rawItem) {
			$itemArr = $rawItem;
			if (is_array($rawItem) === false) {
				$itemArr = $rawItem->jsonSerialize();
			}

			$uuid = $itemArr['uuid'] ?? ($itemArr['id'] ?? null);
			if ($uuid !== null) {
				$itemByUuid[$uuid] = $itemArr;
			}
		}

		return $itemByUuid;
	}//end indexItemsByUuid()

	/**
	 * Find the first referenced Item that needs manual scoring but carries no
	 * score at all, which is what blocks the grade transition.
	 *
	 * #199: an item without a correctResponse but with a non-null autoScore (a
	 * teacher corrected it through the scoring interface without using the
	 * manualScore field name) must not silently block grading, so autoScore is
	 * an acceptable fallback.
	 *
	 * @param array<int,array<string,mixed>> $itemRefs The Assessment's itemRefs.
	 * @param array<string,array<string,mixed>> $itemByUuid Bulk-fetched Items, indexed by UUID.
	 * @param array<string,array<string,mixed>> $responseByItemId The result's responses, indexed by itemId.
	 *
	 * @return array{itemId: string, interactionType: string}|null The blocking item, or null when all are scored.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
	 */
	private function findUnscoredItem(array $itemRefs, array $itemByUuid, array $responseByItemId): ?array {
		foreach ($itemRefs as $itemRef) {
			$itemId = $itemRef['itemId'] ?? null;

			// Bulk-fetched above (#196): O(1) lookup, tenant-scoped.
			$item = null;
			if ($itemId !== null) {
				$item = ($itemByUuid[$itemId] ?? null);
			}

			if ($item !== null && $this->isUnscored(item: $item, response: ($responseByItemId[$itemId] ?? null)) === true) {
				return [
					'itemId' => (string)$itemId,
					'interactionType' => (string)($item['interactionType'] ?? ''),
				];
			}
		}

		return null;
	}//end findUnscoredItem()

	/**
	 * Whether an item that needs manual scoring has neither a manual nor an
	 * auto score in its response.
	 *
	 * @param array<string,mixed>      $item     The Item.
	 * @param array<string,mixed>|null $response The learner's response to it, or null.
	 *
	 * @return bool
	 */
	private function isUnscored(array $item, ?array $response): bool {
		if ($this->needsManualScoring(item: $item) === false) {
			return false;
		}

		return (($response['manualScore'] ?? null) === null && ($response['autoScore'] ?? null) === null);
	}//end isUnscored()

	/**
	 * Whether an Item can only be scored by a human.
	 *
	 * An extendedText interaction always is; so is any item whose
	 * `correctResponse` is null, because `AssessmentScoringHandler` had nothing
	 * to auto-score it against.
	 *
	 * @param array<string,mixed> $item The Item data.
	 *
	 * @return bool True when the item requires a manual score.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-7
	 */
	private function needsManualScoring(array $item): bool {
		if (($item['interactionType'] ?? '') === 'extendedText') {
			return true;
		}

		return (($item['correctResponse'] ?? null) === null);
	}//end needsManualScoring()
}//end class
