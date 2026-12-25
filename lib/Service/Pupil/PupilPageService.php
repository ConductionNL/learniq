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

use OCA\Learniq\Kernel\Contracts\PupilPageServiceInterface;
use OCA\Learniq\Service\Attendance\RollCallAccess;
use OCA\Learniq\Service\Attendance\RollCallException;
use OCA\Learniq\Service\Attendance\TodayState;
use OCA\Learniq\Service\Attendance\TodayStateService;
use OCP\IL10N;
use OCP\IUser;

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
	 * @param PupilPageFigures  $figures     Her grades, attendance, homework and weeks.
	 * @param PupilPagePeople   $people      The next step, notes, guardians and people around her.
	 * @param IL10N             $l10n        Messages.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RollCallAccess $access,
		private readonly TodayStateService $todayStates,
		private readonly PupilPageReader $reader,
		private readonly PupilPageFigures $figures,
		private readonly PupilPagePeople $people,
		private readonly IL10N $l10n,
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
		$todayState = ($this->todayStates->forCohort(cohort: $cohort, date: $today, zone: $zone)[$learnerId] ?? TodayState::NOT_REGISTERED);

		$flags = $this->reader->ofPupil(schema: 'attendance-flag', learnerId: $learnerId);
		$plans = $this->reader->ofPupil(schema: 'learning-plan', learnerId: $learnerId);
		$placements = $this->reader->ofPupil(schema: 'bpv-placement', learnerId: $learnerId);
		$placement = (new PupilPage())->runningPlacement(placements: $placements);

		return [
			'learnerId' => $learnerId,
			'cohortId' => $this->reader->idOf(row: $cohort),
			'todayState' => $todayState,
			'todayUntil' => ($this->todayStates->untilForCohort(cohort: $cohort, date: $today)[$learnerId] ?? null),
			'header' => (new PupilPage())->header(profile: $profile, cohort: $cohort, todayState: $todayState, flags: $flags, placement: $placement),
			'figures' => array_merge(
				$this->figures->figuresOf(learnerId: $learnerId, today: $today, zone: $zone),
				$this->figures->homeworkOf(learnerId: $learnerId, profileId: $this->reader->idOf(row: $profile), today: $today, zone: $zone)
			),
			'nextStep' => $this->people->nextStepOf(learnerId: $learnerId, placements: $placements, flags: $flags, zone: $zone),
			'guardians' => (new PupilPage())->guardians(profiles: $this->people->guardianProfiles(profile: $profile)),
			'attendanceWeeks' => $this->figures->attendanceWeeksOf(learnerId: $learnerId, today: $today, zone: $zone),
			'notes' => $this->people->notesOf(user: $user, learnerId: $learnerId, cohort: $cohort, zone: $zone),
			'people' => $this->people->named(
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

}//end class
