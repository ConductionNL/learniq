<?php

/**
 * Learniq First Today Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The First today card of the signed-in user: her role on Today (from her
 * primary role, the school kind and the view she switched to), and the first
 * rule of that role's ordered list that has a row, with what the card names.
 * Each rule's reads are made only when the rules before it found nothing.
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
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Kernel\Contracts\SegmentServiceInterface;
use OCP\IL10N;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers the First today card for a user.
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
 */
class FirstTodayService {

	/**
	 * The ordered rules per role.
	 *
	 * @var FirstTodayRules
	 */
	private readonly FirstTodayRules $rules;

	/**
	 * What each rule counts for a caller.
	 *
	 * @var FirstTodayProbe
	 */
	private readonly FirstTodayProbe $probe;

	/**
	 * The role tiles on Today.
	 *
	 * @var TodayTiles
	 */
	private readonly TodayTiles $tiles;

	/**
	 * Constructor.
	 *
	 * @param DashboardRoleServiceInterface $roles    The user's primary role.
	 * @param SegmentServiceInterface       $segments The school kind.
	 * @param FirstTodayReader              $reader   The reads behind each rule, and the clock.
	 * @param LoggerInterface               $logger   Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DashboardRoleServiceInterface $roles,
		private readonly SegmentServiceInterface $segments,
		private readonly FirstTodayReader $reader,
		private readonly LoggerInterface $logger,
	) {
		$this->rules = new FirstTodayRules();
		$this->probe = new FirstTodayProbe(reader: $reader);
		$this->tiles = new TodayTiles(reader: $reader, probe: $this->probe);
	}//end __construct()

	/**
	 * The user's First today card, or null when it could not be read.
	 *
	 * @param IUser  $user The caller.
	 * @param string $view The view asked for: '' or `mentor`.
	 *
	 * @return array<string, mixed>|null `role` (null when Today has no card for her), `rule` (null when nothing
	 *                                   is first), `count` (0 when nothing is first) and the winning rule's facts.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-a-mentor-switches-today-to-her-mentor-class
	 */
	public function cardFor(IUser $user, string $view=''): ?array {
		try {
			return $this->forUser(user: $user, view: $view);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] The First today card could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end cardFor()

	/**
	 * The user's First today card.
	 *
	 * @param IUser  $user The caller.
	 * @param string $view The view asked for: '' or `mentor`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
	 */
	public function forUser(IUser $user, string $view=''): array {
		$role = $this->roleOf(user: $user, view: $view);
		if ($role === null) {
			return ['role' => null, 'rule' => null, 'count' => 0];
		}

		$context = $this->reader->contextFor(user: $user);
		$first = $this->rules->first(
			role: $role,
			probe: fn (string $rule): ?array => $this->probe->facts(rule: $rule, context: $context)
		);

		return ($first ?? ['role' => $role, 'rule' => null, 'count' => 0]);
	}//end forUser()

	/**
	 * The user's role tiles on Today, or null when they could not be read.
	 *
	 * @param IUser  $user The caller.
	 * @param string $view The view asked for: '' or `mentor`.
	 *
	 * @return array<string, mixed>|null `role` (null when Today has no card for her), `tiles`, each
	 *                                   `{id, count, ...}`, and `byTile`, the same tiles keyed for the manifest.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T4
	 */
	public function tilesFor(IUser $user, string $view=''): ?array {
		try {
			$role = $this->roleOf(user: $user, view: $view);
			if ($this->tiles->hasTiles(role: $role) === false) {
				return ['role' => $role, 'tiles' => [], 'byTile' => []];
			}

			$tiles = $this->tiles->forRole(
				role: (string)$role,
				context: $this->reader->contextFor(user: $user),
				segment: $this->segments->currentSegment()
			);
			return ['role' => $role, 'tiles' => $tiles, 'byTile' => $this->tiles->byTile(tiles: $tiles)];
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] The tiles on Today could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end tilesFor()

	/**
	 * The signed-in teacher's own lessons of today, for My lessons today.
	 *
	 * Null when the read failed, so the page says so instead of showing an
	 * empty day.
	 *
	 * @param IUser $user The teacher.
	 * @param IL10N $l10n The teacher's language.
	 *
	 * @return array{lessons: list<array<string, mixed>>}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function lessonsFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$groups = $this->ownGroups(context: $context);

			return [
				'lessons' => (new LessonsToday(l10n: $l10n))->rows(
					groups: $groups,
					uid: $context->uid(),
					now: $context->now,
					tests: $this->testsBySession()
				),
			];
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] My lessons today could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end lessonsFor()

	/**
	 * Per lesson id the title of the test it holds: a published assignment on that lesson that counts in a plan
	 * (curriculumPlanComponentId), as the vo set writes 'SO woordjes unit 2' on the 4th hour.
	 *
	 * @return array<string, string>
	 */
	private function testsBySession(): array {
		$tests = [];
		foreach ($this->reader->rows(schema: 'assignment', filters: ['lifecycle' => 'published']) as $assignment) {
			$assignment = (array)$assignment;
			$sessionId  = (string)($assignment['sessionId'] ?? '');
			$title      = (string)($assignment['title'] ?? '');
			if ($sessionId === '' || $title === '' || (string)($assignment['curriculumPlanComponentId'] ?? '') === '') {
				continue;
			}

			$tests[$sessionId] = ($tests[$sessionId] ?? $title);
		}

		return $tests;
	}//end testsBySession()

	/**
	 * The hand-ins the signed-in teacher has to mark, per assignment of hers, for Marking.
	 *
	 * Null when the read failed, so the page says so instead of showing nothing to mark.
	 *
	 * @param IUser $user The teacher.
	 * @param IL10N $l10n The teacher's language.
	 *
	 * @return array{rows: list<array<string, mixed>>, toMark: int, assignments: int, arrivedToday: int, arrivedLine: string}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
	 */
	public function reviewFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$groups = $this->ownGroups(context: $context);

			$assignments = array_merge(
				$this->reader->rows(schema: 'assignment', filters: ['lifecycle' => 'published']),
				$this->reader->rows(schema: 'assignment', filters: ['lifecycle' => 'closed'])
			);
			$submissions = [];
			foreach (['submitted', 'late', 'returned'] as $lifecycle) {
				$submissions = array_merge($submissions, $this->reader->rows(schema: 'submission', filters: ['lifecycle' => $lifecycle]));
			}

			// Hand-ins allocated to her as a marker (double marking) count too; their marks and
			// groups are read only when there are such hand-ins.
			$uid     = $context->uid();
			$marks   = [];
			$cohorts = [];
			$review   = new ReviewToday(l10n: $l10n);
			$asMarker = array_filter($submissions, static fn (array $row): bool => $review->namesMarker(submission: $row, uid: $uid));
			if ($asMarker !== []) {
				$marks = $this->reader->rows(schema: 'submission-mark', filters: ['markerId' => $uid, 'lifecycle' => 'submitted']);
				foreach ($this->reader->rows(schema: 'cohort') as $cohort) {
					$cohorts[(string)($cohort['id'] ?? ($cohort['uuid'] ?? ''))] = $cohort;
				}
			}

			return $review->rows(
				assignments: $assignments,
				submissions: $submissions,
				groups: $groups,
				uid: $uid,
				now: $context->now,
				marks: $marks,
				cohorts: $cohorts
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] Marking could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end reviewFor()

	/**
	 * The pupils absent in the signed-in teacher's lessons of today, with why, for Absent in my lessons.
	 *
	 * Null when the read failed, so the page says so instead of showing nobody absent.
	 *
	 * @param IUser $user The teacher.
	 * @param IL10N $l10n The teacher's language.
	 *
	 * @return array{rows: list<array<string, mixed>>, absent: int, pupils: int, pupilsLine: string}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
	 */
	public function absentFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$groups = $this->ownGroups(context: $context);
			$learnerIds = [];
			foreach ($groups as $group) {
				foreach ((array)(((array)($group['cohort'] ?? []))['learnerIds'] ?? []) as $learnerId) {
					if (is_string($learnerId) === true && $learnerId !== '') {
						$learnerIds[$learnerId] = $learnerId;
					}
				}
			}

			return (new AbsentToday(l10n: $l10n))->rows(
				groups: $groups,
				profiles: $this->reader->profilesOf(learnerIds: array_values($learnerIds)),
				uid: $context->uid(),
				now: $context->now
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] Absent in my lessons could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end absentFor()

	/**
	 * The leave requests that wait for a decision, for a head's Today (board vaartveld/LqRoleC, Verlofaanvragen).
	 *
	 * Read with the reader's own rights, so only a reader who may decide leave (the directeur, the teamleider)
	 * gets rows. Null when the read failed, so the page says so instead of showing no requests.
	 *
	 * @param IUser $user The reader.
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return array{rows: list<array<string, string>>, waiting: int}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
	 */
	public function leaveFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context  = $this->reader->contextFor(user: $user);
			$requests = $this->reader->rows(schema: 'leave-request', filters: ['lifecycle' => 'submitted']);
			$pupils   = array_map(static fn (array $request): string => (string)($request['learnerRef'] ?? ''), $requests);

			return (new LeaveToDecide(l10n: $l10n))->rows(
				requests: $requests,
				profiles: $this->reader->pupilNamesOf(ids: $pupils),
				zone: $context->zone()
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] The leave requests on Today could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end leaveFor()

	/**
	 * The lessons of today that are cancelled, one row per teacher, for a head's Today (board vaartveld/LqRoleC,
	 * Lesuitval vandaag).
	 *
	 * Read with the reader's own rights over every group she may open, so a head reads the whole school and a
	 * teacher only her own groups. Null when the read failed, so the page says so instead of showing no lessons.
	 *
	 * @param IUser $user The reader.
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return array{rows: list<array<string, string|int>>, hours: int, teachers: int}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
	 */
	public function droppedFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);

			return (new LessonsDroppedToday(l10n: $l10n))->rows(
				groups: $this->reader->droppedGroupsToday(context: $context),
				staff: $this->reader->staffByUser()
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] The lessons cancelled today could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end droppedFor()

	/**
	 * The pupils the school must still report to the attendance officer, for a head's Today (board
	 * vaartveld/LqRoleC, Te melden bij leerplicht).
	 *
	 * The attendance flags are read with the reader's own rights; the pupils' names and groups without them (only
	 * those four fields, only for the flags she could read). Null when the read failed, so the page says so instead
	 * of showing nobody.
	 *
	 * @param IUser $user The reader.
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return array{rows: list<array<string, mixed>>, pupils: int}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
	 */
	public function toReportFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$flags   = $this->reader->rows(schema: 'attendance-flag', filters: ['lifecycle' => ['open', 'in-handling']]);
			$pupils  = array_map(static fn (array $flag): string => (string)($flag['learnerId'] ?? ''), $flags);

			return (new AbsenceToReport(l10n: $l10n))->rows(
				flags: $flags,
				pupils: $this->reader->pupilNamesByUser(userIds: $pupils),
				staff: $this->reader->staffByUser(),
				zone: $context->zone()
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] The pupils to report on Today could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end toReportFor()

	/**
	 * Absence and results per year of a programme, for a head's Today (board vaartveld/LqRoleC, Afwezigheid en
	 * resultaten per leerjaar).
	 *
	 * Over the groups the reader may open (as the head's tiles count them): present today, lesson hours without
	 * notice over four weeks, the average of the current final grades and the pupils with three or more
	 * insufficient final grades. Null when the read failed.
	 *
	 * @param IUser $user The reader.
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return array{rows: list<array<string, mixed>>}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
	 */
	public function perYearFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context    = $this->reader->contextFor(user: $user);
			$groups     = $this->probe->groups(context: $context, own: false);
			$pupils     = (new MentorGroupFacts())->pupils(groups: $groups);
			$programmes = [];
			foreach ($this->reader->rows(schema: 'programme') as $programme) {
				$programmes[(string)($programme['id'] ?? ($programme['uuid'] ?? ''))] = $programme;
			}

			return (new YearOverview(l10n: $l10n))->rows(
				groups: $groups,
				programmes: $programmes,
				unexcused: $this->reader->unexcusedOf(learnerIds: array_map('strval', array_keys($pupils))),
				finalGrades: $this->reader->rows(schema: 'final-grade', filters: ['current' => true]),
				fails: $this->reader->rows(schema: 'final-grade', filters: ['passed' => false]),
				now: $context->now
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] Absence and results per year could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end perYearFor()

	/**
	 * The lessons of today of the groups the signed-in mentor mentors that she should know about, for Today in my
	 * mentor group: the ones she teaches, cancelled ones, moved ones and ones a substitute teaches.
	 *
	 * Null when the read failed, so the page says so instead of showing a quiet day.
	 *
	 * @param IUser $user The mentor.
	 * @param IL10N $l10n The mentor's language.
	 *
	 * @return array{rows: list<array<string, mixed>>, groupName: string}|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function groupDayFor(IUser $user, IL10N $l10n): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$uid = $context->uid();
			$groups = [];
			$learnerIds = [];
			foreach ($this->reader->groupsToday(context: $context, own: false, withCancelled: true) as $group) {
				$cohort = (array)($group['cohort'] ?? []);
				if (($cohort['mentorId'] ?? null) !== $uid) {
					continue;
				}

				$group['subjectTeachers'] = $this->reader->subjectTeachersOf(cohortId: (string)($cohort['id'] ?? ($cohort['uuid'] ?? '')));
				$groups[] = $group;
				foreach ((array)($cohort['learnerIds'] ?? []) as $learnerId) {
					if (is_string($learnerId) === true && $learnerId !== '') {
						$learnerIds[$learnerId] = $learnerId;
					}
				}
			}

			return (new GroupDayToday(l10n: $l10n))->rows(
				groups: $groups,
				profiles: $this->reader->profilesOf(learnerIds: array_values($learnerIds)),
				uid: $uid
			);
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] Today in my mentor group could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end groupDayFor()

	/**
	 * The teacher's own groups of today, each with its subject teachers per course.
	 *
	 * @param TodayContext $context The teacher and now.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function ownGroups(TodayContext $context): array {
		$groups = [];
		foreach ($this->reader->groupsToday(context: $context, own: true, withCancelled: false) as $group) {
			$cohort = (array)($group['cohort'] ?? []);
			$group['subjectTeachers'] = $this->reader->subjectTeachersOf(cohortId: (string)($cohort['id'] ?? ($cohort['uuid'] ?? '')));
			$groups[] = $group;
		}

		return $groups;
	}//end ownGroups()

	/**
	 * The hours of the user's BPV students that wait for their company, per company, or null when they could not be read.
	 *
	 * @param IUser $user The caller, as school coach.
	 *
	 * @return array<string, mixed>|null `companies`, the longest waiting first (PlacementFacts::hoursPerCompany()).
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
	 */
	public function hoursPerCompanyFor(IUser $user): ?array {
		try {
			$context = $this->reader->contextFor(user: $user);
			$placements = $this->reader->rows(schema: 'bpv-placement', filters: ['schoolCoachId' => $context->uid()]);
			if ($placements === []) {
				return ['companies' => []];
			}

			return [
				'companies' => (new PlacementFacts())->hoursPerCompany(
					bpv: [
						'placements' => $placements,
						'weeks' => $this->reader->rows(schema: 'bpv-hour-week', filters: ['lifecycle' => 'submitted']),
					],
					context: $context
				),
			];
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] The BPV hours on Today could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end hoursPerCompanyFor()

	/**
	 * What waits for the exam committee: the results to establish per sitting and the open items, or null when they could not be read.
	 *
	 * Only a member of a school's exam committee (FirstTodayRules::ROLE_EXAM_COMMITTEE) reads anything; for
	 * everybody else both lists are empty.
	 *
	 * @param IUser $user The caller.
	 *
	 * @return array<string, mixed>|null `sittings` (ExamFacts::resultsPerSitting()) and `agenda` (ExamFacts::agenda()).
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#T3
	 */
	public function examCommitteeFor(IUser $user): ?array {
		try {
			if ($this->roleOf(user: $user, view: '') !== FirstTodayRules::ROLE_EXAM_COMMITTEE) {
				return ['sittings' => [], 'agenda' => []];
			}

			$facts = new ExamFacts();
			$results = $this->reader->rows(schema: 'grade-entry', filters: ['lifecycle' => 'published']);

			return [
				'sittings' => $facts->resultsPerSitting(
					exam: [
						'results' => $results,
						'sittings' => $this->reader->rows(schema: 'exam-sitting', filters: ['lifecycle' => 'planned']),
						'exams' => $this->reader->rows(schema: 'exam'),
					]
				),
				'agenda' => $facts->agenda(
					open: [
						'objections' => $this->reader->rows(schema: 'exam-objection'),
						'results' => $results,
						'exemptions' => $this->reader->rows(schema: 'exemption-case'),
					]
				),
			];
		} catch (Throwable $exception) {
			$this->logger->error(
				'[FirstTodayService] What waits for the exam committee could not be read: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return null;
		}
	}//end examCommitteeFor()

	/**
	 * The user's role on Today in the view she asked for.
	 *
	 * @param IUser  $user The caller.
	 * @param string $view The view asked for: '' or `mentor`.
	 *
	 * @return string|null A role of FirstTodayRules, or null when Today has none for her.
	 */
	private function roleOf(IUser $user, string $view): ?string {
		return $this->rules->inView(
			role: $this->rules->roleFor(primaryRole: $this->roles->resolvePrimaryRole(user: $user), segment: $this->segments->currentSegment()),
			view: $view
		);
	}//end roleOf()

}//end class
