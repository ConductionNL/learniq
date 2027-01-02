<?php

/**
 * Learniq Gradebook Entry Body
 *
 * The concept GradeEntry a typed gradebook cell saves, and the reading of a typed mark.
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
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * The body of a GradeEntry saved from the gradebook page.
 *
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */
class GradebookEntryBody {

	/**
	 * A typed mark as a number; empty or non-numeric input is null.
	 *
	 * @param mixed $raw The typed value.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
	 */
	public function parseMark(mixed $raw): ?float {
		if (is_scalar($raw) === false) {
			return null;
		}

		$text = str_replace(',', '.', trim((string)$raw));
		if ($text === '' || is_numeric($text) === false) {
			return null;
		}

		return (float)$text;
	}//end parseMark()

	/**
	 * The plan component with the given id, or null.
	 *
	 * @param array<string, mixed> $plan        The CurriculumPlan.
	 * @param string               $componentId The component id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
	 */
	public function component(array $plan, string $componentId): ?array {
		foreach (($plan['components'] ?? []) as $component) {
			if (is_array($component) === true && (string)($component['componentId'] ?? '') === $componentId) {
				return $component;
			}
		}

		return null;
	}//end component()

	/**
	 * The concept GradeEntry of one learner and component.
	 *
	 * @param array<string, mixed> $plan      The CurriculumPlan, with its id.
	 * @param array<string, mixed> $component The plan component.
	 * @param string               $cohortId  The cohort.
	 * @param string               $learnerId The learner.
	 * @param float                $value     The mark.
	 * @param string               $grader    The teacher's Nextcloud user id.
	 * @param string               $gradedAt  ISO date-time.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
	 */
	public function build(array $plan, array $component, string $cohortId, string $learnerId, float $value, string $grader, string $gradedAt): array {
		return [
			'learnerId' => $learnerId,
			'curriculumPlanId' => (string)($plan['id'] ?? ''),
			'componentId' => (string)($component['componentId'] ?? ''),
			'cohortId' => $cohortId,
			'gradeScaleId' => (string)($component['gradeScaleId'] ?? ($plan['gradeScaleId'] ?? '')),
			'sourceKind' => 'manual',
			'value' => $value,
			'weight' => $component['weight'] ?? null,
			'period' => $component['period'] ?? null,
			'grader' => $grader,
			'gradedAt' => $gradedAt,
			'tenant_id' => (string)($plan['tenant_id'] ?? ''),
		];
	}//end build()
}//end class
