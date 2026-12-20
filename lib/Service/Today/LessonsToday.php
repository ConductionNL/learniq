<?php

/**
 * Learniq Lessons Today
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rows of "My lessons today" on a teacher's Today: her own lessons of the
 * day in order, each with its lesson hour, its time, subject and group, its
 * room and what its register says, and a free hour between two of her lessons
 * as a row of its own. Takes the groups already read (FirstTodayReader), so
 * every state is a unit test.
 *
 * A lesson is hers when she covers it, when the group's subject teacher
 * assignments name her for its course, when it has no course and she is the
 * group's mentor (the mentor hour), or when the group has no subject teacher
 * assignments at all (a group with one teacher for every lesson).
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCP\IL10N;

/**
 * Builds the rows of My lessons today.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */
final class LessonsToday {
	use RowValues;

	/**
	 * The roll-call page a lesson to fill in opens.
	 *
	 * @var string
	 */
	public const ROLL_CALL_PATH = '/attendance/roll-call';

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The rows, first lesson first.
	 *
	 * Each group is `{cohort, sessions, tallies, subjectTeachers}`: `tallies`
	 * holds per lesson id the saved marks by kind (present, late, ill, absent,
	 * marks), `subjectTeachers` per course id the teachers' user ids.
	 *
	 * @param list<array<string, mixed>> $groups The groups of today.
	 * @param string                     $uid    The teacher.
	 * @param DateTimeImmutable          $now    Now, in the teacher's time zone.
	 * @param array<string, string>      $tests  Per lesson id the title of the test it holds (a published assignment on it that counts in a plan).
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function rows(array $groups, string $uid, DateTimeImmutable $now, array $tests=[]): array {
		$zone    = $now->getTimezone();
		$lessons = self::herLessons(groups: $groups, uid: $uid);
		$hours   = self::sessionPerHour(groups: $groups);
		$nextId  = self::nextLessonId(lessons: $lessons, now: $now);
		$rows    = [];
		$before  = null;
		foreach ($lessons as $lesson) {
			$hour = self::hourOf(session: $lesson['session']);
			foreach (self::freeHours(before: ($before ?? $hour ?? 0), hour: ($hour ?? 0)) as $free) {
				$rows[] = $this->freeRow(hour: $free, slot: ($hours[$free] ?? []), zone: $zone);
			}

			$rows[] = $this->lessonRow(lesson: $lesson, nextId: $nextId, now: $now, tests: $tests);
			$before = ($hour ?? $before);
		}

		return $rows;
	}//end rows()

	/**
	 * Her lessons of the groups, in order of start.
	 *
	 * @param list<array<string, mixed>> $groups The groups of today.
	 * @param string                     $uid    The teacher.
	 *
	 * @return list<array{session: array<string, mixed>, group: array<string, mixed>}>
	 */
	private static function herLessons(array $groups, string $uid): array {
		$lessons = [];
		foreach ($groups as $group) {
			foreach ((array)($group['sessions'] ?? []) as $session) {
				if (self::isHers(session: (array)$session, group: (array)$group, uid: $uid) === true) {
					$lessons[] = ['session' => (array)$session, 'group' => (array)$group];
				}
			}
		}

		usort(
			$lessons,
			static fn (array $one, array $two): int => strcmp((string)($one['session']['startsAt'] ?? ''), (string)($two['session']['startsAt'] ?? ''))
		);

		return $lessons;
	}//end herLessons()

	/**
	 * The first session of the groups at each lesson hour, to read the time of a free hour from.
	 *
	 * @param list<array<string, mixed>> $groups The groups of today.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function sessionPerHour(array $groups): array {
		$hours = [];
		foreach ($groups as $group) {
			foreach ((array)($group['sessions'] ?? []) as $session) {
				$hour = self::hourOf(session: (array)$session);
				if ($hour !== null && isset($hours[$hour]) === false) {
					$hours[$hour] = (array)$session;
				}
			}
		}

		return $hours;
	}//end sessionPerHour()

	/**
	 * The lesson hours strictly between the previous lesson's hour and this one's.
	 *
	 * @param int $before The hour of the previous lesson.
	 * @param int $hour   The hour of this lesson.
	 *
	 * @return list<int>
	 */
	private static function freeHours(int $before, int $hour): array {
		$between = static fn (int $free): bool => ($free > $before && $free < $hour);

		return array_values(array_filter(range(($before + 1), ($hour - 1)), $between));
	}//end freeHours()

	/**
	 * The saved marks of one lesson by kind.
	 *
	 * Present counts the pupils who were there (also those who left early),
	 * late those who came late, ill an absence for illness, absent every
	 * other absence.
	 *
	 * @param array<string, array<string, mixed>> $marks The lesson's marks by pupil.
	 *
	 * @return array{marks: int, present: int, late: int, ill: int, absent: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public static function tally(array $marks): array {
		$tally = ['marks' => 0, 'present' => 0, 'late' => 0, 'ill' => 0, 'absent' => 0];
		foreach ($marks as $mark) {
			$status = (string)($mark['status'] ?? '');
			if ($status === '') {
				continue;
			}

			$tally['marks']++;
			if ($status === 'present' || $status === 'left-early') {
				$tally['present']++;
				continue;
			}

			if ($status === 'late') {
				$tally['late']++;
				continue;
			}

			if (($mark['absenceReasonKind'] ?? null) === 'illness') {
				$tally['ill']++;
				continue;
			}

			$tally['absent']++;
		}//end foreach

		return $tally;
	}//end tally()

	/**
	 * Whether a lesson of the group is the teacher's own.
	 *
	 * @param array<string, mixed> $session The lesson.
	 * @param array<string, mixed> $group   Its group.
	 * @param string               $uid     The teacher.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public static function isHers(array $session, array $group, string $uid): bool {
		if (($session['substituteTeacherId'] ?? null) === $uid) {
			return true;
		}

		$teachers = (array)($group['subjectTeachers'] ?? []);
		$courseId = (string)($session['courseId'] ?? '');
		if ($courseId === '') {
			$mentorId = ((array)($group['cohort'] ?? []))['mentorId'] ?? null;
			return $teachers === [] || $mentorId === $uid;
		}

		if ($teachers === []) {
			return true;
		}

		return in_array($uid, (array)($teachers[$courseId] ?? []), true);
	}//end isHers()

	/**
	 * The id of the teacher's next lesson: the first one not cancelled that starts after now.
	 *
	 * @param list<array<string, mixed>> $lessons Her lessons, in order.
	 * @param DateTimeImmutable          $now     Now.
	 *
	 * @return string|null
	 */
	private static function nextLessonId(array $lessons, DateTimeImmutable $now): ?string {
		foreach ($lessons as $lesson) {
			$starts = self::moment(value: ($lesson['session']['startsAt'] ?? null));
			if ($starts !== null && $starts > $now && self::isCancelled(session: $lesson['session']) === false) {
				return self::idOf(row: $lesson['session']);
			}
		}

		return null;
	}//end nextLessonId()

	/**
	 * One lesson's row.
	 *
	 * @param array{session: array<string, mixed>, group: array<string, mixed>} $lesson The lesson and its group.
	 * @param string|null                                                       $nextId Her next lesson.
	 * @param DateTimeImmutable                                                 $now    Now.
	 * @param array<string, string>                                             $tests  Per lesson id the title of its test.
	 *
	 * @return array<string, mixed>
	 */
	private function lessonRow(array $lesson, ?string $nextId, DateTimeImmutable $now, array $tests=[]): array {
		$session  = $lesson['session'];
		$group    = $lesson['group'];
		$cohort   = (array)($group['cohort'] ?? []);
		$id       = self::idOf(row: $session);
		$tally    = (array)(((array)($group['tallies'] ?? []))[$id] ?? []);
		$starts   = self::moment(value: ($session['startsAt'] ?? null));
		$state    = self::stateOf(session: $session, marks: (int)($tally['marks'] ?? 0), starts: $starts, now: $now);
		$summary  = $this->summaryOf(state: $state, tally: $tally, pupils: count((array)($cohort['learnerIds'] ?? [])));
		// A lesson still to come that holds a test says so (board vaartveld/LqToday 'SO spelling', pill Toets).
		$test     = (string)($tests[$id] ?? '');
		$line     = $this->lineOf(room: self::roomOf(session: $session), summary: $summary, testPart: self::testPart(state: $state, test: $test), isNext: ($id !== '' && $id === $nextId));
		$state    = self::stateWithTest(state: $state, test: $test);

		$date     = self::dayOf(starts: $starts, now: $now);
		$cohortId = self::idOf(row: $cohort);
		$fillPath = self::fillPathOf(state: $state, query: ['cohortId' => $cohortId, 'date' => $date, 'sessionId' => $id]);

		return [
			'id'         => $id,
			'kind'       => 'lesson',
			'hour'       => self::hourText(hour: self::hourOf(session: $session)),
			'time'       => self::timeOf(session: $session, zone: $now->getTimezone()),
			'title'      => self::titleOf(session: $session, cohortName: (string)($cohort['name'] ?? '')),
			'line'       => $line,
			'state'      => $state,
			'stateLabel' => $this->stateLabel(state: $state),
			'next'       => ($id !== '' && $id === $nextId),
			'cohortId'   => $cohortId,
			'date'       => $date,
			'fillPath'   => $fillPath,
		];
	}//end lessonRow()

	/**
	 * A lesson's line: room, summary, test and "your next lesson", the empty ones left out.
	 *
	 * @param string $room     Its room text.
	 * @param string $summary  Its attendance summary.
	 * @param string $testPart Its test part, '' for none.
	 * @param bool   $isNext   Whether it is her next lesson.
	 *
	 * @return string
	 */
	private function lineOf(string $room, string $summary, string $testPart, bool $isNext): string {
		$parts = [$room, $summary, $testPart];
		if ($isNext === true) {
			$parts[] = $this->l10n->t('your next lesson');
		}

		return implode(' · ', array_values(array_filter($parts, static fn (string $part): bool => $part !== '')));
	}//end lineOf()

	/**
	 * The test title shown on a lesson's line, '' for none or a cancelled lesson.
	 *
	 * @param string $state The lesson's state.
	 * @param string $test  The title of its test, '' for none.
	 *
	 * @return string
	 */
	private static function testPart(string $state, string $test): string {
		if ($state === 'cancelled') {
			return '';
		}

		return $test;
	}//end testPart()

	/**
	 * A lesson still to come that holds a test shows the test state.
	 *
	 * @param string $state The lesson's state.
	 * @param string $test  The title of its test, '' for none.
	 *
	 * @return string
	 */
	private static function stateWithTest(string $state, string $test): string {
		if ($test !== '' && $state === 'later') {
			return 'test';
		}

		return $state;
	}//end stateWithTest()

	/**
	 * The lesson's day in her time zone, '' without a start.
	 *
	 * @param DateTimeImmutable|null $starts The lesson's start.
	 * @param DateTimeImmutable      $now    Now.
	 *
	 * @return string `Y-m-d` or ''.
	 */
	private static function dayOf(?DateTimeImmutable $starts, DateTimeImmutable $now): string {
		if ($starts === null) {
			return '';
		}

		return $starts->setTimezone($now->getTimezone())->format('Y-m-d');
	}//end dayOf()

	/**
	 * The roll-call link of an open lesson, '' for any other state.
	 *
	 * @param string               $state The lesson's state.
	 * @param array<string, string> $query cohortId, date and sessionId.
	 *
	 * @return string
	 */
	private static function fillPathOf(string $state, array $query): string {
		if ($state !== 'open') {
			return '';
		}

		return self::ROLL_CALL_PATH . '?' . http_build_query($query);
	}//end fillPathOf()

	/**
	 * A free hour between two of her lessons.
	 *
	 * @param int                  $hour The lesson hour.
	 * @param array<string, mixed> $slot A lesson of her groups in that hour, for its time.
	 * @param DateTimeZone         $zone Her time zone.
	 *
	 * @return array<string, mixed>
	 */
	private function freeRow(int $hour, array $slot, DateTimeZone $zone): array {
		return [
			'id'         => 'free-' . $hour,
			'kind'       => 'free',
			'hour'       => (string)$hour,
			'time'       => self::timeOf(session: $slot, zone: $zone),
			'title'      => $this->l10n->t('Free period'),
			'line'       => $this->l10n->t('No lesson'),
			'state'      => 'free',
			'stateLabel' => '',
			'next'       => false,
			'cohortId'   => '',
			'date'       => '',
			'fillPath'   => '',
		];
	}//end freeRow()

	/**
	 * What a lesson's register says: cancelled, filled (marks saved), open
	 * (started without marks) or later (not started).
	 *
	 * @param array<string, mixed>   $session The lesson.
	 * @param int                    $marks   Its saved marks.
	 * @param DateTimeImmutable|null $starts  Its start.
	 * @param DateTimeImmutable      $now     Now.
	 *
	 * @return string
	 */
	private static function stateOf(array $session, int $marks, ?DateTimeImmutable $starts, DateTimeImmutable $now): string {
		if (self::isCancelled(session: $session) === true) {
			return 'cancelled';
		}

		if ($marks > 0) {
			return 'filled';
		}

		if ($starts !== null && $starts <= $now) {
			return 'open';
		}

		return 'later';
	}//end stateOf()

	/**
	 * The pill of a state.
	 *
	 * @param string $state The state.
	 *
	 * @return string
	 */
	private function stateLabel(string $state): string {
		return match ($state) {
			'cancelled' => $this->l10n->t('Cancelled'),
			'test' => $this->l10n->t('Test'),
			'filled' => $this->l10n->t('Filled in'),
			'open' => $this->l10n->t('To fill in'),
			default => $this->l10n->t('Later'),
		};
	}//end stateLabel()

	/**
	 * The line's summary: the marks of a filled register, else the group's size.
	 *
	 * @param string               $state  The state.
	 * @param array<string, mixed> $tally  The lesson's marks by kind.
	 * @param int                  $pupils The group's size.
	 *
	 * @return string
	 */
	private function summaryOf(string $state, array $tally, int $pupils): string {
		if ($state === 'cancelled') {
			return '';
		}

		if ($state !== 'filled') {
			if ($pupils === 0) {
				return '';
			}

			return $this->l10n->n('%n pupil', '%n pupils', $pupils);
		}

		$parts = [$this->l10n->t('%1$s present', [(int)($tally['present'] ?? 0)])];
		if ((int)($tally['ill'] ?? 0) > 0) {
			$parts[] = $this->l10n->t('%1$s ill', [(int)$tally['ill']]);
		}

		if ((int)($tally['late'] ?? 0) > 0) {
			$parts[] = $this->l10n->t('%1$s late', [(int)$tally['late']]);
		}

		if ((int)($tally['absent'] ?? 0) > 0) {
			$parts[] = $this->l10n->t('%1$s absent', [(int)$tally['absent']]);
		}

		return implode(', ', $parts);
	}//end summaryOf()

	/**
	 * The lesson's title with its group, unless the title already names it ("Nederlands · 3HV-B").
	 *
	 * @param array<string, mixed> $session    The lesson.
	 * @param string               $cohortName The group's name.
	 *
	 * @return string
	 */
	private static function titleOf(array $session, string $cohortName): string {
		$title = trim((string)($session['title'] ?? ''));
		if ($cohortName === '' || str_contains($title, $cohortName) === true) {
			return $title;
		}

		if ($title === '') {
			return $cohortName;
		}

		return $title . ' · ' . $cohortName;
	}//end titleOf()

	/**
	 * The lesson's room: its location as written.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return string
	 */
	private static function roomOf(array $session): string {
		return trim((string)($session['location'] ?? ''));
	}//end roomOf()

	/**
	 * The lesson's time, start to end in the teacher's zone ("08:30 - 09:20").
	 *
	 * @param array<string, mixed> $session The lesson.
	 * @param DateTimeZone         $zone    Her time zone.
	 *
	 * @return string
	 */
	private static function timeOf(array $session, DateTimeZone $zone): string {
		$starts = self::moment(value: ($session['startsAt'] ?? null));
		if ($starts === null) {
			return '';
		}

		$time = $starts->setTimezone($zone)->format('H:i');
		$ends = self::moment(value: ($session['endsAt'] ?? null));
		if ($ends !== null) {
			$time .= ' - ' . $ends->setTimezone($zone)->format('H:i');
		}

		return $time;
	}//end timeOf()

	/**
	 * The lesson hour, or null when the lesson has none.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public static function hourOf(array $session): ?int {
		$hour = $session['lessonHour'] ?? null;
		if (is_int($hour) === true && $hour > 0) {
			return $hour;
		}

		if (is_string($hour) === true && ctype_digit($hour) === true && (int)$hour > 0) {
			return (int)$hour;
		}

		return null;
	}//end hourOf()

	/**
	 * The lesson hour as text, '' without one.
	 *
	 * @param int|null $hour The hour.
	 *
	 * @return string
	 */
	private static function hourText(?int $hour): string {
		if ($hour === null) {
			return '';
		}

		return (string)$hour;
	}//end hourText()

	/**
	 * Whether the lesson is cancelled.
	 *
	 * @param array<string, mixed> $session The lesson.
	 *
	 * @return bool
	 */
	private static function isCancelled(array $session): bool {
		return ($session['lifecycle'] ?? null) === 'cancelled';
	}//end isCancelled()
}//end class
