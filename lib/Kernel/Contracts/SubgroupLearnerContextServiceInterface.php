<?php

/**
 * Contract of SubgroupLearnerContextService
 *
 * The public surface of SubgroupLearnerContextService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Learniq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Kernel\Contracts;

/**
 * Contract of SubgroupLearnerContextService.
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface SubgroupLearnerContextServiceInterface {

	/**
	 * A subgroup with each member learner and their active learning plan.
	 *
	 * @param string $subgroupId The GroupPlanSubgroup.
	 *
	 * @return array{id: string, name: string, members: array<int, array{learnerId: string, hasActivePlan: bool, planKind: string, planId: string}>}|null
	 *         Null when the subgroup does not exist.
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-subgroup-member-s-existing-learningplan-is-surfaced-without-a-duplicate-field
	 */
	public function read(string $subgroupId): ?array;
}//end interface
