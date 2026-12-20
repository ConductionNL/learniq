<?php

/**
 * Learniq First Today Reader
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The OpenRegister reads behind the First today card. The groups and their
 * registers go through the roll-call's own reads, so a teacher reads only the
 * groups she teaches (RollCallAccess) and the head every current group. Every
 * other read runs with the caller's own rights, so the card counts only rows
 * the caller may read.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Attendance\RollCallAccess;
use OCA\Learniq\Service\Attendance\RollCallException;
use OCA\Learniq\Service\Attendance\RollCallReader;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Reads the rows the First today rules count.
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
 */
class FirstTodayReader {

	/**
	 * The register every read targets.
	 *
	 * @var string
	 */
	private const REGISTER = 'learniq';

	/**
	 * The most rows one read asks for.
	 *
	 * @var int
	 */
	private const MAX_ROWS = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectService  $objectService OpenRegister object access.
	 * @param RollCallAccess $access        Who may open which group, the time zone and today.
	 * @param RollCallReader $reader        The groups, their lessons, marks and absence reports.
	 * @param ITimeFactory   $time          The clock.
	 * @param IUserManager   $users         Names a staff member her row does not.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly RollCallAccess $access,
		private readonly RollCallReader $reader,
		private readonly ITimeFactory $time,
		private readonly ?IUserManager $users=null,
	) {
	}//end __construct()

	/**
	 * The caller and now, in her time zone.
	 *
	 * @param IUser $user The caller.
	 *
	 * @return TodayContext
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T1
	 */
	public function contextFor(IUser $user): TodayContext {
		$now = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($this->access->zone(user: $user));

		return new TodayContext(user: $user, now: $now);
	}//end contextFor()

	/**
	 * Today's groups with their lessons, saved marks per lesson and absence reports.
	 *
	 * With `$own` only the groups the caller teaches; otherwise every group
	 * she may open (all current groups for school-wide staff). A caller who
	 * may open no register gets no groups.
	 *
	 * @param TodayContext $context       The caller and now.
	 * @param bool         $own           Only the groups she teaches.
	 * @param bool         $withCancelled Also the cancelled lessons (Today in my mentor group).
	 *
	 * @return list<array<string, mixed>> Each `{cohort, sessions, records, tallies, marks, reports, reportRows}`:
	 *                                    `marks` per lesson the saved marks by pupil, `reportRows`
	 *                                    the reports that cover today by pupil.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T1
	 */
	public function groupsToday(TodayContext $context, bool $own, bool $withCancelled=false): array {
		try {
			$cohorts = $this->access->cohortsFor(user: $context->user);
		} catch (RollCallException) {
			return [];
		}

		$uid = $context->uid();
		$today = $context->today();
		$groups = [];
		foreach ($cohorts as $cohort) {
			if ($own === true && in_array($uid, $this->reader->teachersOf(cohort: $cohort), true) === false) {
				continue;
			}

			$cohortId = (string)($cohort['id'] ?? ($cohort['uuid'] ?? ''));
			$sessions = $this->reader->sessionsOn(cohortId: $cohortId, date: $today, zone: $context->zone(), withCancelled: $withCancelled);
			$marks = $this->marksOf(sessions: $sessions);
			$reports = $this->reader->reportsOn(learnerIds: self::learnerIdsOf(cohort: $cohort), date: $today);
			$groups[] = array_merge(
				['cohort' => $cohort, 'sessions' => $sessions],
				$marks,
				['reports' => count($reports), 'reportRows' => $reports]
			);
		}//end foreach

		return $groups;
	}//end groupsToday()

	/**
	 * The saved marks of each lesson: their count, their tally and the marks themselves, by lesson id.
	 *
	 * @param array<int, array<string, mixed>> $sessions Today's lessons of one group.
	 *
	 * @return array{records: array<string, int>, tallies: array<string, mixed>, marks: array<string, mixed>}
	 */
	private function marksOf(array $sessions): array {
		$read = ['records' => [], 'tallies' => [], 'marks' => []];
		foreach ($sessions as $session) {
			$sessionId = (string)($session['id'] ?? ($session['uuid'] ?? ''));
			$marks = $this->reader->recordsOf(sessionId: $sessionId);
			$read['records'][$sessionId] = count($marks);
			$read['tallies'][$sessionId] = LessonsToday::tally(marks: $marks);
			$read['marks'][$sessionId] = $marks;
		}

		return $read;
	}//end marksOf()

	/**
	 * The non-empty learner ids of a group.
	 *
	 * @param array<string, mixed> $cohort The group.
	 *
	 * @return list<string>
	 */
	private static function learnerIdsOf(array $cohort): array {
		return array_values(
			array_filter((array)($cohort['learnerIds'] ?? []), static fn (mixed $id): bool => is_string($id) === true && $id !== '')
		);
	}//end learnerIdsOf()

	/**
	 * Today's groups the caller may open that have a cancelled lesson today, each with its subject teachers.
	 *
	 * @param TodayContext $context The caller and now.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
	 */
	public function droppedGroupsToday(TodayContext $context): array {
		$groups = [];
		foreach ($this->groupsToday(context: $context, own: false, withCancelled: true) as $group) {
			$cancelled = array_filter(
				(array)$group['sessions'],
				static fn (mixed $session): bool => (((array)$session)['lifecycle'] ?? null) === 'cancelled'
			);
			if ($cancelled === []) {
				continue;
			}

			$cohort = (array)$group['cohort'];
			$group['sessions'] = array_values($cancelled);
			$group['subjectTeachers'] = $this->subjectTeachersOf(cohortId: (string)($cohort['id'] ?? ($cohort['uuid'] ?? '')));
			$groups[] = $group;
		}

		return $groups;
	}//end droppedGroupsToday()

	/**
	 * The teachers of each course of a group, from its subject teacher
	 * assignments read with the caller's own rights: `courseId => uids`.
	 *
	 * @param string $cohortId The group.
	 *
	 * @return array<string, list<string>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function subjectTeachersOf(string $cohortId): array {
		$teachers = [];
		foreach ($this->rows(schema: 'subjectteacherassignment', filters: ['cohortId' => $cohortId]) as $assignment) {
			$courseId = (string)($assignment['courseId'] ?? '');
			$uid = (string)($assignment['teacherId'] ?? '');
			if (($assignment['cohortId'] ?? null) === $cohortId && $courseId !== '' && $uid !== '') {
				$teachers[$courseId][] = $uid;
			}
		}

		return $teachers;
	}//end subjectTeachersOf()

	/**
	 * The pupils' profiles, keyed by user id, read with the caller's own rights.
	 *
	 * @param list<string> $learnerIds The pupils.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
	 */
	public function profilesOf(array $learnerIds): array {
		return $this->reader->profilesOf(learnerIds: $learnerIds);
	}//end profilesOf()

	/**
	 * What the signals of a mentor's pupils are made of, read with the caller's own rights: their attendance
	 * flags, current final grades, absence reports, dossier notes and support requests.
	 *
	 * @param list<string> $learnerIds The pupils.
	 *
	 * @return array<string, list<array<string, mixed>>> `flags`, `finalGrades`, `reports`, `notes`, `supportRequests`.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 */
	public function signalSources(array $learnerIds): array {
		if ($learnerIds === []) {
			return ['flags' => [], 'finalGrades' => [], 'reports' => [], 'notes' => [], 'supportRequests' => []];
		}

		$mine = ['learnerId' => $learnerIds];
		return [
			'flags' => $this->rows(schema: 'attendance-flag', filters: $mine),
			'finalGrades' => $this->rows(schema: 'final-grade', filters: $mine + ['current' => true]),
			'reports' => $this->rows(schema: 'excuse-request', filters: $mine),
			'notes' => $this->rows(schema: 'dossier-note', filters: $mine),
			'supportRequests' => $this->rows(schema: 'support-request', filters: $mine),
		];
	}//end signalSources()

	/**
	 * The marks that record these pupils absent without notice, for the pupils of groups the caller may
	 * open (groupsToday()); read as the register reads them.
	 *
	 * @param list<string> $learnerIds The pupils.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-team-leaders-today-counts-her-pupils-in-four-tiles
	 */
	public function unexcusedOf(array $learnerIds): array {
		return $this->reader->unexcusedOf(learnerIds: $learnerIds);
	}//end unexcusedOf()

	/**
	 * Staff rows keyed by Nextcloud user id, read with the caller's own rights. The staff schema declares no
	 * `name`, so OpenRegister keeps none: a row without one is named by the account's display name.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 */
	public function staffByUser(): array {
		$staff = [];
		foreach ($this->rows(schema: 'staff') as $row) {
			$uid = (string)($row['ncUserId'] ?? '');
			if ($uid === '') {
				continue;
			}

			if (trim((string)($row['name'] ?? '')) === '' && $this->users !== null) {
				$row['name'] = (string)($this->users->getDisplayName($uid) ?? '');
			}

			$staff[$uid] = $row;
		}

		return $staff;
	}//end staffByUser()

	/**
	 * The name and group of pupils by their profile ids, keyed by id: only `fullName`, `givenName`, `familyName`
	 * and `groupLabel`.
	 *
	 * Read without the caller's rights on purpose, and only for profiles that a record she could read points at
	 * (a leave request's `learnerRef`): a teamleider decides leave but may not read a pupil's profile, with its
	 * address and medical lines, and the request she decides must still say whose it is. Nothing else of the
	 * profile leaves this method.
	 *
	 * @param list<string> $ids The profile ids.
	 *
	 * @return array<string, array{fullName: string, givenName: string, familyName: string, groupLabel: string}>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
	 */
	public function pupilNamesOf(array $ids): array {
		$ids = array_values(array_unique(array_filter($ids, static fn ($id): bool => is_string($id) === true && $id !== '')));
		if ($ids === []) {
			return [];
		}

		$found = $this->objectService->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => 'learner-profile'],
				'ids'     => $ids,
				'limit'   => count($ids),
			],
			_rbac: false
		);

		$names = [];
		foreach ($found as $object) {
			$row = self::rowArray(object: $object);
			$id  = (string)($row['id'] ?? ($row['uuid'] ?? ($row['@self']['id'] ?? '')));
			if ($id !== '' && in_array($id, $ids, true) === true) {
				$names[$id] = self::nameRow(row: $row);
			}
		}

		return $names;
	}//end pupilNamesOf()

	/**
	 * An object read as an array, or an empty array for anything that is not one.
	 *
	 * @param mixed $object One element of a find-all answer.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowArray(mixed $object): array {
		$row = $object;
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$row = $object->jsonSerialize();
		}

		if (is_array($row) === false) {
			return [];
		}

		return $row;
	}//end rowArray()

	/**
	 * The four name fields of a learner profile row.
	 *
	 * @param array<string, mixed> $row The profile row.
	 *
	 * @return array{fullName: string, givenName: string, familyName: string, groupLabel: string}
	 */
	private static function nameRow(array $row): array {
		return [
			'fullName'   => (string)($row['fullName'] ?? ''),
			'givenName'  => (string)($row['givenName'] ?? ''),
			'familyName' => (string)($row['familyName'] ?? ''),
			'groupLabel' => (string)($row['groupLabel'] ?? ''),
		];
	}//end nameRow()

	/**
	 * The name and group of pupils by their Nextcloud user ids, keyed by user id: only `fullName`, `givenName`,
	 * `familyName` and `groupLabel`.
	 *
	 * Read without the caller's rights on purpose, and only for pupils that a record she could read points at
	 * (an attendance flag's `learnerId`): a teamleider sees which pupils the school must report but may not read
	 * a pupil's profile. Nothing else of the profile leaves this method.
	 *
	 * @param list<string> $userIds The pupils' user ids.
	 *
	 * @return array<string, array{fullName: string, givenName: string, familyName: string, groupLabel: string}>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
	 */
	public function pupilNamesByUser(array $userIds): array {
		$userIds = array_values(array_unique(array_filter($userIds, static fn ($id): bool => is_string($id) === true && $id !== '')));
		if ($userIds === []) {
			return [];
		}

		$found = $this->objectService->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => 'learner-profile', 'ncUserId' => $userIds],
				'limit'   => count($userIds),
			],
			_rbac: false
		);

		$names = [];
		foreach ($found as $object) {
			$row    = self::rowArray(object: $object);
			$userId = (string)($row['ncUserId'] ?? '');
			if ($userId !== '' && in_array($userId, $userIds, true) === true && isset($names[$userId]) === false) {
				$names[$userId] = self::nameRow(row: $row);
			}
		}

		return $names;
	}//end pupilNamesByUser()

	/**
	 * Rows of a schema, read with the caller's own rights.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Field filters.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
	 */
	public function rows(string $schema, array $filters=[]): array {
		$found = $this->objectService->findAll(
			config: [
				'filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters),
				'limit' => self::MAX_ROWS,
			]
		);

		$rows = [];
		foreach ($found as $object) {
			$row = $object;
			if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
				$row = $object->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rows()
}//end class
