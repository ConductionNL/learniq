<?php

/**
 * Learniq Today Tiles
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The role tiles on Today: the tiles a role acts on, in the order the
 * boards draw them, and each tile's count. The groups and lessons come from
 * the First today probe, so a request that asks the card and the tiles
 * reads today's groups once. A role with no tiles reads nothing.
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

/**
 * Counts the role tiles on Today.
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
 */
final class TodayTiles {

	public const REGISTERS_NOT_FILLED = 'registers-not-filled';
	public const PARENT_REPORTS_WAITING = 'parent-reports-waiting';
	public const SUBMISSIONS_TO_MARK = 'submissions-to-mark';
	public const CONFERENCE_TIMES = 'conference-times';
	public const PLANS_ENDING = 'plans-ending';
	public const REGISTERS_FILLED_PER_GROUP = 'registers-filled-per-group';
	public const INSUFFICIENT_PER_YEAR = 'insufficient-per-year';
	public const LESSONS_CANCELLED_TODAY = 'lessons-cancelled-today';
	public const LEAVE_TO_DECIDE = 'leave-to-decide';
	public const PRESENT_TODAY = 'present-today';
	public const PUPILS_WITH_SIGNAL = 'pupils-with-signal';
	public const TALKS_PLANNED = 'talks-planned';
	public const CLASS_AVERAGE = 'class-average';
	public const PUPILS_PRESENT_TODAY = 'pupils-present-today';
	public const UNEXCUSED_HOURS_THIS_WEEK = 'unexcused-hours-this-week';

	/**
	 * The tiles per role on Today, in the order the boards draw them.
	 *
	 * @var array<string, list<string>>
	 */
	public const TILES = [
		FirstTodayRules::ROLE_GROUP_TEACHER => [self::REGISTERS_NOT_FILLED, self::PARENT_REPORTS_WAITING, self::CONFERENCE_TIMES],
		FirstTodayRules::ROLE_SUBJECT_TEACHER => [self::REGISTERS_NOT_FILLED, self::SUBMISSIONS_TO_MARK, self::PARENT_REPORTS_WAITING],
		// Board vaartveld/LqRoleB: Aanwezig vandaag, Leerlingen met een signaal, Gesprekken gepland, Gemiddelde van de klas.
		FirstTodayRules::ROLE_MENTOR => [self::PRESENT_TODAY, self::PUPILS_WITH_SIGNAL, self::TALKS_PLANNED, self::CLASS_AVERAGE],
		FirstTodayRules::ROLE_CARE_COORDINATOR => [self::PLANS_ENDING],
		FirstTodayRules::ROLE_HEAD => [
			self::REGISTERS_FILLED_PER_GROUP,
			self::LESSONS_CANCELLED_TODAY,
			self::INSUFFICIENT_PER_YEAR,
			self::LEAVE_TO_DECIDE,
		],
	];

	/**
	 * Tiles of a role that differ by school kind, in the order that school's board draws them; a role
	 * and kind not listed read TILES.
	 *
	 * @var array<string, array<string, list<string>>>
	 */
	public const TILES_BY_SCHOOL_KIND = [
		FirstTodayRules::ROLE_HEAD => [
			// Board vaartveld/LqRoleC (teamleider bovenbouw): Aanwezig vandaag, Zonder melding deze week,
			// Lesuitval vandaag, 3 of meer vakken onvoldoende.
			'vo' => [
				self::PUPILS_PRESENT_TODAY,
				self::UNEXCUSED_HOURS_THIS_WEEK,
				self::LESSONS_CANCELLED_TODAY,
				self::INSUFFICIENT_PER_YEAR,
			],
		],
	];

	/**
	 * The tile counts.
	 *
	 * @var TodayCountFacts
	 */
	private readonly TodayCountFacts $facts;

	/**
	 * The counts over the caller's mentor groups.
	 *
	 * @var MentorGroupFacts
	 */
	private readonly MentorGroupFacts $mentor;

	/**
	 * Constructor.
	 *
	 * @param FirstTodayReader $reader The rows behind each count, read with the caller's rights.
	 * @param FirstTodayProbe  $probe  Today's groups and lessons, read once per request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FirstTodayReader $reader,
		private readonly FirstTodayProbe $probe,
	) {
		$this->facts  = new TodayCountFacts();
		$this->mentor = new MentorGroupFacts();
	}//end __construct()

	/**
	 * Whether Today has tiles for a role.
	 *
	 * @param string|null $role A role of FirstTodayRules, or null.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T2
	 */
	public function hasTiles(?string $role): bool {
		return (self::TILES[$role ?? ''] ?? []) !== [];
	}//end hasTiles()

	/**
	 * The tiles of a role with their counts.
	 *
	 * @param string       $role    A role of FirstTodayRules.
	 * @param TodayContext $context The caller and now.
	 * @param string       $segment The school kind (po, vo, mbo, ...), for TILES_BY_SCHOOL_KIND.
	 *
	 * @return list<array<string, mixed>> Each `{id, count, ...}`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
	 */
	public function forRole(string $role, TodayContext $context, string $segment=''): array {
		$tiles = [];
		foreach ((self::TILES_BY_SCHOOL_KIND[$role][$segment] ?? (self::TILES[$role] ?? [])) as $tile) {
			$tiles[] = array_merge(['id' => $tile], $this->count(tile: $tile, context: $context));
		}

		return $tiles;
	}//end forRole()

	/**
	 * The tiles keyed by a camelCase form of their id, so a manifest can name
	 * one tile by a dot path (`byTile.registersNotFilled.count`), also in a
	 * caption token, which takes letters, digits, `_` and `.` only.
	 *
	 * @param list<array<string, mixed>> $tiles The tiles of forRole().
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T4
	 */
	public function byTile(array $tiles): array {
		$keyed = [];
		foreach ($tiles as $tile) {
			$id = (string)($tile['id'] ?? '');
			if ($id === '') {
				continue;
			}

			$keyed[lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $id))))] = $tile;
		}

		return $keyed;
	}//end byTile()

	/**
	 * One tile's count for the caller.
	 *
	 * @param string       $tile    A tile of TILES.
	 * @param TodayContext $context The caller and now.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T2
	 */
	private function count(string $tile, TodayContext $context): array {
		$uid = $context->uid();

		return match ($tile) {
			self::REGISTERS_NOT_FILLED => $this->facts->registersNotFilled(sessions: $this->probe->ownSessions(context: $context), now: $context->now),
			self::PARENT_REPORTS_WAITING => $this->facts->parentReportsWaiting(groups: $this->probe->groups(context: $context, own: true)),
			self::SUBMISSIONS_TO_MARK => $this->submissionsToMark(context: $context),
			self::CONFERENCE_TIMES => $this->facts->conferenceTimes(
				slots: $this->reader->rows(schema: 'conference-slot', filters: ['teacherId' => $uid]),
				uid: $uid
			),
			self::PLANS_ENDING => ['count' => (int)($this->probe->facts(rule: FirstTodayRules::PLAN_ENDING, context: $context)['count'] ?? 0)],
			self::REGISTERS_FILLED_PER_GROUP => $this->facts->registersFilledPerGroup(groups: $this->probe->groups(context: $context, own: false)),
			self::INSUFFICIENT_PER_YEAR => $this->facts->insufficientPerYear(
				finalGrades: $this->reader->rows(schema: 'final-grade', filters: ['passed' => false]),
				cohorts: array_map(static fn (array $group): array => (array)$group['cohort'], $this->probe->groups(context: $context, own: false))
			),
			self::LESSONS_CANCELLED_TODAY => $this->facts->lessonsCancelledToday(
				groups: $this->reader->groupsToday(context: $context, own: false, withCancelled: true)
			),
			self::LEAVE_TO_DECIDE => ['count' => count($this->reader->rows(schema: 'leave-request', filters: ['lifecycle' => 'submitted']))],
			self::PUPILS_PRESENT_TODAY => $this->mentor->presentToday(groups: $this->probe->groups(context: $context, own: false)),
			self::UNEXCUSED_HOURS_THIS_WEEK => $this->unexcusedHours(context: $context),
			self::PRESENT_TODAY, self::PUPILS_WITH_SIGNAL, self::TALKS_PLANNED, self::CLASS_AVERAGE => $this->mentorCount(tile: $tile, context: $context),
			default => ['count' => 0],
		};
	}//end count()

	/**
	 * Lesson hours without notice this week and last, over the pupils of every group the caller may open.
	 *
	 * @param TodayContext $context The caller and now.
	 *
	 * @return array{count: int, lastWeek: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-team-leaders-today-counts-her-pupils-in-four-tiles
	 */
	private function unexcusedHours(TodayContext $context): array {
		$pupils = $this->mentor->pupils(groups: $this->probe->groups(context: $context, own: false));

		return $this->facts->unexcusedHours(
			records: $this->reader->unexcusedOf(learnerIds: array_map('strval', array_keys($pupils))),
			learnerIds: $pupils,
			now: $context->now
		);
	}//end unexcusedHours()

	/**
	 * One count over the groups the caller mentors (board vaartveld/LqRoleB).
	 *
	 * @param string       $tile    A mentor tile of TILES.
	 * @param TodayContext $context The caller and now.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-counts-her-mentor-group-in-four-tiles
	 */
	private function mentorCount(string $tile, TodayContext $context): array {
		$uid    = $context->uid();
		$groups = $this->mentor->mentored(groups: $this->probe->groups(context: $context, own: false), uid: $uid);
		if ($groups === []) {
			return ['count' => 0, 'total' => 0];
		}

		return match ($tile) {
			self::PRESENT_TODAY => $this->mentor->presentToday(groups: $groups),
			self::PUPILS_WITH_SIGNAL => $this->mentor->withSignal(groups: $groups, signals: $this->signalsOf(groups: $groups, context: $context)),
			self::TALKS_PLANNED => $this->mentor->talksPlanned(
				groups: $groups,
				slots: $this->reader->rows(schema: 'conference-slot', filters: ['teacherId' => $uid]),
				from: $context->today()
			),
			default => $this->mentor->classAverage(
				groups: $groups,
				finalGrades: $this->reader->rows(schema: 'final-grade', filters: ['current' => true])
			),
		};
	}//end mentorCount()

	/**
	 * The signals of the pupils of her mentor groups, one per pupil (Signals in my class).
	 *
	 * @param list<array<string, mixed>> $groups  Her mentor groups.
	 * @param TodayContext               $context The caller and now.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 */
	public function signalsOf(array $groups, TodayContext $context): array {
		$pupils     = $this->mentor->pupils(groups: $groups);
		$reportRows = [];
		foreach ($groups as $group) {
			$reportRows += (array)($group['reportRows'] ?? []);
		}

		return (new MentorSignals())->signals(
			pupils: $pupils,
			reportRows: $reportRows,
			sources: (new FirstTodaySignalSources(reader: $this->reader))->signalSources(learnerIds: array_map('strval', array_keys($pupils))),
			uid: $context->uid(),
			today: $context->today()
		);
	}//end signalsOf()

	/**
	 * Hand-ins without a grade on the published assignments of the caller's groups.
	 *
	 * @param TodayContext $context The caller and now.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T2
	 */
	private function submissionsToMark(TodayContext $context): array {
		$cohortIds = [];
		foreach ($this->probe->groups(context: $context, own: true) as $group) {
			$cohort = (array)$group['cohort'];
			$cohortIds[] = (string)($cohort['id'] ?? ($cohort['uuid'] ?? ''));
		}

		return $this->facts->submissionsToMark(
			assignments: $this->reader->rows(schema: 'assignment', filters: ['lifecycle' => 'published']),
			submissions: array_merge(
				$this->reader->rows(schema: 'submission', filters: ['lifecycle' => 'submitted']),
				$this->reader->rows(schema: 'submission', filters: ['lifecycle' => 'late'])
			),
			cohortIds: array_values(array_filter($cohortIds, static fn (string $id): bool => $id !== ''))
		);
	}//end submissionsToMark()
}//end class
