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
		$competencies = $this->rows(schema: 'competency', filters: []);
		$index        = [];
		foreach ($competencies as $competency) {
			$index[$this->idOf(row: $competency)] = $competency;
		}

		$attainedIds = [];
		$attained    = [];
		foreach ($this->rows(schema: 'competency-attainment', filters: ['learnerId' => $learnerId]) as $row) {
			$level = (string)($row['proficiencyLevelId'] ?? '');
			if ($level === '') {
				continue;
			}

			$competencyId = (string)($row['competencyId'] ?? '');
			$attainedIds[$competencyId] = true;
			$attained[] = [
				'id'                 => $competencyId,
				'code'               => (string)($index[$competencyId]['code'] ?? $competencyId),
				'title'              => (string)($index[$competencyId]['title'] ?? ''),
				'proficiencyLevelId' => $level,
			];
		}

		$roles           = $this->rolesOf(learnerId: $learnerId);
		$programmeNeeded = array_flip($this->programmeRequirements(learnerId: $learnerId));
		$programmeGaps   = [];
		$roleGaps        = [];
		foreach ($competencies as $competency) {
			$id = $this->idOf(row: $competency);
			if (isset($attainedIds[$id]) === true) {
				continue;
			}

			if (isset($programmeNeeded[$id]) === true) {
				$programmeGaps[] = $this->gapRow(competency: $competency);
			}

			if (count(array_intersect((array)($competency['requiredForRoles'] ?? []), $roles)) > 0) {
				$roleGaps[] = $this->gapRow(competency: $competency);
			}
		}

		return [
			'learnerId'     => $learnerId,
			'programmeGaps' => $programmeGaps,
			'roleGaps'      => $roleGaps,
			'attained'      => $attained,
			'counts'        => [
				'programmeGaps' => count($programmeGaps),
				'roleGaps'      => count($roleGaps),
				'attained'      => count($attained),
			],
		];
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
		$cohort = (new SystemRowRead(objects: $this->objectService))->byId(schema: 'cohort', id: $cohortId);
		if ($cohort === null) {
			return null;
		}

		$learners    = $this->strings(value: $cohort['learnerIds'] ?? []);
		$programme   = (new SystemRowRead(objects: $this->objectService))->byId(schema: 'programme', id: (string)($cohort['programmeId'] ?? ''));
		$required    = array_flip($this->strings(value: $programme['requiredCompetencyIds'] ?? []));
		$frameworks  = [];
		foreach ($this->rows(schema: 'competency-framework', filters: []) as $framework) {
			$frameworks[$this->idOf(row: $framework)] = $framework;
		}

		$reached = [];
		foreach ($learners as $learner) {
			foreach ($this->rows(schema: 'competency-attainment', filters: ['learnerId' => $learner]) as $row) {
				$framework = $frameworks[(string)($row['frameworkId'] ?? '')] ?? null;
				if ($this->reachesTarget(framework: $framework, levelId: (string)($row['proficiencyLevelId'] ?? '')) === true) {
					$reached[$learner . '|' . (string)($row['competencyId'] ?? '')] = true;
				}
			}
		}

		$rows = [];
		foreach ($this->rows(schema: 'competency', filters: []) as $competency) {
			$id = $this->idOf(row: $competency);
			if (isset($required[$id]) === false) {
				continue;
			}

			$below = count(array_filter($learners, static fn (string $learner): bool => isset($reached[$learner . '|' . $id]) === false));
			$rows[] = [
				'id'    => $id,
				'code'  => (string)($competency['code'] ?? $id),
				'title' => (string)($competency['title'] ?? ''),
				'below' => $below,
				'total' => count($learners),
			];
		}

		usort(
			$rows,
			static function (array $a, array $b): int {
				$byBelow = ($b['below'] <=> $a['below']);
				if ($byBelow !== 0) {
					return $byBelow;
				}

				return strcmp($a['code'], $b['code']);
			}
		);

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
	 * The competency ids the programmes of the learner's enrolled courses require.
	 *
	 * @param string $learnerId The learner.
	 *
	 * @return array<int, string>
	 */
	private function programmeRequirements(string $learnerId): array {
		$reader    = new SystemRowRead(objects: $this->objectService);
		$courseIds = [];
		foreach ($this->rows(schema: 'enrolment', filters: ['learnerId' => $learnerId]) as $enrolment) {
			$courseIds[(string)($enrolment['courseId'] ?? '')] = true;
		}

		$programmeIds = [];
		foreach (array_keys($courseIds) as $courseId) {
			foreach ($this->strings(value: ($reader->byId(schema: 'course', id: (string)$courseId)['programmeIds'] ?? [])) as $programmeId) {
				$programmeIds[$programmeId] = true;
			}
		}

		$required = [];
		foreach (array_keys($programmeIds) as $programmeId) {
			foreach ($this->strings(value: ($reader->byId(schema: 'programme', id: (string)$programmeId)['requiredCompetencyIds'] ?? [])) as $id) {
				$required[$id] = true;
			}
		}

		return array_map('strval', array_keys($required));
	}//end programmeRequirements()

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
		return $this->rows(schema: 'learner-profile', filters: ['ncUserId' => $learnerId], limit: 1)[0] ?? [];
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
		if ($levelId === '') {
			return false;
		}

		$orders = [];
		foreach ((array)($framework['proficiencyLevels'] ?? []) as $level) {
			if (is_array($level) === true && is_numeric($level['order'] ?? null) === true) {
				$orders[(string)($level['levelId'] ?? '')] = (float)$level['order'];
			}
		}

		$target = ($orders[(string)($framework['targetLevelId'] ?? '')] ?? null);
		if ($target === null) {
			return true;
		}

		return isset($orders[$levelId]) === true && $orders[$levelId] >= $target;
	}//end reachesTarget()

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
	 * The non-blank strings of a list value.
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
	 * @param int                  $limit   The most rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, array $filters, int $limit = self::READ_LIMIT): array {
		$found = $this->objectService->findAll(
			['filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters), 'limit' => $limit],
			_rbac: false
		);

		return array_map(static fn (mixed $object): array => (new SerialisedRow())->asArray(object: $object), array_values((array)$found));
	}//end rows()
}//end class
