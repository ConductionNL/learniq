<?php

/**
 * Learniq Parent Messages Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the "Messages from parents" card on Today through portaliq's staff
 * messaging, with the caller's own reference, so portaliq hands over only the
 * conversations she takes part in. Read only: Today never posts or marks a
 * message read. In the Mentor view the conversations narrow to the pupils of
 * the groups she is the mentor of; a teacher who mentors no group reads the
 * Teacher view, as the rest of Today does.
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
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCA\Learniq\Service\Attendance\RollCallAccess;
use OCA\Learniq\Service\Attendance\RollCallException;
use DateTimeImmutable;
use OCA\Learniq\Service\Pupil\PortaliqStaffMessages;
use OCP\IUser;
use OCP\IUserManager;

/**
 * The newest conversations with parents of the signed-in teacher.
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T5
 */
class ParentMessagesService {
	use RowValues;

	/**
	 * The view that narrows Today to the mentor class.
	 *
	 * @var string
	 */
	public const MENTOR_VIEW = 'mentor';

	/**
	 * Constructor.
	 *
	 * @param RollCallAccess        $access   Which groups the caller may open.
	 * @param FirstTodayReader      $reader   Reads rows with the caller's own rights.
	 * @param PortaliqStaffMessages $messages Portaliq's staff messaging.
	 * @param IUserManager          $users    Names a colleague the staff row does not.
	 */
	public function __construct(
		private readonly RollCallAccess $access,
		private readonly FirstTodayReader $reader,
		private readonly PortaliqStaffMessages $messages,
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * The caller's newest conversations with parents.
	 *
	 * Without portaliq (or when its messaging cannot be read) the answer says
	 * so with `available: false` and no conversations, so the card shows its
	 * empty text instead of an error.
	 *
	 * @param IUser  $user The signed-in user.
	 * @param string $view The Today view (`mentor` narrows to the mentor class).
	 *
	 * @return array<string, mixed> available, view, threads, unreadCount, total.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/tasks.md#T5
	 */
	public function for(IUser $user, string $view): array {
		$staffRef = $user->getUID();
		$pupilRefs = null;
		$colleagues = [];
		if ($view === self::MENTOR_VIEW) {
			$mentored = $this->mentoredCohorts(user: $user);
			if ($mentored !== null) {
				$pupilRefs = $this->pupilRefsOf(cohorts: $mentored);
				$colleagues = $this->colleagueRows(cohorts: $mentored, staffRef: $staffRef);
			}
		}

		$answer = ['available' => false, 'view' => $this->viewOf(pupilRefs: $pupilRefs)];
		$threads = $this->messages->threads(staffRef: $staffRef);
		if ($threads === null) {
			return array_merge($answer, (new ParentMessages())->newest(threads: [], byThread: [], staffRef: $staffRef, others: $colleagues));
		}

		$threads = (new ParentMessages())->about(threads: $threads, pupilRefs: $pupilRefs);
		$newest = (new ParentMessages())->newest(
			threads: $threads,
			byThread: $this->messagesOf(threads: $threads, staffRef: $staffRef),
			staffRef: $staffRef,
			others: $colleagues
		);

		return array_merge($answer, ['available' => true], $newest);
	}//end for()

	/**
	 * The messages of each thread, read with the caller's own reference.
	 *
	 * @param list<array<string, mixed>> $threads  The threads.
	 * @param string                     $staffRef The caller.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private function messagesOf(array $threads, string $staffRef): array {
		$byThread = [];
		foreach (array_filter(array_map(static fn (array $thread): string => self::idOf(row: $thread), $threads)) as $threadId) {
			$byThread[$threadId] = ($this->messages->messages(threadId: $threadId, staffRef: $staffRef) ?? []);
		}

		return $byThread;
	}//end messagesOf()

	/**
	 * The groups the caller is the mentor of, or null when she mentors none.
	 *
	 * @param IUser $user The caller.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	private function mentoredCohorts(IUser $user): ?array {
		try {
			$cohorts = $this->access->cohortsFor(user: $user);
		} catch (RollCallException) {
			return null;
		}

		$uid = $user->getUID();
		$mentored = array_values(array_filter($cohorts, static fn (array $cohort): bool => (string)($cohort['mentorId'] ?? '') === $uid));
		if ($mentored === []) {
			return null;
		}

		return $mentored;
	}//end mentoredCohorts()

	/**
	 * The references of the pupils in the mentor's groups: their user ids,
	 * profile ids and enrolment ids, since a conversation is about one of
	 * those records.
	 *
	 * @param list<array<string, mixed>> $cohorts The mentor's groups.
	 *
	 * @return list<string>
	 */
	private function pupilRefsOf(array $cohorts): array {
		$refs = [];
		foreach ($cohorts as $cohort) {
			$refs = array_merge($refs, $this->refsOfCohort(cohort: $cohort));
		}

		return array_values(array_unique(array_filter($refs, static fn (string $ref): bool => $ref !== '')));
	}//end pupilRefsOf()

	/**
	 * What colleagues wrote lately in the dossiers of the mentor's pupils, as
	 * rows beside the parents' conversations, read with her own rights.
	 *
	 * @param list<array<string, mixed>> $cohorts  The mentor's groups.
	 * @param string                     $staffRef The mentor.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-parents-and-colleagues-wrote-about-her-class
	 */
	private function colleagueRows(array $cohorts, string $staffRef): array {
		$learnerIds = [];
		$subjectOf = [];
		foreach ($cohorts as $cohort) {
			$learnerIds = array_merge($learnerIds, array_map('strval', array_values((array)($cohort['learnerIds'] ?? []))));
			foreach ($this->reader->subjectTeachersOf(cohortId: self::idOf(row: $cohort)) as $courseId => $teachers) {
				foreach ($teachers as $teacher) {
					$subjectOf[$teacher] ??= (string)$courseId;
				}
			}
		}

		$learnerIds = array_values(array_unique(array_filter($learnerIds)));
		if ($learnerIds === []) {
			return [];
		}

		$notes = $this->reader->rows(schema: 'dossier-note', filters: ['learnerId' => $learnerIds]);
		$notes = array_values(array_filter($notes, static fn (array $note): bool => (string)($note['authorId'] ?? '') !== $staffRef));
		if ($notes === []) {
			return [];
		}

		$staff = $this->reader->staffByUser();
		return (new ColleagueNotes())->rows(
			notes: $notes,
			staffRef: $staffRef,
			today: new DateTimeImmutable('today'),
			pupilNames: $this->pupilNames(learnerIds: $learnerIds),
			authorNames: $this->authorNames(notes: $notes, staff: $staff),
			subjectNames: $this->subjectNames(subjectOf: $subjectOf) + $this->firstQualifications(staff: $staff)
		);
	}//end colleagueRows()

	/**
	 * The pupils' names, keyed by user id.
	 *
	 * @param list<string> $learnerIds The pupils.
	 *
	 * @return array<string, string>
	 */
	private function pupilNames(array $learnerIds): array {
		$names = [];
		foreach ($this->reader->profilesOf(learnerIds: $learnerIds) as $uid => $profile) {
			$names[(string)$uid] = trim((string)($profile['givenName'] ?? '') . ' ' . (string)($profile['familyName'] ?? ''));
		}

		return $names;
	}//end pupilNames()

	/**
	 * The authors' names, keyed by user id: the staff row's name, else the Nextcloud display name.
	 *
	 * @param list<array<string, mixed>>          $notes The notes.
	 * @param array<string, array<string, mixed>> $staff Staff rows by user id.
	 *
	 * @return array<string, string>
	 */
	private function authorNames(array $notes, array $staff): array {
		$names = [];
		foreach ($notes as $note) {
			$uid = (string)($note['authorId'] ?? '');
			if ($uid === '' || isset($names[$uid]) === true) {
				continue;
			}

			$name = trim((string)($staff[$uid]['name'] ?? ''));
			if ($name === '') {
				$name = (string)($this->users->getDisplayName($uid) ?? $uid);
			}

			$names[$uid] = $name;
		}

		return $names;
	}//end authorNames()

	/**
	 * Each staff member's first qualification ("zorgcoördinator"), for a colleague who teaches the class nothing.
	 *
	 * @param array<string, array<string, mixed>> $staff Staff rows by user id.
	 *
	 * @return array<string, string>
	 */
	private function firstQualifications(array $staff): array {
		$first = [];
		foreach ($staff as $uid => $row) {
			$what = (array)($row['qualifications'] ?? []);
			if (isset($what[0]) === true && is_string($what[0]) === true && $what[0] !== '') {
				$first[(string)$uid] = $what[0];
			}
		}

		return $first;
	}//end firstQualifications()

	/**
	 * The subject each teacher teaches the mentor's class, by course name.
	 *
	 * @param array<string, string> $subjectOf Teacher user id => course id.
	 *
	 * @return array<string, string>
	 */
	private function subjectNames(array $subjectOf): array {
		if ($subjectOf === []) {
			return [];
		}

		$courses = [];
		foreach ($this->reader->rows(schema: 'course') as $course) {
			$courses[self::idOf(row: $course)] = (string)($course['name'] ?? '');
		}

		return array_filter(array_map(static fn (string $courseId): string => ($courses[$courseId] ?? ''), $subjectOf));
	}//end subjectNames()

	/**
	 * The user, profile and enrolment ids of one group's pupils.
	 *
	 * @param array<string, mixed> $cohort The group.
	 *
	 * @return list<string>
	 */
	private function refsOfCohort(array $cohort): array {
		$refs = array_map('strval', array_values((array)($cohort['learnerIds'] ?? [])));
		foreach ($this->reader->rows(schema: 'enrolment', filters: ['cohortId' => self::idOf(row: $cohort)]) as $enrolment) {
			array_push($refs, (string)($enrolment['learnerRef'] ?? ''), (string)($enrolment['learnerId'] ?? ''), self::idOf(row: $enrolment));
		}

		return $refs;
	}//end refsOfCohort()

	/**
	 * The view the answer was read for.
	 *
	 * @param list<string>|null $pupilRefs The mentor class's pupils, or null.
	 *
	 * @return string
	 */
	private function viewOf(?array $pupilRefs): string {
		if ($pupilRefs === null) {
			return 'teacher';
		}

		return self::MENTOR_VIEW;
	}//end viewOf()
}//end class
