<?php

/**
 * Learniq: where a learner stands in one subject, and what the next test does.
 *
 * @category Grading
 * @package  OCA\Learniq\Grading
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
 */

declare(strict_types=1);

namespace OCA\Learniq\Grading;

/**
 * The fields a final grade carries so a pupil can read, in sentences, what
 * her next test does (board vaartveld/Detail, D-4: a sentence instead of a
 * calculator): the marks added up and the weights added up, the plan's next
 * component she has no mark for (its name, weight and date), the mark it
 * needs to bring her back to the pass mark, and the average three marks
 * would give. Read from the final grade's own breakdown and its curriculum
 * plan; no I/O.
 *
 * Only a weighted average can be explained this way: for any other formula
 * every field is null.
 *
 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
 */
final class SubjectStanding {

	/**
	 * Every field this class writes, null when nothing is known.
	 *
	 * @var array<string, null>
	 */
	public const EMPTY = [
		'weightedSum' => null,
		'weightTotal' => null,
		'passMark' => null,
		'nextTestName' => null,
		'nextTestWeight' => null,
		'nextTestDueAt' => null,
		'markNeeded' => null,
		'ifLowerMark' => null,
		'ifLowerAverage' => null,
		'ifMark' => null,
		'ifAverage' => null,
		'ifHigherMark' => null,
		'ifHigherAverage' => null,
	];

	/**
	 * The standing fields of one final grade.
	 *
	 * @param array<string, mixed> $breakdown The final grade's breakdown (`components` by id).
	 * @param array<string, mixed> $plan      Its curriculum plan (`formula`, `components`, `passRules`).
	 * @param string|null          $dueAt     When the next component is tested, if an assignment says so.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function fieldsOf(array $breakdown, array $plan, ?string $dueAt=null): array {
		if (($plan['formula'] ?? 'weighted-average') !== 'weighted-average') {
			return self::EMPTY;
		}

		$graded = (array)($breakdown['components'] ?? []);
		[$sum, $weight] = $this->totals(graded: $graded);
		if ($weight <= 0.0) {
			return self::EMPTY;
		}

		$out = array_merge(
			self::EMPTY,
			[
				'weightedSum' => round($sum + 1e-9, 1),
				'weightTotal' => $weight,
				'passMark' => $this->passMark(plan: $plan),
			]
		);

		$next = $this->nextComponent(plan: $plan, graded: $graded);
		if ($next === null) {
			return $out;
		}

		$effect = new NextMarkEffect(weightedSum: $sum, weightTotal: $weight);
		return array_merge($out, $this->nextTest(effect: $effect, next: $next, passMark: $out['passMark'], dueAt: $dueAt));
	}//end fieldsOf()

	/**
	 * The next component's id: the first of the plan with no mark yet, or null.
	 *
	 * @param array<string, mixed> $breakdown The final grade's breakdown.
	 * @param array<string, mixed> $plan      Its curriculum plan.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function nextComponentId(array $breakdown, array $plan): ?string {
		$next = $this->nextComponent(plan: $plan, graded: (array)($breakdown['components'] ?? []));
		if ($next === null) {
			return null;
		}

		return (string)$next['componentId'];
	}//end nextComponentId()

	/**
	 * The next test's fields: its name, weight and date, the mark needed and the three effects.
	 *
	 * @param NextMarkEffect       $effect   The arithmetic over her marks.
	 * @param array<string, mixed> $next     The plan component.
	 * @param float|null           $passMark The pass mark, if the plan has one.
	 * @param string|null          $dueAt    When it is tested.
	 *
	 * @return array<string, mixed>
	 */
	private function nextTest(NextMarkEffect $effect, array $next, ?float $passMark, ?string $dueAt): array {
		$weight = (float)($next['weight'] ?? 1);
		$needed = null;
		if ($passMark !== null) {
			$needed = $effect->markNeeded(passMark: $passMark, weight: $weight);
		}

		$centre = ($needed ?? (float)$effect->average());
		[$lower, $middle, $higher] = $effect->effects(centre: $centre, weight: $weight);

		return [
			'nextTestName' => $this->text(value: ($next['label'] ?? null)),
			'nextTestWeight' => $weight,
			'nextTestDueAt' => $dueAt,
			'markNeeded' => $needed,
			'ifLowerMark' => $lower['mark'],
			'ifLowerAverage' => $lower['average'],
			'ifMark' => $middle['mark'],
			'ifAverage' => $middle['average'],
			'ifHigherMark' => $higher['mark'],
			'ifHigherAverage' => $higher['average'],
		];
	}//end nextTest()

	/**
	 * The marks times their weights and the weights, each added up; an exempted component adds nothing.
	 *
	 * @param array<string, mixed> $graded The breakdown's components.
	 *
	 * @return array{0: float, 1: float}
	 */
	private function totals(array $graded): array {
		$sum = 0.0;
		$weight = 0.0;
		foreach ($graded as $component) {
			if (is_array($component) === false || isset($component['value'], $component['weight']) === false) {
				continue;
			}

			$sum += ((float)$component['value'] * (float)$component['weight']);
			$weight += (float)$component['weight'];
		}

		return [$sum, $weight];
	}//end totals()

	/**
	 * The plan's pass mark on the final value: a pass rule that names no component.
	 *
	 * @param array<string, mixed> $plan The curriculum plan.
	 *
	 * @return float|null
	 */
	private function passMark(array $plan): ?float {
		foreach ((array)($plan['passRules'] ?? []) as $rule) {
			if (is_array($rule) === true && ($rule['componentId'] ?? null) === null && is_numeric($rule['minValue'] ?? null) === true) {
				return (float)$rule['minValue'];
			}
		}

		return null;
	}//end passMark()

	/**
	 * The first component of the plan with no mark and no exemption yet.
	 *
	 * @param array<string, mixed> $plan   The curriculum plan.
	 * @param array<string, mixed> $graded The breakdown's components.
	 *
	 * @return array<string, mixed>|null
	 */
	private function nextComponent(array $plan, array $graded): ?array {
		foreach ((array)($plan['components'] ?? []) as $component) {
			if (is_array($component) === false || is_string($component['componentId'] ?? null) === false) {
				continue;
			}

			if (array_key_exists($component['componentId'], $graded) === false) {
				return $component;
			}
		}

		return null;
	}//end nextComponent()

	/**
	 * A trimmed text, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function text(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end text()
}//end class
