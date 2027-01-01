<?php

/**
 * Learniq Subgroup Learner Context Service
 *
 * For each member learner of a GroupPlanSubgroup, whether they already have
 * an active per-learner LearningPlan. Resolved live on every read, against the
 * authoritative LearningPlan.learnerId: nothing is stored on the subgroup.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\SubgroupLearnerContextServiceInterface;
use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use Throwable;

/**
 * Pairs the learners of a subgroup with their active learning plans.
 *
 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
 */
class SubgroupLearnerContextService implements SubgroupLearnerContextServiceInterface {

	/**
	 * The register the schemas live in.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The most active plans read at once.
	 */
	private const READ_LIMIT = 5000;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * A subgroup with each member learner and their active learning plan.
	 *
	 * @param string $subgroupId The GroupPlanSubgroup.
	 *
	 * @return array{id: string, name: string, members: array<int, array{learnerId: string, hasActivePlan: bool, planKind: string, planId: string}>}|null
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
	 */
	#[\Override]
	public function read(string $subgroupId): ?array {
		$subgroup = $this->readSubgroup(subgroupId: $subgroupId);
		if ($subgroup === null) {
			return null;
		}

		$learnerIds = [];
		foreach ((array)($subgroup['learnerIds'] ?? []) as $learnerId) {
			if (is_string($learnerId) === true && $learnerId !== '') {
				$learnerIds[] = $learnerId;
			}
		}

		$plans = [];
		if ($learnerIds !== []) {
			$plans = $this->activePlansByLearner();
		}

		$members = [];
		foreach ($learnerIds as $learnerId) {
			$plan      = ($plans[$learnerId] ?? null);
			$members[] = [
				'learnerId'     => $learnerId,
				'hasActivePlan' => $plan !== null,
				'planKind'      => (string)($plan['kind'] ?? ''),
				'planId'        => (string)($plan['id'] ?? ($plan['uuid'] ?? '')),
			];
		}

		return [
			'id'      => $subgroupId,
			'name'    => (string)($subgroup['name'] ?? ''),
			'members' => $members,
		];
	}//end read()

	/**
	 * The subgroup, or null when it does not exist.
	 *
	 * @param string $subgroupId The GroupPlanSubgroup.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readSubgroup(string $subgroupId): ?array {
		if ($subgroupId === '') {
			return null;
		}

		try {
			$object = $this->objectService->find(
				id: $subgroupId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: 'group-plan-subgroup'),
				_rbac: false
			);
		} catch (Throwable) {
			return null;
		}

		if ($object === null) {
			return null;
		}

		return (new SerialisedRow())->asArray(object: $object);
	}//end readSubgroup()

	/**
	 * The active learning plans, by learner. The first plan of a learner wins.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function activePlansByLearner(): array {
		$rows = $this->objectService->findAll(
			['filters' => ['register' => self::REGISTER, 'schema' => 'learning-plan', 'lifecycle' => 'active'], 'limit' => self::READ_LIMIT]
		);

		$byLearner = [];
		foreach ($rows as $row) {
			$plan      = (new SerialisedRow())->asArray(object: $row);
			$learnerId = (string)($plan['learnerId'] ?? '');
			if ($learnerId !== '' && isset($byLearner[$learnerId]) === false) {
				$byLearner[$learnerId] = $plan;
			}
		}

		return $byLearner;
	}//end activePlansByLearner()
}//end class
