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
	public function open(IUser $user, string $learnerId, ?string $cohortId=null): array {
		$cohort = $this->cohortOf(user: $user, learnerId: $learnerId, cohortId: $cohortId);

		$profile = $this->reader->profileOf(learnerId: $learnerId);
		if ($profile === null) {
			throw new RollCallException(message: $this->l10n->t('This pupil has no profile.'), status: self::NOT_FOUND);
		}

		$zone = $this->access->zone(user: $user);
		$day = ['today' => $this->access->today(zone: $zone), 'zone' => $zone];
		$todayState = ($this->todayStates->forCohort(cohort: $cohort, date: $day['today'], zone: $zone)[$learnerId] ?? TodayState::NOT_REGISTERED);
		$pupil = ['learnerId' => $learnerId, 'profile' => $profile, 'cohort' => $cohort];
		$records = $this->recordsOf(learnerId: $learnerId);

		return [
			'learnerId' => $learnerId,
			'cohortId' => $this->reader->idOf(row: $cohort),
			'todayState' => $todayState,
			'todayUntil' => ($this->todayStates->untilForCohort(cohort: $cohort, date: $day['today'])[$learnerId] ?? null),
			'header' => PupilPage::header(
				profile: $profile,
				cohort: $cohort,
				todayState: $todayState,
				flags: $records['flags'],
				placement: $records['placement']
			),
			'figures' => $this->pageFiguresOf(pupil: $pupil, day: $day),
			'nextStep' => $this->nextStepOf(records: $records, zone: $zone),
			'guardians' => PupilPage::guardians(profiles: $this->guardianProfiles(profile: $profile)),
			'attendanceWeeks' => $this->attendanceWeeksOf(learnerId: $learnerId, today: $day['today'], zone: $zone),
			'notes' => $this->notesOf(user: $user, learnerId: $learnerId, cohort: $cohort, zone: $zone),
			'people' => $this->peopleOf(pupil: $pupil, records: $records + ['today' => $day['today']]),
		];
	}//end open()

	/**
	 * The pupil's flags, learning plans, running placement, its visits and the conference slots.
	 *
	 * @param string $learnerId The pupil's Nextcloud user id.
	 *
	 * @return array<string, mixed> flags, plans, placement (or null), visits and slots.
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-veras-page
	 */
	private function recordsOf(string $learnerId): array {
		$placements = $this->reader->ofPupil(schema: 'bpv-placement', learnerId: $learnerId);
		$placementIds = array_map(fn (array $row): string => $this->reader->idOf(row: $row), $placements);

		return [
			'flags' => $this->reader->ofPupil(schema: 'attendance-flag', learnerId: $learnerId),
			'plans' => $this->reader->ofPupil(schema: 'learning-plan', learnerId: $learnerId),
			'placement' => PupilPage::runningPlacement(placements: $placements),
			'visits' => $this->reader->visitsOf(placementIds: $placementIds),
			'slots' => $this->withGuardianNames(slots: $this->reader->ofPupil(schema: 'conference-slot', learnerId: $learnerId)),
		];
	}//end recordsOf()

	/**
	 * The page's figures: the attendance and grade figures plus the homework figures.
	 *
	 * @param array<string, mixed>                       $pupil The learnerId, profile and cohort.
	 * @param array{today: string, zone: DateTimeZone} $day   Today and the caller's zone.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-veras-page
	 */
	private function pageFiguresOf(array $pupil, array $day): array {
		$profileId = $this->reader->idOf(row: $pupil['profile']);
		$homework = PupilFigures::homework(
			assignments: $this->reader->publishedAssignments(),
			submissions: $this->reader->handInsOf(learnerId: $pupil['learnerId'], profileId: $profileId),
			profileId: $profileId,
			today: $day['today'],
			zone: $day['zone'],
			l10n: $this->l10n
		);

		return array_merge($this->figuresOf(learnerId: $pupil['learnerId'], today: $day['today'], zone: $day['zone']), $homework);
	}//end pageFiguresOf()

	/**
	 * The first next step for the pupil, as of now in the caller's zone.
	 *
	 * @param array<string, mixed> $records The pupil's slots, visits and flags.
	 * @param DateTimeZone         $zone    The caller's zone.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-veras-page
	 */
	private function nextStepOf(array $records, DateTimeZone $zone): ?array {
		$now = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($zone);
		return $this->nextStep->first(slots: $records['slots'], visits: $records['visits'], flags: $records['flags'], now: $now);
	}//end nextStepOf()

	/**
	 * The people around the pupil, each named.
	 *
	 * @param array<string, mixed> $pupil   The learnerId, profile and cohort.
	 * @param array<string, mixed> $records The pupil's plans and running placement, and today.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-veras-page
	 */
	private function peopleOf(array $pupil, array $records): array {
		$people = PupilPage::people(
			cohort: $pupil['cohort'],
			plans: $records['plans'],
			placement: $records['placement'],
			lessons: $this->reader->supportLessonOf(learnerId: $pupil['learnerId'], today: $records['today'])
		);

		return $this->named(people: $people);
	}//end peopleOf()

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

		return PupilNotes::of(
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
			$schoolYear = SchoolYear::of(date: $today, start: $this->schoolYear->start());
			$schoolDays = $this->schoolYear->schoolDaysUpTo(today: $today);
		}

		$summary = null;
		foreach ($this->reader->ofPupil(schema: 'attendance-summary', learnerId: $learnerId) as $row) {
			if ($schoolYear === null || (string)($row['schoolYear'] ?? '') === $schoolYear) {
				$summary = $row;
			}
		}

		return PupilFigures::of(
			grades: $this->reader->ofPupil(schema: 'grade-entry', learnerId: $learnerId),
			summary: $summary,
			schoolDays: $schoolDays,
			lateMarks: $this->reader->lateMarksOf(learnerId: $learnerId),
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

		return PupilPage::nameOf(profile: $guardian);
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
