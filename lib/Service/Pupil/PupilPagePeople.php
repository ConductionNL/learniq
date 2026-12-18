<?php

/**
 * Learniq Pupil Page People
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The people side of a pupil's page: the Wat nu? next step, the dossier
 * notes with their authors' names and subjects, and the guardians and people
 * around the pupil with their display names.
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
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Reads and names the people of a pupil's page.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilPagePeople {

	/**
	 * Constructor.
	 *
	 * @param PupilPageReader $reader      The pupil's records.
	 * @param PupilWorkReader $work        Her placement visits.
	 * @param NextStep        $nextStep    The "Wat nu?" rule.
	 * @param IUserManager    $userManager Display names.
	 * @param ITimeFactory    $time        Clock.
	 * @param IL10N           $l10n        Messages.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PupilPageReader $reader,
		private readonly PupilWorkReader $work,
		private readonly NextStep $nextStep,
		private readonly IUserManager $userManager,
		private readonly ITimeFactory $time,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The one "Wat nu?" next step of a pupil, from her conference slots, placement visits and flags.
	 *
	 * @param string                     $learnerId  The pupil's Nextcloud user id.
	 * @param list<array<string, mixed>> $placements Her placements.
	 * @param list<array<string, mixed>> $flags      Her attendance flags.
	 * @param DateTimeZone               $zone       The caller's time zone.
	 *
	 * @return array<string, mixed>|null kind, at, sourceId, chosenBy, confirmed, detail, lines and action.
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function nextStepOf(string $learnerId, array $placements, array $flags, DateTimeZone $zone): ?array {
		$visits = $this->work->visitsOf(placementIds: array_map(fn (array $row): string => $this->reader->idOf(row: $row), $placements));
		$slots  = $this->withGuardianNames(slots: $this->reader->ofPupil(schema: 'conference-slot', learnerId: $learnerId));
		$now    = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($zone);

		return $this->nextStep->first(slots: $slots, visits: $visits, flags: $flags, now: $now);
	}//end nextStepOf()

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
	public function notesOf(IUser $user, string $learnerId, array $cohort, DateTimeZone $zone): array {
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
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function guardianProfiles(array $profile): array {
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
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public function named(array $people): array {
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
