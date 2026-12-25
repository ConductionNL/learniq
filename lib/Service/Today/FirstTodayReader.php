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
use OCA\Learniq\Service\Attendance\RollCallSessionMarks;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Reads the rows the First today rules count.
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) One read per First today rule, so each tile reads only what it counts.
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
	 * Group ids per IN filter.
	 */
	private const MAX_IN_VALUES = 50;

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
	 * @param bool         $withMarks     Also the saved marks and the reports (false: `records`, `tallies`, `marks` and
	 *                                    `reportRows` stay empty and nothing of them is read).
	 *
	 * @return list<array<string, mixed>> Each `{cohort, sessions, records, tallies, marks, reports, reportRows}`:
	 *                                    `marks` per lesson the saved marks by pupil, `reportRows`
	 *                                    the reports that cover today by pupil.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T1
	 */
	public function groupsToday(TodayContext $context, bool $own, bool $withCancelled, bool $withMarks): array {
		try {
			$cohorts = $this->access->cohortsFor(user: $context->user);
		} catch (RollCallException) {
			return [];
		}

		$uid  = $context->uid();
		$open = [];
		foreach ($cohorts as $cohort) {
			if ($own === true && in_array($uid, $this->reader->teachersOf(cohort: $cohort), true) === false) {
				continue;
			}

			$open[] = $cohort;
		}

		return $this->groupsOf(context: $context, open: $open, with: ['cancelled' => $withCancelled, 'marks' => $withMarks]);
	}//end groupsToday()

	/**
	 * Today's groups of the caller's own mentor group(s): only the cohorts she mentors are read, not every group she may open.
	 *
	 * @param TodayContext $context The caller and now.
	 *
	 * @return list<array<string, mixed>> The same shape as groupsToday(), cancelled lessons included.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function mentorGroupsToday(TodayContext $context): array {
		try {
			$cohorts = $this->access->cohortsFor(user: $context->user);
		} catch (RollCallException) {
			return [];
		}

		$uid  = $context->uid();
		$open = array_values(array_filter($cohorts, static fn (array $cohort): bool => ($cohort['mentorId'] ?? null) === $uid));

		return $this->groupsOf(context: $context, open: $open, with: ['cancelled' => true, 'marks' => true]);
	}//end mentorGroupsToday()

	/**
	 * The lessons, marks and reports of the given cohorts today.
	 *
	 * @param TodayContext                $context The caller and now.
	 * @param list<array<string, mixed>>  $open    The cohorts to read.
	 * @param array{cancelled: bool, marks: bool} $with Whether to keep cancelled lessons and to read marks and reports.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function groupsOf(TodayContext $context, array $open, array $with): array {
		$withCancelled = $with['cancelled'];
		$withMarks     = $with['marks'];
		$today         = $context->today();

		// One lesson read for every group and one report read for all their pupils, not one of each per group.
		$cohortIds = array_map(static fn (array $cohort): string => (string)($cohort['id'] ?? ($cohort['uuid'] ?? '')), $open);
		$sessionsBy = $this->reader->sessionsWithCancelledOnMany(cohortIds: $cohortIds, date: $today, zone: $context->zone());
		$learnersBy = array_map(
			static fn (array $cohort): array => array_values(
				array_filter((array)($cohort['learnerIds'] ?? []), static fn (mixed $id): bool => is_string($id) === true && $id !== '')
			),
			$open
		);
		$allLearners = array_values(array_unique(array_merge([], ...$learnersBy)));
		$allReports  = match (true) {
			$withMarks === false, $allLearners === [] => [],
			default => $this->reader->reportsOn(learnerIds: $allLearners, date: $today),
		};

		$sessionsOf = $this->keptSessions(open: $open, sessionsBy: $sessionsBy, cohortIds: $cohortIds, withCancelled: $withCancelled);

		// One mark read for every lesson of every group, not one per lesson.
		$allMarks = match ($withMarks) {
			false => [],
			default => (new RollCallSessionMarks(objectService: $this->objectService))->marksOf(
				sessionIds: array_map(
					static fn (array $session): string => (string)($session['id'] ?? ($session['uuid'] ?? '')),
					array_merge([], ...$sessionsOf)
				)
			),
		};

		$groups = [];
		foreach ($open as $index => $cohort) {
			// A report is keyed by its pupil, so a group's reports are the ones of its own pupils.
			$reports  = array_intersect_key($allReports, array_flip($learnersBy[$index]));
			$groups[] = ['cohort' => $cohort, 'sessions' => $sessionsOf[$index]]
				+ $this->markFacts(sessions: $sessionsOf[$index], allMarks: $allMarks, withMarks: $withMarks)
				+ ['reports' => count($reports), 'reportRows' => $reports];
		}

		return $groups;
	}//end groupsOf()

	/**
	 * Each group's lessons out of the one batched read, without the cancelled ones unless asked for.
	 *
	 * @param list<array<string, mixed>>                $open          The cohorts.
	 * @param array<string, list<array<string, mixed>>> $sessionsBy    The lessons by cohort id.
	 * @param list<string>                              $cohortIds     The cohort ids, in the order of `$open`.
	 * @param bool                                      $withCancelled Keep the cancelled lessons.
	 *
	 * @return array<int, list<array<string, mixed>>>
	 */
	private function keptSessions(array $open, array $sessionsBy, array $cohortIds, bool $withCancelled): array {
		$sessionsOf = [];
		foreach (array_keys($open) as $index) {
			$sessions = ($sessionsBy[$cohortIds[$index]] ?? []);
			if ($withCancelled === false) {
				$sessions = array_values(array_filter($sessions, static fn (array $row): bool => ($row['lifecycle'] ?? null) !== 'cancelled'));
			}

			$sessionsOf[$index] = $sessions;
		}

		return $sessionsOf;
	}//end keptSessions()

	/**
	 * The mark counts, tallies and marks per lesson of one group; empty when marks are not read.
	 *
	 * @param list<array<string, mixed>>                $sessions  The group's lessons.
	 * @param array<string, array<array-key, array<string, mixed>>> $allMarks  The marks by lesson id.
	 * @param bool                                      $withMarks Whether marks were read.
	 *
	 * @return array{records: array<string, int>, tallies: array<string, mixed>, marks: array<string, array<array-key, array<string, mixed>>>}
	 */
	private function markFacts(array $sessions, array $allMarks, bool $withMarks): array {
		$facts = ['records' => [], 'tallies' => [], 'marks' => []];
		if ($withMarks === false) {
			return $facts;
		}

		foreach ($sessions as $session) {
			$sessionId = (string)($session['id'] ?? ($session['uuid'] ?? ''));
			$marks     = ($allMarks[$sessionId] ?? []);

			$facts['records'][$sessionId] = count($marks);
			$facts['tallies'][$sessionId] = (new LessonFacts())->tally(marks: $marks);
			$facts['marks'][$sessionId]   = $marks;
		}

		return $facts;
	}//end markFacts()

	/**
	 * Today's lessons per group the caller may open, cancelled ones included, without the marks and absence reports.
	 *
	 * For a count that only looks at the lessons themselves: groupsToday() also reads
	 * every lesson's marks and every group's reports, which such a count never uses.
	 *
	 * @param TodayContext $context The caller and now.
	 *
	 * @return list<array{cohort: array<string, mixed>, sessions: list<array<string, mixed>>}>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-team-leaders-today-counts-her-pupils-in-four-tiles
	 */
	public function sessionsTodayWithCancelled(TodayContext $context): array {
		try {
			$cohorts = $this->access->cohortsFor(user: $context->user);
		} catch (RollCallException) {
			return [];
		}

		$ids = array_map(static fn (array $cohort): string => (string)($cohort['id'] ?? ($cohort['uuid'] ?? '')), $cohorts);
		$byCohort = $this->reader->sessionsWithCancelledOnMany(cohortIds: $ids, date: $context->today(), zone: $context->zone());

		$groups = [];
		foreach ($cohorts as $index => $cohort) {
			$groups[] = [
				'cohort'   => $cohort,
				'sessions' => ($byCohort[$ids[$index]] ?? []),
			];
		}

		return $groups;
	}//end sessionsTodayWithCancelled()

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
		$ids = [];
		foreach ($this->groupsToday(context: $context, own: false, withCancelled: true, withMarks: false) as $group) {
			$cancelled = array_filter(
				(array)$group['sessions'],
				static fn (mixed $session): bool => (((array)$session)['lifecycle'] ?? null) === 'cancelled'
			);
			if ($cancelled === []) {
				continue;
			}

			$cohort = (array)$group['cohort'];
			$group['sessions'] = array_values($cancelled);
			$ids[] = (string)($cohort['id'] ?? ($cohort['uuid'] ?? ''));
			$groups[] = $group;
		}

		$teachers = $this->subjectTeachersOfGroups(cohortIds: $ids);
		foreach ($groups as $index => $group) {
			$cohort = (array)$group['cohort'];
			$groups[$index]['subjectTeachers'] = ($teachers[(string)($cohort['id'] ?? ($cohort['uuid'] ?? ''))] ?? []);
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
		return ($this->subjectTeachersOfGroups(cohortIds: [$cohortId])[$cohortId] ?? []);
	}//end subjectTeachersOf()

	/**
	 * The teachers of each course of several groups, from one chunked read of their subject teacher assignments
	 * with the caller's own rights: `cohortId => courseId => uids`. A group without assignments has no entry.
	 *
	 * @param list<string> $cohortIds The groups.
	 *
	 * @return array<string, array<string, list<string>>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function subjectTeachersOfGroups(array $cohortIds): array {
		$wanted = array_values(array_unique(array_filter($cohortIds, static fn (string $id): bool => $id !== '')));
		$teachers = [];
		foreach (array_chunk($wanted, self::MAX_IN_VALUES) as $chunk) {
			foreach ($this->rows(schema: 'subjectteacherassignment', filters: ['cohortId' => $chunk]) as $assignment) {
				$cohortId = (string)($assignment['cohortId'] ?? '');
				$courseId = (string)($assignment['courseId'] ?? '');
				$uid = (string)($assignment['teacherId'] ?? '');
				if (in_array($cohortId, $chunk, true) === true && $courseId !== '' && $uid !== '') {
					$teachers[$cohortId][$courseId][] = $uid;
				}
			}
		}

		return $teachers;
	}//end subjectTeachersOfGroups()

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
