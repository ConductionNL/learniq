<?php

/**
 * Learniq programme lookup
 *
 * The programme a curriculum plan belongs to, read for a listener that rolls
 * grades up.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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
 * @spec exclude shared listener helper: it carries the programme reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

/**
 * For a listener that holds `$this->objectService` and the constants LEARNIQ_REGISTER and PROGRAMME_SCHEMA.
 *
 * @spec exclude shared listener helper: it carries the programme reading of the callers' own specs and adds no behaviour of its own
 */
trait ProgrammeLookup {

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
		return (new ProgrammeRefs())->resolve(
			fromPlan: $this->planProgrammeId(curriculumPlanId: $curriculumPlanId),
			current: $current
		);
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
		return (new ProgrammeRefs())->idOf(programme: $programme);
	}//end programmeId()
}//end trait
