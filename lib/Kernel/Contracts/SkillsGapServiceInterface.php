<?php

/**
 * Learniq Skills Gap Service Contract
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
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
 * @spec exclude Structural contract, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Kernel\Contracts;

/**
 * Contract of SkillsGapService.
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface SkillsGapServiceInterface {

	/**
	 * The skills gap of one learner.
	 *
	 * @param string $learnerId Nextcloud user id of the learner.
	 *
	 * @return array{learnerId: string, programmeGaps: array<int, array<string, string>>,
	 *         roleGaps: array<int, array<string, string>>, attained: array<int, array<string, string>>,
	 *         counts: array<string, int>}
	 *
	 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
	 */
	public function forLearner(string $learnerId): array;

	/**
	 * The skills gap of one cohort: per required competency, how many learners are below target.
	 *
	 * @param string $cohortId The cohort.
	 *
	 * @return array{cohortId: string, cohortName: string,
	 *         rows: array<int, array{id: string, code: string, title: string, below: int, total: int}>}|null
	 *         Null for an unknown cohort.
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-teacher-opens-the-skills-gap-of-a-class
	 */
	public function forCohort(string $cohortId): ?array;

	/**
	 * The manager of a learner, from their LearnerProfile.
	 *
	 * @param string $learnerId Nextcloud user id of the learner.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
	 */
	public function managerOf(string $learnerId): ?string;
}//end interface
