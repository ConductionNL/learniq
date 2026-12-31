<?php

/**
 * Learniq Grade Formula Evaluator
 *
 * Stateless calculation engine that applies a CurriculumPlan's declared formula
 * over a learner's published GradeEntries to produce a final grade value, a
 * pass/fail verdict, and a per-period/per-component breakdown.
 *
 * ADR-031 legitimate exception: "Calculation engine above schema metadata."
 * The weighted-average / last-attempt / best-of-n / all-must-pass formulas
 * cannot be expressed in JSON-logic; they require iteration over aggregated
 * GradeEntry sets and conditional branching on CurriculumPlan.passRules.
 * Single responsibility: evaluate → return; no state, no audit writes.
 *
 * Consumed by:
 *   - GradeRollupHandler (via ObjectTransitionedEvent)
 *   - FinalGrade x-openregister-calculations engine (referenced by FQCN)
 *
 * @category Grading
 * @package  OCA\Learniq\Grading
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\Learniq\Grading;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\GradeFormulaEvaluatorInterface;
use OCA\Learniq\Support\FindOrNull;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Evaluates CurriculumPlan formulas over a learner's published GradeEntries.
 */
class GradeFormulaEvaluator implements GradeFormulaEvaluatorInterface {
	use FindOrNull;

	private const LEARNIQ_REGISTER = 'learniq';
	private const GRADE_ENTRY_SCHEMA = 'grade-entry';
	private const CURRICULUM_PLAN_SCHEMA = 'curriculum-plan';
	private const GRADE_SCALE_SCHEMA = 'grade-scale';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 * @param GradeAggregationEngine $aggregation Formula reduction + weighted-average arithmetic.
	 * @param GradePassEvaluator $passEvaluator Pass/fail verdict over the aggregated value.
	 * @param GradeScaleRuleReader $scaleRules Reads the rule of a stored GradeScale.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly GradeAggregationEngine $aggregation,
		private readonly GradePassEvaluator $passEvaluator,
		private readonly GradeScaleRuleReader $scaleRules,
	) {
	}//end __construct()

	/**
	 * Evaluate the CurriculumPlan formula for a learner.
	 *
	 * Fetches the CurriculumPlan + its associated GradeScale + all published
	 * GradeEntries for this learner on this plan, then applies the declared
	 * formula to produce a value, a pass/fail verdict, and a breakdown.
	 *
	 * @param string $curriculumPlanId UUID of the CurriculumPlan.
	 * @param string $learnerId Nextcloud user ID of the learner.
	 *
	 * @return array{value: float|null, passed: bool|null, breakdown: array, lastRecomputedAt: string}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-5
	 * @spec openspec/specs/grading/spec.md#requirement-a-plan-satisfied-entirely-by-exemptions-passes
	 * @spec openspec/specs/grading/spec.md#requirement-the-scale-decides-how-a-final-grade-is-rounded-and-whether-it-passes
	 */
	#[\Override]
	public function evaluate(string $curriculumPlanId, string $learnerId): array {
		$plan = $this->fetchPlan(curriculumPlanId: $curriculumPlanId);
		if ($plan === null) {
			return $this->emptyResult();
		}

		$entries = $this->fetchPublishedEntries(
			curriculumPlanId: $curriculumPlanId,
			learnerId: $learnerId
		);

		if (empty($entries) === true) {
			return $this->emptyResult();
		}

		return $this->evaluatePlan(plan: $plan, entries: $entries);

	}//end evaluate()

	/**
	 * Apply the plan's formula to the learner's published entries.
	 *
	 * @param array             $plan    The CurriculumPlan.
	 * @param array<int, array> $entries The learner's published GradeEntries on it.
	 *
	 * @return array{value: float|null, passed: bool|null, breakdown: array, lastRecomputedAt: string}
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-the-scale-decides-how-a-final-grade-is-rounded-and-whether-it-passes
	 */
	private function evaluatePlan(array $plan, array $entries): array {
		$components = $this->aggregation->indexComponents(plan: $plan);
		$scale = $this->fetchScaleRule(gradeScaleId: $plan['gradeScaleId'] ?? null);
		$formula = $plan['formula'] ?? 'weighted-average';
		[$value, $breakdown] = $this->aggregation->applyFormula(formula: $formula, entries: $entries, components: $components);
		$value = $this->roundByScale(value: $value, scale: $scale);
		$facts = ['value' => $value, 'entries' => $entries, 'components' => $components, 'scale' => $scale];

		return [
			'value' => $value,
			'passed' => $this->passVerdict(plan: $plan, facts: $facts),
			'breakdown' => $breakdown,
			'lastRecomputedAt' => (new DateTimeImmutable())->format(\DATE_ATOM),
		];

	}//end evaluatePlan()

	/**
	 * Round a computed value by the scale, before it is compared and before it is stored.
	 *
	 * @param float|null $value The computed value (null when nothing counted).
	 * @param mixed      $scale The plan's GradeScaleRule, or null when it has none.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-the-scale-decides-how-a-final-grade-is-rounded-and-whether-it-passes
	 */
	private function roundByScale(?float $value, mixed $scale): ?float {
		if ($value === null || $scale instanceof GradeScaleRule === false) {
			return $value;
		}

		return $scale->round(value: (float) $value);

	}//end roundByScale()

	/**
	 * The pass/fail verdict over the rounded value.
	 *
	 * @param array                $plan  The CurriculumPlan (formula and passRules).
	 * @param array<string, mixed> $facts The value, entries, components and scale.
	 *
	 * @return bool|null
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-plan-satisfied-entirely-by-exemptions-passes
	 */
	private function passVerdict(array $plan, array $facts): ?bool {
		$scale = $facts['scale'];

		return $this->passEvaluator->evaluatePassed(
			formula: $plan['formula'] ?? 'weighted-average',
			value: $facts['value'],
			entries: $facts['entries'],
			passRules: $plan['passRules'] ?? [],
			passThreshold: $scale?->passThreshold,
			components: $facts['components'],
			scale: $scale
		);

	}//end passVerdict()

	/**
	 * Fetch the CurriculumPlan object.
	 *
	 * @param string $curriculumPlanId UUID.
	 *
	 * @return array|null
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-5
	 */
	private function fetchPlan(string $curriculumPlanId): ?array {
		$obj = $this->systemRead(id: $curriculumPlanId, schema: self::CURRICULUM_PLAN_SCHEMA);

		if ($obj === null) {
			return null;
		}

		return $obj->jsonSerialize();
	}//end fetchPlan()

	/**
	 * Read a plan or scale the roll-up needs, whoever published the grade.
	 *
	 * The roll-up runs inside the publishing teacher's request, and a teacher
	 * may not be allowed to read the curriculum plan: OpenRegister then throws
	 * DoesNotExistException, and that exception stopped every listener after
	 * the roll-up on the same event, so an approved correction was never marked
	 * applied (live pass D9). The read is a system read (the publish itself was
	 * authorised by the transition; nothing read here is returned to the
	 * caller), and an object that is not there reads as null.
	 *
	 * @param string $id     The object UUID.
	 * @param string $schema The schema slug.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity|null
	 *
	 * @spec openspec/specs/governance-four-eyes/spec.md#requirement-second-approver-for-changes-to-approved-data
	 */
	private function systemRead(string $id, string $schema): ?\OCA\OpenRegister\Db\ObjectEntity {
		return $this->findOrNull(
			find: fn () => $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: $schema),
				_rbac: false
			)
		);
	}//end systemRead()

	/**
	 * Fetch all published GradeEntries for this learner on this plan.
	 *
	 * @param string $curriculumPlanId UUID.
	 * @param string $learnerId NC user ID.
	 *
	 * @return array<int, array>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-5
	 */
	private function fetchPublishedEntries(string $curriculumPlanId, string $learnerId): array {
		$results = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::GRADE_ENTRY_SCHEMA,
					'learnerId' => $learnerId,
					'curriculumPlanId' => $curriculumPlanId,
					'lifecycle' => 'published',
				],
			]
		);

		if (empty($results) === true) {
			return [];
		}

		return array_map(
			static function ($obj) {
				if (is_array($obj) === true) {
					return $obj;
				}

				return $obj->jsonSerialize();
			},
			$results
		);

	}//end fetchPublishedEntries()

	/**
	 * The rule of the plan's GradeScale: its pass limit, rounding rule and bands.
	 *
	 * @param string|null $gradeScaleId UUID or null.
	 *
	 * @return GradeScaleRule|null Null when the plan names no scale or it cannot be read.
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-the-scale-decides-how-a-final-grade-is-rounded-and-whether-it-passes
	 */
	private function fetchScaleRule(?string $gradeScaleId): ?GradeScaleRule {
		if ($gradeScaleId === null) {
			return null;
		}

		$obj = $this->systemRead(id: $gradeScaleId, schema: self::GRADE_SCALE_SCHEMA);
		if ($obj === null) {
			return null;
		}

		return $this->scaleRules->fromScale(scale: $obj->jsonSerialize());
	}//end fetchScaleRule()

	/**
	 * Return an empty result (no entries yet).
	 *
	 * @return array{value: null, passed: null, breakdown: array, lastRecomputedAt: string}
	 */
	private function emptyResult(): array {
		return [
			'value' => null,
			'passed' => null,
			'breakdown' => [],
			'lastRecomputedAt' => (new DateTimeImmutable())->format(\DATE_ATOM),
		];

	}//end emptyResult()
}//end class
