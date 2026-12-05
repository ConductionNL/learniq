<?php

/**
 * Learniq: reads what a final grade's standing needs, and marks the current one.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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

namespace OCA\Learniq\Service;

use OCA\Learniq\Grading\SubjectStanding;
use OCA\Learniq\Support\ObjectRow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Reads a final grade's curriculum plan and the assignment that tests its
 * next component, so the roll-up can write the standing fields
 * (SubjectStanding) on it. Also keeps `current`: the final grade written last
 * for a learner and a course is the current one, an older plan's (last
 * year's) is not.
 *
 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
 */
class SubjectStandingReader {

	private const REGISTER = 'learniq';

	/**
	 * Turns one OpenRegister result into a plain array.
	 *
	 * @var ObjectRow
	 */
	private readonly ObjectRow $objectRow;

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService OpenRegister object access.
	 * @param LoggerInterface $logger        Logs a read that failed.
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger=new NullLogger(),
	) {
		$this->objectRow = new ObjectRow();
	}//end __construct()

	/**
	 * A final grade about to be written with its standing fields and `current`
	 * added; unchanged when they cannot be read, so the grade is still written.
	 *
	 * @param array<string, mixed> $finalGrade The final grade about to be written.
	 * @param array<string, mixed> $entry      The published grade entry that set off the roll-up.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function stamp(array $finalGrade, array $entry): array {
		$cohortId = ($entry['cohortId'] ?? null);
		if (is_string($cohortId) === false || $cohortId === '') {
			$cohortId = null;
		}

		try {
			return array_merge($finalGrade, $this->fields(finalGrade: $finalGrade, cohortId: $cohortId));
		} catch (Throwable $exception) {
			$this->logger->warning('[SubjectStandingReader] Could not work out what the next test does: {error}', ['error' => $exception->getMessage()]);
		}

		return $finalGrade;
	}//end stamp()

	/**
	 * retireOthers(), logging instead of throwing: the final grade is written already.
	 *
	 * @param string      $learnerId        The learner.
	 * @param string|null $courseId         The course.
	 * @param string      $curriculumPlanId The plan of the final grade that is current.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function retireOthersQuietly(string $learnerId, ?string $courseId, string $curriculumPlanId): void {
		try {
			$this->retireOthers(learnerId: $learnerId, courseId: $courseId, curriculumPlanId: $curriculumPlanId);
		} catch (Throwable $exception) {
			$this->logger->warning('[SubjectStandingReader] Could not mark older final grades as not current: {error}', ['error' => $exception->getMessage()]);
		}
	}//end retireOthersQuietly()

	/**
	 * The label a curriculum plan gives one of its components, or null: a
	 * grade entry's `componentLabel` copy.
	 *
	 * @param mixed $planId      The curriculum plan.
	 * @param mixed $componentId The component.
	 *
	 * @return string|null
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function componentLabel(mixed $planId, mixed $componentId): ?string {
		if (is_string($planId) === false || is_string($componentId) === false || $componentId === '') {
			return null;
		}

		$plan = $this->byId(schema: 'curriculum-plan', id: $planId);
		foreach ((array)($plan['components'] ?? []) as $component) {
			if (is_array($component) === true && ($component['componentId'] ?? null) === $componentId) {
				$label = trim((string)($component['label'] ?? ''));
				if ($label === '') {
					return null;
				}

				return $label;
			}
		}

		return null;
	}//end componentLabel()

	/**
	 * The standing fields of a final grade about to be written, and `current`.
	 *
	 * @param array<string, mixed> $finalGrade The final grade (`curriculumPlanId`, `courseId`, `breakdown`).
	 * @param string|null          $cohortId   The group the grade was given in, to find its test date.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function fields(array $finalGrade, ?string $cohortId): array {
		$plan = $this->byId(schema: 'curriculum-plan', id: (string)($finalGrade['curriculumPlanId'] ?? ''));
		if ($plan === null) {
			return SubjectStanding::EMPTY + ['current' => true];
		}

		$standing = new SubjectStanding();
		$breakdown = (array)($finalGrade['breakdown'] ?? []);
		$componentId = $standing->nextComponentId(breakdown: $breakdown, plan: $plan);
		$dueAt = null;
		if ($componentId !== null) {
			$dueAt = $this->dueAt(courseId: ($finalGrade['courseId'] ?? null), componentId: $componentId, cohortId: $cohortId);
		}

		return $standing->fieldsOf(breakdown: $breakdown, plan: $plan, dueAt: $dueAt) + ['current' => true];
	}//end fields()

	/**
	 * Mark the learner's other final grades of this course as not current.
	 *
	 * @param string      $learnerId        The learner.
	 * @param string|null $courseId         The course.
	 * @param string      $curriculumPlanId The plan of the final grade that is current.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-a-final-grade-says-what-the-next-test-does
	 */
	public function retireOthers(string $learnerId, ?string $courseId, string $curriculumPlanId): void {
		if ($courseId === null || $courseId === '') {
			return;
		}

		$rows = $this->rows(schema: 'final-grade', filters: ['learnerId' => $learnerId, 'courseId' => $courseId], limit: 50);
		foreach ($rows as $row) {
			if (($row['curriculumPlanId'] ?? null) === $curriculumPlanId || ($row['current'] ?? null) === false) {
				continue;
			}

			$row['current'] = false;
			$this->objectService->saveObject(
				object: $row,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'final-grade'))
			);
		}
	}//end retireOthers()

	/**
	 * The earliest due date of an assignment that tests this component, in this group when one is known.
	 *
	 * @param mixed       $courseId    The course.
	 * @param string      $componentId The plan component.
	 * @param string|null $cohortId    The group.
	 *
	 * @return string|null
	 */
	private function dueAt(mixed $courseId, string $componentId, ?string $cohortId): ?string {
		$filters = ['curriculumPlanComponentId' => $componentId];
		if (is_string($courseId) === true && $courseId !== '') {
			$filters['courseId'] = $courseId;
		}

		$dates = [];
		foreach ($this->rows(schema: 'assignment', filters: $filters, limit: 20) as $assignment) {
			if ($this->forGroup(assignment: $assignment, cohortId: $cohortId) === true) {
				$dates[] = $assignment['dueAt'];
			}
		}

		if ($dates === []) {
			return null;
		}

		usort($dates, static fn (string $a, string $b): int => strtotime($a) <=> strtotime($b));
		return $dates[0];
	}//end dueAt()

	/**
	 * Whether an assignment has a due date and is set for this group (or for no group in particular).
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 * @param string|null          $cohortId   The group, if known.
	 *
	 * @return bool
	 */
	private function forGroup(array $assignment, ?string $cohortId): bool {
		if (is_string($assignment['dueAt'] ?? null) === false || $assignment['dueAt'] === '') {
			return false;
		}

		$group = ($assignment['cohortId'] ?? null);
		return $cohortId === null || is_string($group) === false || $group === '' || $group === $cohortId;
	}//end forGroup()

	/**
	 * The object with this id in a learniq schema, or null.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The object id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function byId(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		$config = ['filters' => ['register' => self::REGISTER, 'schema' => $schema], 'ids' => [$id], 'limit' => 1];
		foreach ($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false) as $object) {
			$row = $this->objectRow->asArray(object: $object);
			if (($row['id'] ?? ($row['uuid'] ?? null)) === $id) {
				return $row;
			}
		}

		return null;
	}//end byId()

	/**
	 * Rows of a learniq schema matching field filters.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Field filters.
	 * @param int                  $limit   At most this many.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, array $filters, int $limit): array {
		$objects = $this->objectService->findAll(
			config: ['filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters), 'limit' => $limit],
			_rbac: false,
			_multitenancy: false
		);

		$rows = [];
		foreach ($objects as $object) {
			$row = $this->objectRow->asArray(object: $object);
			if ($this->matches(row: $row, filters: $filters) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rows()

	/**
	 * Whether a row carries every filter value (OpenRegister may ignore an unknown filter).
	 *
	 * @param array<string, mixed> $row     The row.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return bool
	 */
	private function matches(array $row, array $filters): bool {
		foreach ($filters as $field => $value) {
			if (($row[$field] ?? null) !== $value) {
				return false;
			}
		}

		return true;
	}//end matches()
}//end class
