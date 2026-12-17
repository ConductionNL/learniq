<?php

/**
 * Learniq Pupil Page Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the staff page of one pupil opens with: the header (name, initials,
 * state pill, group, age, qualification and crebo), the pupil's state today,
 * the one "Wat nu?" next step and the people around the pupil. A member of
 * staff reads the page of a pupil of a group they may open (a teacher of the
 * group, or school-wide staff), the same rule as the group's register.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Kernel\Contracts\PupilPageServiceInterface;
use OCA\Learniq\Service\Attendance\RollCallAccess;
use OCA\Learniq\Service\Attendance\RollCallException;
use OCA\Learniq\Service\Attendance\TodayState;
use OCA\Learniq\Service\Attendance\TodayStateService;
use OCA\Learniq\Support\SchoolYear;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Builds the pupil page's opening data.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilPageService implements PupilPageServiceInterface {

	public const NOT_FOUND = 404;

	/**
	 * Constructor.
	 *
	 * @param RollCallAccess    $access      Who may open which group.
	 * @param TodayStateService $todayStates Today's state per pupil of a group.
	 * @param PupilPageReader   $reader      The pupil's records.
	 * @param PupilWorkReader   $work        Her work, late marks and placement visits.
	 * @param NextStep          $nextStep    The "Wat nu?" rule.
	 * @param IUserManager      $userManager Display names.
	 * @param ITimeFactory      $time        Clock.
	 * @param IL10N             $l10n        Messages.
	 * @param SchoolYearSoFar|null $schoolYear The school year's school days so far, for present this year; null leaves it out.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RollCallAccess $access,
		private readonly TodayStateService $todayStates,
		private readonly PupilPageReader $reader,
		private readonly PupilWorkReader $work,
		private readonly NextStep $nextStep,
		private readonly IUserManager $userManager,
		private readonly ITimeFactory $time,
		private readonly IL10N $l10n,
		private readonly ?SchoolYearSoFar $schoolYear=null,
	) {
	}//end __construct()

	/**
	 * The opening data of a pupil's page.
	 *
	 * @param IUser       $user      The caller.
	 * @param string      $learnerId The pupil's Nextcloud user id.
	 * @param string|null $cohortId  The group the page is opened from; null for the pupil's first group of the caller.
	 *
	 * @return array<string, mixed> learnerId, cohortId, todayState, todayUntil, header, figures, nextStep (or null),
	 *                              guardians, attendanceWeeks, notes and people.
	 *
	 * @throws RollCallException 403 for a caller who may not open a group of this pupil, 404 for a pupil without a profile.
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-veras-page
	 */
	#[\Override]
	public function open(IUser $user, string $learnerId, ?string $cohortId=null): array {
		$cohort = $this->cohortOf(user: $user, learnerId: $learnerId, cohortId: $cohortId);

		$profile = $this->reader->profileOf(learnerId: $learnerId);
		if ($profile === null) {
			throw new RollCallException(message: $this->l10n->t('This pupil has no profile.'), status: self::NOT_FOUND);
		}

		$zone = $this->access->zone(user: $user);
		$today = $this->access->today(zone: $zone);
		$now = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($zone);
		$todayState = ($this->todayStates->forCohort(cohort: $cohort, date: $today, zone: $zone)[$learnerId] ?? TodayState::NOT_REGISTERED);

		$flags = $this->reader->ofPupil(schema: 'attendance-flag', learnerId: $learnerId);
		$plans = $this->reader->ofPupil(schema: 'learning-plan', learnerId: $learnerId);
		$placements = $this->reader->ofPupil(schema: 'bpv-placement', learnerId: $learnerId);
		$placement = (new PupilPage())->runningPlacement(placements: $placements);
		$visits = $this->work->visitsOf(placementIds: array_map(fn (array $row): string => $this->reader->idOf(row: $row), $placements));
		$slots = $this->withGuardianNames(slots: $this->reader->ofPupil(schema: 'conference-slot', learnerId: $learnerId));

		return [
			'learnerId' => $learnerId,
			'cohortId' => $this->reader->idOf(row: $cohort),
			'todayState' => $todayState,
			'todayUntil' => ($this->todayStates->untilForCohort(cohort: $cohort, date: $today)[$learnerId] ?? null),
			'header' => (new PupilPage())->header(profile: $profile, cohort: $cohort, todayState: $todayState, flags: $flags, placement: $placement),
			'figures' => array_merge(
				$this->figuresOf(learnerId: $learnerId, today: $today, zone: $zone),
				(new PupilFigures())->homework(
					assignments: $this->work->publishedAssignments(),
					submissions: $this->work->handInsOf(learnerId: $learnerId, profileId: $this->reader->idOf(row: $profile)),
					profileId: $this->reader->idOf(row: $profile),
					today: $today,
					zone: $zone,
					l10n: $this->l10n
				)
			),
			'nextStep' => $this->nextStep->first(slots: $slots, visits: $visits, flags: $flags, now: $now),
			'guardians' => (new PupilPage())->guardians(profiles: $this->guardianProfiles(profile: $profile)),
			'attendanceWeeks' => $this->attendanceWeeksOf(learnerId: $learnerId, today: $today, zone: $zone),
			'notes' => $this->notesOf(user: $user, learnerId: $learnerId, cohort: $cohort, zone: $zone),
			'people' => $this->named(
				people: (new PupilPage())->people(
					cohort: $cohort,
					plans: $plans,
					placement: $placement,
					lessons: $this->reader->supportLessonOf(learnerId: $learnerId, today: $today)
				)
			),
		];
	}//end open()

	/**
	 * The teachers' notes of the page (board vaartveld/LqDetail "Notities van docenten"): the pupil's notes
	 * the team reads plus the caller's own, each author named with the subject they teach the group.
	 *
	 * @param IUser                $user      The caller.
	 * @param string               $learnerId The pupil.
	 * @param array<string, mixed> $cohort    The group the page is opened from.
	 * @param DateTimeZone         $zone      The school's zone.
	 *
	 * @return list<array<string, string>>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	private function notesOf(IUser $user, string $learnerId, array $cohort, DateTimeZone $zone): array {
		$notes = $this->reader->ofPupil(schema: 'dossier-note', learnerId: $learnerId);
		if ($notes === []) {
			return [];
		}

		$names = [];
		foreach ($notes as $note) {
			$authorId = (string)($note['authorId'] ?? '');
			if ($authorId !== '' && isset($names[$authorId]) === false) {
				$names[$authorId] = (string)($this->userManager->getDisplayName($authorId) ?? $authorId);
			}
		}

		return (new PupilNotes())->notesOf(
			notes: $notes,
			readerId: $user->getUID(),
			names: $names,
			subjects: $this->subjectsOf(cohortId: $this->reader->idOf(row: $cohort)),
			l10n: $this->l10n,
			zone: $zone
		);
	}//end notesOf()

	/**
	 * The subject each teacher teaches the group: `teacher uid => course name` (the first one listed).
	 *
	 * @param string $cohortId The group.
	 *
	 * @return array<string, string>
	 */
	private function subjectsOf(string $cohortId): array {
		$courses  = [];
		$subjects = [];
		$assignments = $this->reader->ofPupils(schema: 'subjectteacherassignment', learnerIds: [$cohortId], field: 'cohortId');
		foreach (($assignments[$cohortId] ?? []) as $assignment) {
			$teacherId = (string)($assignment['teacherId'] ?? '');
			$courseId  = (string)($assignment['courseId'] ?? '');
			if ($teacherId === '' || $courseId === '' || isset($subjects[$teacherId]) === true) {
				continue;
			}

			if (array_key_exists($courseId, $courses) === false) {
				$courses[$courseId] = trim((string)($this->reader->byId(schema: 'course', id: $courseId)['name'] ?? ''));
			}

			if ($courses[$courseId] !== '') {
				$subjects[$teacherId] = $courses[$courseId];
			}
		}

		return $subjects;
	}//end subjectsOf()

	/**
	 * The page's key figures (board vaartveld/LqDetail): the average, present this year and late.
	 *
	 * @param string       $learnerId The pupil.
	 * @param string       $today     Today, Y-m-d in the school's zone.
	 * @param DateTimeZone $zone      The school's zone.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	private function figuresOf(string $learnerId, string $today, DateTimeZone $zone): array {
		$schoolYear = null;
		$schoolDays = null;
		if ($this->schoolYear !== null) {
			$schoolYear = (new SchoolYear())->yearOf(date: $today, start: $this->schoolYear->start());
			$schoolDays = $this->schoolYear->schoolDaysUpTo(today: $today);
		}

		$summary = null;
		foreach ($this->reader->ofPupil(schema: 'attendance-summary', learnerId: $learnerId) as $row) {
			if ($schoolYear === null || (string)($row['schoolYear'] ?? '') === $schoolYear) {
				$summary = $row;
			}
		}

		return (new PupilFigures())->figuresOf(
			grades: $this->reader->ofPupil(schema: 'grade-entry', learnerId: $learnerId),
			summary: $summary,
			schoolDays: $schoolDays,
			lateMarks: $this->work->lateMarksOf(learnerId: $learnerId),
			l10n: $this->l10n,
			zone: $zone,
			skipScales: $this->reader->nonNumericScaleIds()
		);
	}//end figuresOf()

	/**
	 * Her attendance this school year per week (board vaartveld/LqDetail
	 * "Aanwezigheid dit schooljaar"), for the page's `mark-grid` card; empty
	 * without the school year.
	 *
	 * @param string       $learnerId The pupil.
	 * @param string       $today     Today, Y-m-d in the school's zone.
	 * @param DateTimeZone $zone      The school's zone.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-shows-her-attendance-this-school-year-per-week
	 */
	private function attendanceWeeksOf(string $learnerId, string $today, DateTimeZone $zone): array {
		$firstDay = $this->schoolYear?->firstDayOf(today: $today);
		if ($firstDay === null) {
			return ['columns' => [], 'rows' => [], 'legend' => [], 'note' => ''];
		}

		$grid = new PupilAttendanceWeeks(l10n: $this->l10n, zone: $zone, firstDay: $firstDay, today: $today);

		return $grid->weeksOf(records: $this->reader->ofPupil(schema: 'attendance-record', learnerId: $learnerId));
	}//end attendanceWeeksOf()

	/**
	 * The caller's group that holds the pupil: the asked one, else the first.
	 *
	 * @param IUser       $user      The caller.
	 * @param string      $learnerId The pupil.
	 * @param string|null $cohortId  The asked group, or null.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RollCallException 403 when no group of the caller holds the pupil.
	 */
	private function cohortOf(IUser $user, string $learnerId, ?string $cohortId): array {
		if ($learnerId !== '') {
			foreach ($this->access->cohortsFor(user: $user) as $cohort) {
				$holdsPupil = in_array($learnerId, (array)($cohort['learnerIds'] ?? []), true);
				if ($holdsPupil === true && $this->isAsked(cohort: $cohort, cohortId: $cohortId) === true) {
					return $cohort;
				}
			}
		}

		throw new RollCallException(message: $this->l10n->t('You cannot open the page of this pupil.'), status: RollCallException::FORBIDDEN);
	}//end cohortOf()

	/**
	 * Whether a group is the one asked for; any group is when none is asked.
	 *
	 * @param array<string, mixed> $cohort   The group.
	 * @param string|null          $cohortId The asked group, or null.
	 *
	 * @return bool
	 */
	private function isAsked(array $cohort, ?string $cohortId): bool {
		return $cohortId === null || $cohortId === '' || $this->reader->idOf(row: $cohort) === $cohortId;
	}//end isAsked()

	/**
	 * The slots, each with the name of the guardian who booked it when known.
	 *
	 * @param list<array<string, mixed>> $slots The conference slots.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function withGuardianNames(array $slots): array {
		$names = [];
		foreach ($slots as $index => $slot) {
			$guardianRef = (string)($slot['guardianRef'] ?? '');
			if ($guardianRef === '' || trim((string)($slot['guardianName'] ?? '')) !== '') {
				continue;
			}

			if (array_key_exists($guardianRef, $names) === false) {
				$names[$guardianRef] = $this->guardianName(profileId: $guardianRef);
			}

			$slots[$index]['guardianName'] = $names[$guardianRef];
		}

		return $slots;
	}//end withGuardianNames()

	/**
	 * The profiles of the pupil's guardians, in her guardianRefs order; one that cannot be read is left out.
	 *
	 * @param array<string, mixed> $profile The pupil's profile.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function guardianProfiles(array $profile): array {
		$profiles = [];
		foreach (array_unique(array_filter((array)($profile['guardianRefs'] ?? []), 'is_string')) as $ref) {
			$guardian = $this->reader->profileById(profileId: $ref);
			if ($guardian !== null) {
				$profiles[] = $guardian;
			}
		}

		return $profiles;
	}//end guardianProfiles()

	/**
	 * The name of a guardian's profile; empty when it cannot be read.
	 *
	 * @param string $profileId The guardian's profile id.
	 *
	 * @return string
	 */
	private function guardianName(string $profileId): string {
		$guardian = $this->reader->profileById(profileId: $profileId);
		if ($guardian === null) {
			return '';
		}

		return (new PupilPage())->nameOf(profile: $guardian);
	}//end guardianName()

	/**
	 * The people with the display name of each Nextcloud user among them.
	 *
	 * A praktijkopleider is a record of their own, not a Nextcloud user;
	 * their name stays empty when no user carries their id.
	 *
	 * @param list<array<string, mixed>> $people The people, role and userId.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function named(array $people): array {
		foreach ($people as $index => $person) {
			$name = (string)($person['name'] ?? '');
			if (is_string($person['userId'] ?? null) === true) {
				$name = (string)($this->userManager->getDisplayName($person['userId']) ?? '');
			}

			$people[$index]['name'] = $name;
		}

		return $people;
	}//end named()
}//end class
