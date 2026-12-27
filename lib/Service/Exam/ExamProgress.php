<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-students-exam-progress-reads-in-words
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Exam;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\CourseDayLines;

/**
 * A student's exam progress in words: "3 van 11 examenonderdelen behaald"
 * and "Volgende: NE-3F-CE op 3 november". Pure, so the restamp, the example
 * sets and a test read the same lines.
 *
 * The exam plan is the student's curriculum plan: its components of kind
 * `assessment` are the exam components. A component is passed by a
 * published result at or above its pass rule (the component's own rule,
 * else the plan's overall rule, else 5.5).
 *
 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T4
 */
class ExamProgress {

	/**
	 * The pass mark when the plan names none.
	 *
	 * @var float
	 */
	public const DEFAULT_PASS_MARK = 5.5;

	/**
	 * Constructor.
	 *
	 * @param CourseDayLines $lines Writes "3 november".
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T4
	 */
	public function __construct(
		private readonly CourseDayLines $lines = new CourseDayLines(),
	) {
	}//end __construct()

	/**
	 * The progress copies for the learner profile.
	 *
	 * @param array<string, mixed>       $plan     The curriculum plan, or [] without one.
	 * @param list<array<string, mixed>> $entries  The learner's grade entries.
	 * @param list<array<string, mixed>> $sittings The planned sittings of the learner's cohorts; each may carry examCode.
	 * @param DateTimeImmutable          $now      The moment.
	 *
	 * @return array<string, int|string|null> examComponentsPassed, examComponentsTotal, examProgressLabel,
	 *                                        nextExamSittingId and nextExamLabel.
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T4
	 */
	public function derive(array $plan, array $entries, array $sittings, DateTimeImmutable $now): array {
		$components = self::examComponents(plan: $plan);
		$passed     = null;
		$total      = null;
		$label      = null;
		if ($components !== []) {
			$total  = count($components);
			$passed = count(self::passedComponents(plan: $plan, components: $components, entries: $entries));
			$label  = sprintf('%d van %d examenonderdelen behaald', $passed, $total);
		}

		$next = $this->nextSitting(sittings: $sittings, now: $now);

		return [
			'examComponentsPassed' => $passed,
			'examComponentsTotal'  => $total,
			'examProgressLabel'    => $label,
			'nextExamSittingId'    => $next['id'] ?? null,
			'nextExamLabel'        => $next['label'] ?? null,
		];
	}//end derive()

	/**
	 * The component ids of kind assessment, in plan order, without duplicates.
	 *
	 * @param array<string, mixed> $plan The curriculum plan.
	 *
	 * @return list<string>
	 */
	private static function examComponents(array $plan): array {
		$ids = [];
		foreach ((array) ($plan['components'] ?? []) as $component) {
			if (self::isExamComponent(component: $component) === true) {
				$ids[$component['componentId']] = true;
			}
		}

		return array_keys($ids);
	}//end examComponents()

	/**
	 * Whether a plan component is an assessment with a usable component id.
	 *
	 * @param mixed $component The plan component.
	 *
	 * @return bool
	 */
	private static function isExamComponent(mixed $component): bool {
		if (is_array($component) === false || ($component['kind'] ?? null) !== 'assessment') {
			return false;
		}

		return is_string($component['componentId'] ?? null) === true && $component['componentId'] !== '';
	}//end isExamComponent()

	/**
	 * The exam components a published result at or above the pass mark covers.
	 *
	 * @param array<string, mixed>       $plan       The curriculum plan.
	 * @param list<string>               $components The exam component ids.
	 * @param list<array<string, mixed>> $entries    The learner's grade entries.
	 *
	 * @return list<string>
	 */
	private static function passedComponents(array $plan, array $components, array $entries): array {
		$planId = (string) ($plan['id'] ?? '');
		$passed = [];
		foreach ($entries as $entry) {
			$component = $entry['componentId'] ?? null;
			if (self::counts(entry: $entry, components: $components, planId: $planId) === false) {
				continue;
			}

			if ((float) $entry['value'] >= self::passMark(plan: $plan, componentId: $component)) {
				$passed[$component] = true;
			}
		}

		return array_keys($passed);
	}//end passedComponents()

	/**
	 * Whether a grade entry is a published, numeric result on one of the exam
	 * components of this plan.
	 *
	 * @param array<string, mixed> $entry      The grade entry.
	 * @param list<string>         $components The exam component ids.
	 * @param string               $planId     The plan's id, or ''.
	 *
	 * @return bool
	 */
	private static function counts(array $entry, array $components, string $planId): bool {
		if (self::isPublishedScore(entry: $entry) === false || self::inComponents(entry: $entry, components: $components) === false) {
			return false;
		}

		return $planId === '' || isset($entry['curriculumPlanId']) === false || $entry['curriculumPlanId'] === $planId;
	}//end counts()

	/**
	 * Whether a grade entry is published and holds a numeric value.
	 *
	 * @param array<string, mixed> $entry The grade entry.
	 *
	 * @return bool
	 */
	private static function isPublishedScore(array $entry): bool {
		return ($entry['lifecycle'] ?? null) === 'published' && is_numeric($entry['value'] ?? null) === true;
	}//end isPublishedScore()

	/**
	 * Whether a grade entry belongs to one of the exam components.
	 *
	 * @param array<string, mixed> $entry      The grade entry.
	 * @param list<string>         $components The exam component ids.
	 *
	 * @return bool
	 */
	private static function inComponents(array $entry, array $components): bool {
		$component = $entry['componentId'] ?? null;

		return is_string($component) === true && in_array($component, $components, true) === true;
	}//end inComponents()

	/**
	 * The pass mark of one component.
	 *
	 * @param array<string, mixed> $plan        The curriculum plan.
	 * @param string               $componentId The component.
	 *
	 * @return float
	 */
	private static function passMark(array $plan, string $componentId): float {
		$rules = self::validPassRules(plan: $plan);
		foreach ($rules as $rule) {
			if (($rule['componentId'] ?? null) === $componentId) {
				return (float) $rule['minValue'];
			}
		}

		return self::overallPassMark(rules: $rules);
	}//end passMark()

	/**
	 * The pass mark of the last rule that names no component, or the default.
	 *
	 * @param list<array<string, mixed>> $rules The valid pass rules.
	 *
	 * @return float
	 */
	private static function overallPassMark(array $rules): float {
		$overall = array_filter($rules, static fn (array $rule): bool => ($rule['componentId'] ?? null) === null);
		if ($overall === []) {
			return self::DEFAULT_PASS_MARK;
		}

		$last = end($overall);

		return (float) $last['minValue'];
	}//end overallPassMark()

	/**
	 * The plan's pass rules that carry a numeric minimum value, in plan order.
	 *
	 * @param array<string, mixed> $plan The curriculum plan.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function validPassRules(array $plan): array {
		$rules = array_filter(
			(array) ($plan['passRules'] ?? []),
			static fn ($rule): bool => is_array($rule) === true && is_numeric($rule['minValue'] ?? null) === true
		);

		return array_values($rules);
	}//end validPassRules()

	/**
	 * The first planned sitting after now, with its line.
	 *
	 * @param list<array<string, mixed>> $sittings The sittings.
	 * @param DateTimeImmutable          $now      The moment.
	 *
	 * @return array{id: string, label: string}|null
	 */
	private function nextSitting(array $sittings, DateTimeImmutable $now): array|null {
		$best    = null;
		$bestDay = null;
		foreach ($sittings as $sitting) {
			$startsAt = $this->upcomingStart(sitting: $sitting, now: $now);
			if ($this->isEarlier(candidate: $startsAt, best: $bestDay) === true) {
				$best    = $sitting;
				$bestDay = $startsAt;
			}
		}

		if ($best === null || $bestDay === null) {
			return null;
		}

		return ['id' => (string) ($best['id'] ?? ($best['uuid'] ?? '')), 'label' => $this->sittingLine(sitting: $best, day: $bestDay)];
	}//end nextSitting()

	/**
	 * Whether a sitting start beats the best one so far.
	 *
	 * @param DateTimeImmutable|null $candidate The start under test, null when not upcoming.
	 * @param DateTimeImmutable|null $best      The earliest start so far, null before the first.
	 *
	 * @return bool
	 */
	private static function isEarlier(DateTimeImmutable|null $candidate, DateTimeImmutable|null $best): bool {
		if ($candidate === null) {
			return false;
		}

		return $best === null || $candidate < $best;
	}//end isEarlier()

	/**
	 * When a planned sitting starts, if that is after now.
	 *
	 * @param array<string, mixed> $sitting The sitting.
	 * @param DateTimeImmutable    $now     The moment.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function upcomingStart(array $sitting, DateTimeImmutable $now): ?DateTimeImmutable {
		$startsAt = $this->lines->date($sitting['startsAt'] ?? null);
		if (($sitting['lifecycle'] ?? 'planned') !== 'planned' || $startsAt === null || $startsAt <= $now) {
			return null;
		}

		return $startsAt;
	}//end upcomingStart()

	/**
	 * "Volgende: <code> op <day>", or "Volgende: examen op <day>" without a code.
	 *
	 * @param array<string, mixed> $sitting The sitting.
	 * @param DateTimeImmutable    $day     Its day.
	 *
	 * @return string
	 */
	private function sittingLine(array $sitting, DateTimeImmutable $day): string {
		$code   = trim((string) ($sitting['examCode'] ?? ''));
		$onDay  = $this->lines->dayMonth($day);
		if ($code === '') {
			return 'Volgende: examen op ' . $onDay;
		}

		return 'Volgende: ' . $code . ' op ' . $onDay;
	}//end sittingLine()
}//end class
