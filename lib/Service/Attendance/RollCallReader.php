<?php

/**
 * Learniq Roll Call Reader
 *
 * The OpenRegister reads behind the roll-call: groups, the day's lessons, the
 * saved marks, the pupils' names and the absence reports that cover the day.
 * Every read passes `_rbac: false`: RollCallService has already decided that
 * the caller may see this group, and a coordinator has no read rule on
 * Session or LearnerProfile.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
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
 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

use DateTimeZone;
use OCA\OpenRegister\Service\ObjectService;
use Throwable;

/**
 * Reads what one group's register of one day needs.
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
 */
class RollCallReader {
	use RollCallRows;

	private const REGISTER = 'learniq';

	/**
	 * A group that ended is last year's.
	 */
	private const PAST_LIFECYCLES = ['completed', 'archived'];

	/**
	 * Upper bounds on one read.
	 */
	private const MAX_GROUPS = 500;
	private const MAX_ROWS = 1000;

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
	 * Every current group, sorted by name.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-who-may-open-which-groups-register
	 */
	public function currentCohorts(): array {
		$cohorts = array_filter(
			$this->rows(schema: 'cohort', filters: [], limit: self::MAX_GROUPS),
			static fn (array $row): bool => in_array(($row['lifecycle'] ?? null), self::PAST_LIFECYCLES, true) === false
		);
		usort($cohorts, static fn (array $left, array $right): int => strnatcasecmp((string)($left['name'] ?? ''), (string)($right['name'] ?? '')));

		return $cohorts;
	}//end currentCohorts()

	/**
	 * The teachers of a group: its teacherIds and every teacherAssignments[].teacherId.
	 *
	 * @param array<string, mixed> $cohort The group.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-who-may-open-which-groups-register
	 */
	public function teachersOf(array $cohort): array {
		$ids = (array)($cohort['teacherIds'] ?? []);
		foreach ((array)($cohort['teacherAssignments'] ?? []) as $assignment) {
			if (is_array($assignment) === true) {
				$ids[] = ($assignment['teacherId'] ?? null);
			}
		}

		return array_values(array_filter($ids, static fn ($id): bool => is_string($id) === true && $id !== ''));
	}//end teachersOf()

	/**
	 * The group's lessons on a day, in order, without the cancelled ones.
	 *
	 * The query asks a window around the day and the day itself is decided in
	 * PHP, in the caller's time zone, so a lesson is never matched on the
	 * wrong side of midnight.
	 *
	 * @param string       $cohortId The group.
	 * @param string       $date     The day, `Y-m-d`.
	 * @param DateTimeZone $zone     The caller's time zone.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-day-without-a-lesson-gets-one-when-the-register-is-saved
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function sessionsOn(string $cohortId, string $date, DateTimeZone $zone): array {
		return array_values(
			array_filter(
				$this->sessionsWithCancelledOn(cohortId: $cohortId, date: $date, zone: $zone),
				static fn (array $row): bool => ($row['lifecycle'] ?? null) !== 'cancelled'
			)
		);
	}//end sessionsOn()

	/**
	 * The group's lessons on a day, in order, the cancelled ones too (a mentor's Today names them; a register never does).
	 *
	 * @param string       $cohortId The group.
	 * @param string       $date     The day, `Y-m-d`.
	 * @param DateTimeZone $zone     The caller's time zone.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	private function sessionsWithCancelledOn(string $cohortId, string $date, DateTimeZone $zone): array {
		$day  = new RollCallDayLessons();
		$rows = $this->rows(
			schema: 'session',
			filters: ['cohortId' => $cohortId, 'startsAt' => $day->window(date: $date, zone: $zone)],
			limit: self::MAX_ROWS
		);

		return $day->ofGroup(rows: $rows, cohortId: $cohortId, date: $date, zone: $zone);
	}//end sessionsWithCancelledOn()

	/**
	 * Several groups' lessons on a day, the cancelled ones too, in one paged read instead of one read per group.
	 *
	 * Each group's list is what sessionsWithCancelledOn() gives for it.
	 *
	 * @param list<string> $cohortIds The groups.
	 * @param string       $date      The day, `Y-m-d`.
	 * @param DateTimeZone $zone      The caller's time zone.
	 *
	 * @return array<string, array<int, array<string, mixed>>> Group => its lessons; every asked group is a key.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function sessionsWithCancelledOnMany(array $cohortIds, string $date, DateTimeZone $zone): array {
		$wanted = array_values(array_unique(array_map('strval', $cohortIds)));
		$day    = new RollCallDayLessons();
		$rows   = $this->pagedRows(schema: 'session', field: 'cohortId', values: $wanted, filters: ['startsAt' => $day->window(date: $date, zone: $zone)]);

		$byCohort = [];
		foreach ($wanted as $cohortId) {
			$byCohort[$cohortId] = $day->ofGroup(rows: $rows, cohortId: $cohortId, date: $date, zone: $zone);
		}

		return $byCohort;
	}//end sessionsWithCancelledOnMany()



	/**
	 * The saved marks of a lesson, keyed by pupil.
	 *
	 * @param string|null $sessionId The lesson, or null when the day has none yet.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function recordsOf(?string $sessionId): array {
		if ($sessionId === null) {
			return [];
		}

		$rows = $this->rows(schema: 'attendance-record', filters: ['sessionId' => $sessionId], limit: self::MAX_ROWS);
		return self::marksByPupil(rows: $rows, sessionId: $sessionId);
	}//end recordsOf()

	/**
	 * The marks that record the given pupils absent without notice.
	 *
	 * Read past OpenRegister's rights like every read here: the caller's
	 * access was checked when her groups were chosen (RollCallAccess::cohortsFor),
	 * and only the pupils of those groups are asked for.
	 *
	 * @param list<string> $learnerIds The pupils.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-team-leaders-today-counts-her-pupils-in-four-tiles
	 */
	public function unexcusedOf(array $learnerIds): array {
		if ($learnerIds === []) {
			return [];
		}

		return $this->rows(
			schema: 'attendance-record',
			filters: ['status' => 'absent-unexcused', 'learnerId' => array_values($learnerIds)],
			limit: self::MAX_ROWS
		);
	}//end unexcusedOf()

	/**
	 * The rows of one lesson that name a pupil, keyed by pupil; a later row wins.
	 *
	 * @param array<int, array<string, mixed>> $rows      The rows read.
	 * @param string                           $sessionId The lesson.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function marksByPupil(array $rows, string $sessionId): array {
		$records = [];
		foreach ($rows as $row) {
			$learnerId = (string)($row['learnerId'] ?? '');
			if (($row['sessionId'] ?? null) === $sessionId && $learnerId !== '') {
				$records[$learnerId] = $row;
			}
		}

		return $records;
	}//end marksByPupil()

	/**
	 * The pupils' profiles, keyed by Nextcloud user id.
	 *
	 * @param array<int, string> $learnerIds The pupils.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function profilesOf(array $learnerIds): array {
		if ($learnerIds === []) {
			return [];
		}

		$profiles = [];
		foreach ($this->rows(schema: 'learner-profile', filters: ['ncUserId' => $learnerIds], limit: self::MAX_ROWS) as $row) {
			$userId = (string)($row['ncUserId'] ?? '');
			if (in_array($userId, $learnerIds, true) === true && isset($profiles[$userId]) === false) {
				$profiles[$userId] = $row;
			}
		}

		return $profiles;
	}//end profilesOf()

	/**
	 * The approved or still open absence reports that cover a day, keyed by pupil.
	 * An approved report wins over an open one.
	 *
	 * @param array<int, string> $learnerIds The pupils.
	 * @param string             $date       The day, `Y-m-d`.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-an-approved-absence-report-fills-in-the-register
	 */
	public function reportsOn(array $learnerIds, string $date): array {
		if ($learnerIds === []) {
			return [];
		}

		$reports = [];
		foreach ($this->openOrApprovedReports(learnerIds: $learnerIds) as $row) {
			$learnerId = (string)($row['learnerId'] ?? '');
			if (in_array($learnerId, $learnerIds, true) === false || (new AbsenceReportsOnDay())->covers(report: $row, date: $date) === false) {
				continue;
			}

			$reports = (new AbsenceReportsOnDay())->withReport(reports: $reports, report: $row);
		}

		return $reports;
	}//end reportsOn()

	/**
	 * The allowed leave requests that cover a day, keyed by pupil, in the
	 * shape of an approved absence report: allowed leave reads in the register
	 * as an absence with permission, the way an approved report does.
	 *
	 * @param array<int, string> $learnerIds The pupils.
	 * @param string             $date       The day, `Y-m-d`.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-leave-requests-decided-by-the-school/tasks.md
	 */
	public function allowedLeaveOn(array $learnerIds, string $date): array {
		if ($learnerIds === []) {
			return [];
		}

		$byProfile = $this->learnersByProfile(learnerIds: $learnerIds);
		if ($byProfile === []) {
			return [];
		}

		$leave   = [];
		$filters = ['learnerRef' => array_keys($byProfile), 'lifecycle' => 'allowed'];
		foreach ($this->rows(schema: 'leave-request', filters: $filters, limit: self::MAX_ROWS) as $row) {
			$learnerId = ($byProfile[(string)($row['learnerRef'] ?? '')] ?? null);
			if ($learnerId !== null && self::coversDay(row: $row, date: $date) === true) {
				$leave[$learnerId] ??= (new AbsenceReportsOnDay())->leaveAsReport(row: $row, learnerId: $learnerId);
			}
		}

		return $leave;
	}//end allowedLeaveOn()

	/**
	 * The pupils' user ids keyed by the id of their profile; pupils without a profile are left out.
	 *
	 * @param array<int, string> $learnerIds The pupils.
	 *
	 * @return array<string, string>
	 */
	private function learnersByProfile(array $learnerIds): array {
		$profileIds = array_map(fn (array $profile): string => $this->idOf(row: $profile), $this->profilesOf(learnerIds: $learnerIds));

		return array_map('strval', array_flip(array_filter($profileIds, static fn (string $id): bool => $id !== '')));
	}//end learnersByProfile()

	/**
	 * Whether a leave request is allowed and spans the day.
	 *
	 * @param array<string, mixed> $row  The leave request.
	 * @param string               $date The day, `Y-m-d`.
	 *
	 * @return bool
	 */
	private static function coversDay(array $row, string $date): bool {
		return ($row['lifecycle'] ?? null) === 'allowed' && (new AbsenceReportsOnDay())->spans(row: $row, date: $date) === true;
	}//end coversDay()

	/**
	 * The reports of a day with allowed leave added; an approved report of a pupil stays.
	 *
	 * @param array<string, array<string, mixed>> $reports The absence reports, keyed by pupil.
	 * @param array<string, array<string, mixed>> $leave   The allowed leave, keyed by pupil.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-leave-requests-decided-by-the-school/tasks.md
	 */
	public function withLeave(array $reports, array $leave): array {
		return (new AbsenceReportsOnDay())->withLeave(reports: $reports, leave: $leave);
	}//end withLeave()



	/**
	 * The pupils' absence reports that are approved or still open.
	 *
	 * @param array<int, string> $learnerIds The pupils.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function openOrApprovedReports(array $learnerIds): array {
		return $this->pagedRows(
			schema: 'excuse-request',
			field: 'learnerId',
			values: array_values($learnerIds),
			filters: ['lifecycle' => ['approved', 'submitted']]
		);
	}//end openOrApprovedReports()





	/**
	 * Rows of a learniq schema whose field is one of the values, read whole (RollCallPagedRows).
	 *
	 * @param string               $schema  Schema slug.
	 * @param string               $field   The field the values are matched on.
	 * @param list<string>         $values  The wanted values.
	 * @param array<string, mixed> $filters Further filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function pagedRows(string $schema, string $field, array $values, array $filters): array {
		$objects = (new RollCallPagedRows(objectService: $this->objectService, cap: self::MAX_ROWS))->read(
			scope: ['register' => self::REGISTER, 'schema' => $schema],
			field: $field,
			values: $values,
			filters: $filters
		);

		return array_map(fn ($row): array => $this->toRow(object: $row), $objects);
	}//end pagedRows()

	/**
	 * Rows of a learniq schema, as arrays.
	 *
	 * @param string               $schema  Schema slug.
	 * @param array<string, mixed> $filters Filters; a list is an IN filter.
	 * @param int                  $limit   Upper bound.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, array $filters, int $limit): array {
		$rows = $this->objectService->findAll(
			config: [
				'filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters),
				'limit' => $limit,
			],
			_rbac: false,
			_multitenancy: false
		);

		return array_map(fn ($row): array => $this->toRow(object: $row), array_values($rows));
	}//end rows()

	/**
	 * An OpenRegister result as an array, with its id.
	 *
	 * @param mixed $object An entity or an array.
	 *
	 * @return array<string, mixed>
	 */
	private function toRow(mixed $object): array {
		$row = self::asArray(object: $object);
		if ($row !== [] && isset($row['id']) === false) {
			$row['id'] = $this->idOf(row: $row);
		}

		return $row;
	}//end toRow()

	/**
	 * An array as it is, an entity as its serialisation, anything else as [].
	 *
	 * @param mixed $object An entity or an array.
	 *
	 * @return array<string, mixed>
	 */
	private static function asArray(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		return [];
	}//end asArray()
}//end class
