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

	use PlainRows;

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
	 * The cohort's sessions, with the cancelled ones when asked for.
	 *
	 * @param array<string, mixed> $scope The `cohort`, the `context` and `withCancelled`.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T1
	 */
	private function sessionsOf(array $scope): array {
		if ($scope['withCancelled'] === true) {
			return $this->lessonsWithCancelledOfCohort(cohort: $scope['cohort'], context: $scope['context']);
		}

		return $this->lessonsOfCohort(cohort: $scope['cohort'], context: $scope['context']);
	}//end sessionsOf()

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
	public function groupsToday(TodayContext $context, bool $own, bool $withCancelled): array {
		$today  = $context->today();
		$groups = [];
		foreach ($this->cohortsOf(context: $context, own: $own) as $cohort) {
			$sessions = $this->sessionsOf(scope: compact('cohort', 'context', 'withCancelled'));

			$facts      = $this->sessionFacts(sessions: $sessions);
			$reports    = $this->reportsOfCohort(cohort: $cohort, date: $today);
			$groups[]   = [
				'cohort' => $cohort,
				'sessions' => $sessions,
				'records' => $facts['records'],
				'tallies' => $facts['tallies'],
				'marks' => $facts['marks'],
				'reports' => count($reports),
				'reportRows' => $reports,
			];
		}//end foreach

		return $groups;
	}//end groupsToday()

	/**
	 * The reports that cover the date, for the pupils of a cohort, keyed by pupil.
	 *
	 * @param array<string, mixed> $cohort The cohort.
	 * @param string               $date   The date, Y-m-d.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function reportsOfCohort(array $cohort, string $date): array {
		$learnerIds = array_values(
			array_filter((array)($cohort['learnerIds'] ?? []), static fn (mixed $id): bool => is_string($id) === true && $id !== '')
		);

		return $this->reader->reportsOn(learnerIds: $learnerIds, date: $date);
	}//end reportsOfCohort()

	/**
	 * The cohorts the caller may open, only those she teaches with `$own`; none when she may open no register.
	 *
	 * @param TodayContext $context The caller and now.
	 * @param bool         $own     Only the groups she teaches.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function cohortsOf(TodayContext $context, bool $own): array {
		try {
			$cohorts = $this->access->cohortsFor(user: $context->user);
		} catch (RollCallException) {
			return [];
		}

		if ($own === false) {
			return $cohorts;
		}

		$uid = $context->uid();
		return array_values(array_filter($cohorts, fn (array $cohort): bool => in_array($uid, $this->reader->teachersOf(cohort: $cohort), true) === true));
	}//end cohortsOf()

	/**
	 * A cohort's lessons today, with the cancelled ones on request.
	 *
	 * @param array<string, mixed> $cohort  The cohort.
	 * @param TodayContext         $context The caller and now.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function lessonsOfCohort(array $cohort, TodayContext $context): array {
		$cohortId = (string)($cohort['id'] ?? ($cohort['uuid'] ?? ''));

		return $this->reader->sessionsOn(cohortId: $cohortId, date: $context->today(), zone: $context->zone());
	}//end lessonsOfCohort()

	/**
	 * A cohort's lessons today including the cancelled ones.
	 *
	 * @param array<string, mixed> $cohort  The cohort.
	 * @param TodayContext         $context The caller and now.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function lessonsWithCancelledOfCohort(array $cohort, TodayContext $context): array {
		$cohortId = (string)($cohort['id'] ?? ($cohort['uuid'] ?? ''));

		return $this->reader->sessionsWithCancelledOn(cohortId: $cohortId, date: $context->today(), zone: $context->zone());
	}//end lessonsWithCancelledOfCohort()

	/**
	 * Per lesson the number of saved marks, their tally and the marks themselves.
	 *
	 * @param list<array<string, mixed>> $sessions The cohort's lessons today.
	 *
	 * @return array{records: array<string, int>, tallies: array<string, mixed>, marks: array<string, mixed>}
	 */
	private function sessionFacts(array $sessions): array {
		$records        = [];
		$tallies        = [];
		$marksBySession = [];
		foreach ($sessions as $session) {
			$sessionId = (string)($session['id'] ?? ($session['uuid'] ?? ''));
			$marks     = $this->reader->recordsOf(sessionId: $sessionId);

			$records[$sessionId]        = count($marks);
			$tallies[$sessionId]        = (new LessonFacts())->tally(marks: $marks);
			$marksBySession[$sessionId] = $marks;
		}

		return ['records' => $records, 'tallies' => $tallies, 'marks' => $marksBySession];
	}//end sessionFacts()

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
			$row = $this->plainRow(object: $object);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rows()

}//end class
