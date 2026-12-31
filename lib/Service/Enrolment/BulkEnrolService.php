<?php

/**
 * Learniq Bulk Enrol Service
 *
 * Enrols every learner of a group in one course, on the server. Learners with
 * an open enrolment for the course are skipped. Each new enrolment is created
 * as the caller with source `bulk`, so OpenRegister's create permission and
 * the prerequisite gate still decide per learner; a refusal is reported by
 * learner, not by aborting the rest.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Enrolment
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
 * @spec openspec/specs/enrolment/spec.md#requirement-bulk-enrolment-via-cohort-role-department-or-csv
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Enrolment;

use OCA\Learniq\Kernel\Contracts\BulkEnrolServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use Throwable;

/**
 * Enrol a group in a course.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-bulk-enrolment-via-cohort-role-department-or-csv
 */
class BulkEnrolService implements BulkEnrolServiceInterface {

	private const REGISTER = 'learniq';

	/**
	 * Enrolment states that no longer hold a place.
	 */
	private const CLOSED = ['withdrawn', 'failed', 'completed'];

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
	 * Enrol the learners of a group in a course.
	 *
	 * @param array<string, mixed> $course The course, as the caller reads it.
	 * @param array<string, mixed> $cohort The group, as the caller reads it.
	 *
	 * @return array{enrolled: int, skipped: int, refused: array<int, string>}
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-bulk-enrolment-via-cohort-role-department-or-csv
	 */
	#[\Override]
	public function enrol(array $course, array $cohort): array {
		$outcome  = ['enrolled' => 0, 'skipped' => 0, 'refused' => []];
		$template = $this->enrolmentTemplate(course: $course, cohort: $cohort);
		foreach ($this->learnerIdsOf(cohort: $cohort) as $learnerId) {
			$result = $this->enrolOne(template: $template, learnerId: $learnerId);
			if ($result === 'refused') {
				$outcome['refused'][] = $learnerId;
				continue;
			}

			$outcome[$result]++;
		}

		return $outcome;
	}//end enrol()

	/**
	 * The group's learner ids: strings only, no blanks, each once.
	 *
	 * @param array<string, mixed> $cohort The group.
	 *
	 * @return list<string>
	 */
	private function learnerIdsOf(array $cohort): array {
		$learnerIds = array_filter(
			(array)($cohort['learnerIds'] ?? []),
			static fn (mixed $id): bool => is_string($id) === true && $id !== ''
		);

		return array_values(array_unique($learnerIds));
	}//end learnerIdsOf()

	/**
	 * The enrolment fields every learner of this bulk run shares.
	 *
	 * @param array<string, mixed> $course The course.
	 * @param array<string, mixed> $cohort The group.
	 *
	 * @return array{courseId: string, cohortId: string, source: string, tenant_id: string}
	 */
	private function enrolmentTemplate(array $course, array $cohort): array {
		return [
			'courseId'  => (string)$course['id'],
			'cohortId'  => (string)$cohort['id'],
			'source'    => 'bulk',
			'tenant_id' => (string)($course['tenant_id'] ?? ''),
		];
	}//end enrolmentTemplate()

	/**
	 * Enrol one learner unless an open enrolment exists.
	 *
	 * @param array{courseId: string, cohortId: string, source: string, tenant_id: string} $template  The shared enrolment fields.
	 * @param string                                                                         $learnerId The learner.
	 *
	 * @return string 'skipped' when already enrolled, 'refused' when the store refuses, otherwise 'enrolled'.
	 */
	private function enrolOne(array $template, string $learnerId): string {
		if ($this->hasOpenEnrolment(courseId: $template['courseId'], learnerId: $learnerId) === true) {
			return 'skipped';
		}

		try {
			$this->objectService->saveObject(
				object: ['learnerId' => $learnerId] + $template,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'enrolment'))
			);
		} catch (Throwable $exception) {
			return 'refused';
		}

		return 'enrolled';
	}//end enrolOne()

	/**
	 * Whether the learner already holds an open enrolment for the course.
	 *
	 * @param string $courseId  The course uuid.
	 * @param string $learnerId The learner's Nextcloud user id.
	 *
	 * @return bool
	 */
	private function hasOpenEnrolment(string $courseId, string $learnerId): bool {
		$filters = ['register' => self::REGISTER, 'schema' => 'enrolment', 'courseId' => $courseId, 'learnerId' => $learnerId];
		$rows = $this->objectService->findAll(config: ['filters' => $filters], _rbac: false);

		foreach ($rows as $row) {
			$data = $row;
			if (is_array($row) === false) {
				$data = $row->jsonSerialize();
			}

			if (in_array(($data['lifecycle'] ?? 'pending'), self::CLOSED, true) === false) {
				return true;
			}
		}

		return false;
	}//end hasOpenEnrolment()
}//end class
