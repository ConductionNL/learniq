<?php

/**
 * Learniq Skills Gap Service
 *
 * Compares the competencies a learner's programmes and roles require against
 * their attainments, and for a cohort counts the learners below the target
 * level per required competency. Read live; nothing is stored.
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
 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\SkillsGapServiceInterface;
use OCA\Learniq\Support\SerialisedRow;
use OCA\Learniq\Support\SystemRowRead;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Required-versus-attained competencies for a learner or a cohort.
 *
 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
 */
class SkillsGapService implements SkillsGapServiceInterface {

	/**
	 * The register the schemas live in.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The most rows read at once.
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
	#[\Override]
	public function forLearner(string $learnerId): array {
		$competencies  = $this->rows(schema: 'competency', filters: []);
		$attained      = $this->attainedRows(learnerId: $learnerId, competencies: $competencies);
		$missing       = $this->missing(competencies: $competencies, attained: $attained);
		$programme     = array_flip($this->programmeRequirements(learnerId: $learnerId));
		$forRoles      = $this->requiredForRoles(competencies: $competencies, roles: $this->rolesOf(learnerId: $learnerId));
		$programmeGaps = array_values(array_filter($missing, static fn (array $row): bool => isset($programme[$row['id']])));
		$roleGaps      = array_values(array_filter($missing, static fn (array $row): bool => isset($forRoles[$row['id']])));
		$lists         = ['programmeGaps' => $programmeGaps, 'roleGaps' => $roleGaps, 'attained' => $attained];

		return ['learnerId' => $learnerId] + $lists + ['counts' => array_map('count', $lists)];
	}//end forLearner()

	/**
	 * The skills gap of one cohort.
	 *
	 * @param string $cohortId The cohort.
	 *
	 * @return array{cohortId: string, cohortName: string, rows: array<int, array{id: string, code: string, title: string, below: int, total: int}>}|null
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-teacher-opens-the-skills-gap-of-a-class
	 */
	#[\Override]
	public function forCohort(string $cohortId): ?array {
		$reader = new SystemRowRead(objects: $this->objectService);
		$cohort = $reader->byId(schema: 'cohort', id: $cohortId);
		if ($cohort === null) {
			return null;
		}

		$learners  = $this->strings(value: $cohort['learnerIds'] ?? []);
		$programme = $reader->byId(schema: 'programme', id: (string)($cohort['programmeId'] ?? ''));
		$required  = array_flip($this->strings(value: $programme['requiredCompetencyIds'] ?? []));
		$reached   = $this->reachedTarget(learners: $learners);

		$rows = $this->cohortRows(required: $required, cohort: ['learners' => $learners, 'reached' => $reached]);

		return ['cohortId' => $cohortId, 'cohortName' => (string)($cohort['name'] ?? ''), 'rows' => $rows];
	}//end forCohort()

	/**
	 * The manager of a learner, from their LearnerProfile.
	 *
	 * @param string $learnerId Nextcloud user id of the learner.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
	 */
	#[\Override]
	public function managerOf(string $learnerId): ?string {
		$manager = (string)($this->profileOf(learnerId: $learnerId)['managerId'] ?? '');
		if ($manager === '') {
			return null;
		}

		return $manager;
	}//end managerOf()

	/**
	 * The learner's attainments at or above their framework's target level, as display rows.
	 *
	 * An attainment below the target level is left out, so the competency stays a gap (a framework
	 * without a target level counts any level as reached).
	 *
	 * @param string                           $learnerId    The learner.
	 * @param array<int, array<string, mixed>> $competencies All competencies.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function attainedRows(string $learnerId, array $competencies): array {
		$index      = array_column(array_map(fn (array $row): array => [$this->idOf(row: $row), $row], $competencies), 1, 0);
		$frameworks = $this->frameworksById();
		$attained   = [];
		foreach ($this->rows(schema: 'competency-attainment', filters: ['learnerId' => $learnerId]) as $row) {
			$framework = $frameworks[(string)($row['frameworkId'] ?? '')] ?? null;
			if ($this->reachesTarget(framework: $framework, levelId: (string)($row['proficiencyLevelId'] ?? '')) === true) {
				$attained[] = $this->attainedRow(attainment: $row, index: $index);
			}
		}

		return $attained;
	}//end attainedRows()

	/**
	 * One attainment as a display row, named from the competency index.
	 *
	 * @param array<string, mixed>                $attainment The CompetencyAttainment row.
	 * @param array<string, array<string, mixed>> $index      The competencies by id.
	 *
	 * @return array<string, string>
	 */
	private function attainedRow(array $attainment, array $index): array {
		$id    = (string)($attainment['competencyId'] ?? '');
		$known = $this->gapRow(competency: $index[$id] ?? ['id' => $id]);

		return ['id' => $id, 'code' => $known['code'], 'title' => $known['title'], 'proficiencyLevelId' => (string)$attainment['proficiencyLevelId']];
	}//end attainedRow()

	/**
	 * The competencies the learner has not attained, as gap rows.
	 *
	 * @param array<int, array<string, mixed>>  $competencies All competencies.
	 * @param array<int, array<string, string>> $attained     The attained rows.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function missing(array $competencies, array $attained): array {
		$attainedIds = array_flip(array_column($attained, 'id'));
		$open        = array_filter($competencies, fn (array $row): bool => isset($attainedIds[$this->idOf(row: $row)]) === false);

		return array_values(array_map(fn (array $row): array => $this->gapRow(competency: $row), $open));
	}//end missing()

	/**
	 * The ids of the competencies required for one of the roles.
	 *
	 * @param array<int, array<string, mixed>> $competencies All competencies.
	 * @param array<int, string>               $roles        The learner's roles.
	 *
	 * @return array<string, bool> The ids as keys.
	 */
	private function requiredForRoles(array $competencies, array $roles): array {
		$ids = [];
		foreach ($competencies as $competency) {
			if (count(array_intersect((array)($competency['requiredForRoles'] ?? []), $roles)) > 0) {
				$ids[$this->idOf(row: $competency)] = true;
			}
		}

		return $ids;
	}//end requiredForRoles()

	/**
	 * The `learner|competency` pairs that reach their framework's target.
	 *
	 * @param array<int, string> $learners The cohort's learners.
	 *
	 * @return array<string, bool>
	 */
	private function reachedTarget(array $learners): array {
		$frameworks = $this->frameworksById();
		$reached    = [];
		foreach ($learners as $learner) {
			foreach ($this->rows(schema: 'competency-attainment', filters: ['learnerId' => $learner]) as $row) {
				$framework = $frameworks[(string)($row['frameworkId'] ?? '')] ?? null;
				if ($this->reachesTarget(framework: $framework, levelId: (string)($row['proficiencyLevelId'] ?? '')) === true) {
					$reached[$learner . '|' . (string)($row['competencyId'] ?? '')] = true;
				}
			}
		}

		return $reached;
	}//end reachedTarget()

	/**
	 * The competency frameworks by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function frameworksById(): array {
		$frameworks = [];
		foreach ($this->rows(schema: 'competency-framework', filters: []) as $framework) {
			$frameworks[$this->idOf(row: $framework)] = $framework;
		}

		return $frameworks;
	}//end frameworksById()

	/**
	 * The required competencies with how many learners are below target, the thinnest first.
	 *
	 * @param array<string, int>                                                $required The required competency ids (as keys).
	 * @param array{learners: array<int, string>, reached: array<string, bool>} $cohort   The learners and the pairs that reach target.
	 *
	 * @return array<int, array{id: string, code: string, title: string, below: int, total: int}>
	 */
	private function cohortRows(array $required, array $cohort): array {
		$rows = [];
		foreach ($this->rows(schema: 'competency', filters: []) as $competency) {
			$id = $this->idOf(row: $competency);
			if (isset($required[$id]) === true) {
				$isBelow = static fn (string $learner): bool => isset($cohort['reached'][$learner . '|' . $id]) === false;
				$below   = count(array_filter($cohort['learners'], $isBelow));
				$gap    = $this->gapRow(competency: $competency);
				$rows[] = ['id' => $id, 'code' => $gap['code'], 'title' => $gap['title'], 'below' => $below, 'total' => count($cohort['learners'])];
			}
		}

		usort($rows, static fn (array $a, array $b): int => [$b['below'], $a['code']] <=> [$a['below'], $b['code']]);

		return $rows;
	}//end cohortRows()

	/**
	 * The competency ids the programmes of the learner's enrolled courses require.
	 *
	 * @param string $learnerId The learner.
	 *
	 * @return array<int, string>
	 */
	private function programmeRequirements(string $learnerId): array {
		$enrolments = $this->rows(schema: 'enrolment', filters: ['learnerId' => $learnerId]);
		$courses    = $this->byIds(schema: 'course', ids: $this->collect(rows: $enrolments, field: 'courseId'));
		$programmes = $this->byIds(schema: 'programme', ids: $this->collect(rows: $courses, field: 'programmeIds'));

		return $this->collect(rows: $programmes, field: 'requiredCompetencyIds');
	}//end programmeRequirements()

	/**
	 * The distinct non-blank strings a field holds across rows; a field is a string or a list of strings.
	 *
	 * @param array<int, array<string, mixed>> $rows  The rows.
	 * @param string                           $field The field.
	 *
	 * @return array<int, string>
	 */
	private function collect(array $rows, string $field): array {
		$found = [];
		foreach ($rows as $row) {
			foreach ($this->strings(value: $row[$field] ?? []) as $value) {
				$found[$value] = true;
			}
		}

		return array_map('strval', array_keys($found));
	}//end collect()

	/**
	 * The rows of one schema with the given ids.
	 *
	 * @param string             $schema The schema slug.
	 * @param array<int, string> $ids    The uuids.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function byIds(string $schema, array $ids): array {
		$reader = new SystemRowRead(objects: $this->objectService);

		return array_values(array_filter(array_map(static fn (string $id): ?array => $reader->byId(schema: $schema, id: $id), $ids)));
	}//end byIds()

	/**
	 * The roles on a learner's profile.
	 *
	 * @param string $learnerId The learner.
	 *
	 * @return array<int, string>
	 */
	private function rolesOf(string $learnerId): array {
		return $this->strings(value: $this->profileOf(learnerId: $learnerId)['roles'] ?? []);
	}//end rolesOf()

	/**
	 * The LearnerProfile of a Nextcloud user, or an empty row.
	 *
	 * @param string $learnerId The learner.
	 *
	 * @return array<string, mixed>
	 */
	private function profileOf(string $learnerId): array {
		return $this->rows(schema: 'learner-profile', filters: ['ncUserId' => $learnerId])[0] ?? [];
	}//end profileOf()

	/**
	 * Whether an attained level reaches the framework's target. Without a known target, any recorded level counts.
	 *
	 * @param array<string, mixed>|null $framework The CompetencyFramework.
	 * @param string                    $levelId   The attained level.
	 *
	 * @return bool
	 */
	private function reachesTarget(?array $framework, string $levelId): bool {
		$orders = $this->levelOrders(framework: $framework);
		$target = ($orders[(string)($framework['targetLevelId'] ?? '')] ?? null);
		if ($levelId === '') {
			return false;
		}

		return $target === null || (isset($orders[$levelId]) === true && $orders[$levelId] >= $target);
	}//end reachesTarget()

	/**
	 * The order of each proficiency level of a framework, by level id.
	 *
	 * @param array<string, mixed>|null $framework The CompetencyFramework.
	 *
	 * @return array<string, float>
	 */
	private function levelOrders(?array $framework): array {
		$orders = [];
		foreach ((array)($framework['proficiencyLevels'] ?? []) as $level) {
			if (is_array($level) === true && is_numeric($level['order'] ?? null) === true) {
				$orders[(string)($level['levelId'] ?? '')] = (float)$level['order'];
			}
		}

		return $orders;
	}//end levelOrders()

	/**
	 * One competency as a gap row.
	 *
	 * @param array<string, mixed> $competency The competency row.
	 *
	 * @return array<string, string>
	 */
	private function gapRow(array $competency): array {
		$id = $this->idOf(row: $competency);

		return ['id' => $id, 'code' => (string)($competency['code'] ?? $id), 'title' => (string)($competency['title'] ?? ''), 'status' => 'Gap'];
	}//end gapRow()

	/**
	 * The id of a serialised row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['uuid'] ?? ''));
	}//end idOf()

	/**
	 * The non-blank strings of a list value; a single string counts as a list of one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int, string>
	 */
	private function strings(mixed $value): array {
		return array_values(array_filter((array)$value, static fn (mixed $item): bool => is_string($item) === true && $item !== ''));
	}//end strings()

	/**
	 * The rows of one schema, as the system, filtered on equal property values.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Property filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		$found = $this->objectService->findAll(
			['filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters), 'limit' => self::READ_LIMIT],
			_rbac: false
		);

		return array_map(static fn (mixed $object): array => (new SerialisedRow())->asArray(object: $object), array_values((array)$found));
	}//end rows()
}//end class
