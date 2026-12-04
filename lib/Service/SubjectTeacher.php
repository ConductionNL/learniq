<?php

/**
 * Learniq SubjectTeacher
 *
 * The teacher of one subject in a pupil's own groups: the subject teacher
 * assignment of an active enrolment's group for that course. Written on her
 * final grade as a readable copy, so her subject page offers "Stuur
 * {teacherName} een bericht" with that teacher chosen in the message form
 * (board vaartveld/Detail).
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;

/**
 * Finds who teaches a pupil one subject, by name and by user id.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
 */
class SubjectTeacher {

	private const REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService Reads the enrolments and the assignments.
	 * @param IUserManager  $users         Names the teacher.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * The teacher copies of a row of a schema: a final grade's subject
	 * teacher, nothing for any other schema.
	 *
	 * @param string               $slug The schema slug.
	 * @param array<string, mixed> $row  The row as it will be stored.
	 *
	 * @return array<string, string|null>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
	 */
	public function copies(string $slug, array $row): array {
		if ($slug !== 'final-grade') {
			return [];
		}

		return $this->ofGrade(row: $row);
	}//end copies()

	/**
	 * The subject teacher of a row that names a pupil (learnerRef) and a
	 * course (courseId): the first assignment of that course to one of her
	 * active groups whose teacher has a display name of their own. Both
	 * null when there is none.
	 *
	 * @param array<string, mixed> $row The row, a final grade.
	 *
	 * @return array{teacherName: string|null, teacherRef: string|null}
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-opens-one-subject-and-reads-what-her-next-test-does
	 */
	public function ofGrade(array $row): array {
		$learnerRef = trim((string)($row['learnerRef'] ?? ''));
		$courseId = trim((string)($row['courseId'] ?? ''));
		if ($learnerRef === '' || $courseId === '') {
			return ['teacherName' => null, 'teacherRef' => null];
		}

		foreach ($this->activeGroups(learnerRef: $learnerRef) as $cohortId) {
			foreach ($this->teachersOf(cohortId: $cohortId, courseId: $courseId) as $uid) {
				$name = $this->nameOf(uid: $uid);
				if ($name !== null) {
					return ['teacherName' => $name, 'teacherRef' => $uid];
				}
			}
		}

		return ['teacherName' => null, 'teacherRef' => null];
	}//end ofGrade()

	/**
	 * The groups of a pupil's active enrolments, each once.
	 *
	 * @param string $learnerRef The learner profile id.
	 *
	 * @return array<int, string>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function activeGroups(string $learnerRef): array {
		$groups = [];
		foreach ($this->rows(schema: 'enrolment', filters: ['learnerRef' => $learnerRef]) as $enrolment) {
			$cohortId = (string)($enrolment['cohortId'] ?? '');
			if (($enrolment['learnerRef'] ?? null) === $learnerRef
				&& ($enrolment['lifecycle'] ?? null) === 'active'
				&& $cohortId !== ''
			) {
				$groups[$cohortId] = true;
			}
		}

		return array_keys($groups);
	}//end activeGroups()

	/**
	 * The teachers a group's subject teacher assignments give a course.
	 *
	 * @param string $cohortId The group.
	 * @param string $courseId The course.
	 *
	 * @return array<int, string>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function teachersOf(string $cohortId, string $courseId): array {
		$uids = [];
		$filters = ['cohortId' => $cohortId, 'courseId' => $courseId];
		foreach ($this->rows(schema: 'subjectteacherassignment', filters: $filters) as $assignment) {
			$uid = (string)($assignment['teacherId'] ?? '');
			if (($assignment['cohortId'] ?? null) === $cohortId && ($assignment['courseId'] ?? null) === $courseId && $uid !== '') {
				$uids[] = $uid;
			}
		}

		return $uids;
	}//end teachersOf()

	/**
	 * A teacher's own display name, or null when they have none.
	 *
	 * @param string $uid The user id.
	 *
	 * @return string|null
	 */
	private function nameOf(string $uid): ?string {
		$name = trim((string)$this->users->getDisplayName($uid));
		if ($name === '' || $name === $uid) {
			return null;
		}

		return $name;
	}//end nameOf()

	/**
	 * The rows of a schema matching some filters, as arrays.
	 *
	 * @param string                $schema  The schema slug.
	 * @param array<string, string> $filters The property filters.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function rows(string $schema, array $filters): array {
		$objects = $this->objectService->findAll(
			config: [
				'filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters),
				'limit'   => 50,
			],
			_rbac: false,
			_multitenancy: false
		);

		$rows = [];
		foreach ($objects as $object) {
			if (is_array($object) === true) {
				$rows[] = $object;
				continue;
			}

			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$rows[] = (array)$object->jsonSerialize();
			}
		}

		return $rows;
	}//end rows()
}//end class
