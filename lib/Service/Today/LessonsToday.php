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
		$lessons = self::byStart(lessons: $this->hersOf(groups: $groups, uid: $uid));
		$nextId  = self::nextLessonId(lessons: $lessons, now: $now);
		$hours   = $this->hoursOf(groups: $groups);
		$rows    = [];
		$before  = null;
		foreach ($lessons as $lesson) {
			$hour = (new LessonFacts())->hourOf(session: $lesson['session']);
			$rows = array_merge($rows, $this->freeRowsBetween(before: $before, hour: $hour, hours: $hours, zone: $now->getTimezone()));
			$rows[] = $this->lessonRow(lesson: $lesson, nextId: $nextId, now: $now, tests: $tests);
			$before = ($hour ?? $before);
		}

		return $rows;
	}//end rows()

	/**
	 * The lessons of the groups that are the teacher's own.
	 *
	 * @param list<array<string, mixed>> $groups The groups of today.
	 * @param string                     $uid    The teacher.
	 *
	 * @return list<array{session: array<string, mixed>, group: array<string, mixed>}>
	 */
	private function hersOf(array $groups, string $uid): array {
		$lessons = [];
		foreach ($groups as $group) {
			foreach ((array)($group['sessions'] ?? []) as $session) {
				$session = (array)$session;
				if ((new LessonFacts())->isHers(session: $session, group: (array)$group, uid: $uid) === true) {
					$lessons[] = ['session' => $session, 'group' => (array)$group];
				}
			}
		}

		return $lessons;
	}//end hersOf()

	/**
	 * The lessons, first lesson first.
	 *
	 * @param list<array<string, mixed>> $lessons The lessons.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function byStart(array $lessons): array {
		usort(
			$lessons,
			static fn (array $one, array $two): int => strcmp((string)($one['session']['startsAt'] ?? ''), (string)($two['session']['startsAt'] ?? ''))
		);
		return $lessons;
	}//end byStart()

	/**
	 * The free-hour rows between her previous lesson hour and this one.
	 *
	 * @param int|null                        $before The hour of her previous lesson, null before the first.
	 * @param int|null                        $hour   The hour of this lesson.
	 * @param array<int, array<string, mixed>> $hours  The first session of every lesson hour.
	 * @param DateTimeZone                    $zone   Her time zone.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function freeRowsBetween(?int $before, ?int $hour, array $hours, DateTimeZone $zone): array {
		$rows = [];
		// No row when she has no earlier lesson or this one has no hour: the range is then empty.
		for ($free = (($before ?? $hour ?? 0) + 1); $free < ($hour ?? 0); $free++) {
			$rows[] = $this->freeRow(hour: $free, slot: ($hours[$free] ?? []), zone: $zone);
		}

		return $rows;
	}//end freeRowsBetween()

	/**
	 * The first session of every lesson hour across the groups, by hour.
	 *
	 * @param list<array<string, mixed>> $groups The groups with their sessions.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	private function hoursOf(array $groups): array {
		$hours = [];
		foreach ($groups as $group) {
			foreach ((array)($group['sessions'] ?? []) as $session) {
				$hour = (new LessonFacts())->hourOf(session: (array)$session);
				if ($hour !== null && isset($hours[$hour]) === false) {
					$hours[$hour] = (array)$session;
				}
			}
		}

		return $hours;
	}//end hoursOf()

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
		$isNext   = ($id !== '' && $id === $nextId);
		$pupils   = count((array)($cohort['learnerIds'] ?? []));
		// The summary reads the state before a test relabels it.
		$test     = (string)($tests[$id] ?? '');
		$summary  = $this->summaryOf(state: $state, tally: $tally, pupils: $pupils);
		$line     = $this->lineOf(
			parts: ['room' => self::roomOf(session: $session), 'summary' => $summary, 'test' => self::testShown(state: $state, test: $test)],
			isNext: $isNext
		);
		$fields   = new LessonRowFields();
		$state    = $fields->withTest(state: $state, test: $test);
		$date     = $fields->dateOf(starts: $starts, now: $now);
		$cohortId = self::idOf(row: $cohort);

		return ['id' => $id, 'kind' => 'lesson'] + self::labelsOf(lesson: ['session' => $session, 'cohort' => $cohort], zone: $now->getTimezone()) + [
			'line'       => $line,
			'state'      => $state,
			'stateLabel' => $this->stateLabel(state: $state),
			'next'       => $isNext,
			'cohortId'   => $cohortId,
			'date'       => $date,
			'fillPath'   => $fields->fillPathOf(state: $state, query: ['cohortId' => $cohortId, 'date' => $date, 'sessionId' => $id]),
		];
	}//end lessonRow()

	/**
	 * A lesson's line: room, summary, the test it holds and a note when it is her next lesson, blanks left out.
	 *
	 * @param array{room: string, summary: string, test: string} $parts  The room, the register summary and the test title shown.
	 * @param bool                                              $isNext Whether this is her next lesson.
	 *
	 * @return string
	 */
	private function lineOf(array $parts, bool $isNext): string {
		$all = array_merge([$parts['room'], $parts['summary']], $this->extraParts(test: $parts['test'], isNext: $isNext));
		return implode(' · ', array_values(array_filter($all, static fn (string $part): bool => $part !== '')));
	}//end lineOf()

	/**
	 * The parts a lesson's line adds after its room and summary: the title of
	 * a test it holds (unless cancelled; board vaartveld/LqToday 'SO
	 * spelling', pill Toets), and a note when it is her next lesson.
	 *
	 * @param string $test   The title of the lesson's test, or '' when it has none or is cancelled.
	 * @param bool   $isNext Whether this is her next lesson.
	 *
	 * @return array<int, string>
	 */
	private function extraParts(string $test, bool $isNext): array {
		$parts = [];
		if ($test !== '') {
			$parts[] = $test;
		}

		if ($isNext === true) {
			$parts[] = $this->l10n->t('your next lesson');
		}

		return $parts;
	}//end extraParts()

	/**
	 * The test title a lesson's line shows: none for a cancelled lesson.
	 *
	 * @param string $state The lesson's state before a test relabels it.
	 * @param string $test  The title of the lesson's test, or ''.
	 *
	 * @return string
	 */
	private static function testShown(string $state, string $test): string {
		if ($state === 'cancelled') {
			return '';
		}

		return $test;
	}//end testShown()

	/**
	 * A lesson's hour, time and title, as its row shows them.
	 *
	 * @param array<string, array<string, mixed>> $lesson `session`, the lesson, and `cohort`, its group's cohort.
	 * @param DateTimeZone                        $zone   Her time zone.
	 *
	 * @return array{hour: string, time: string, title: string}
	 */
	private static function labelsOf(array $lesson, DateTimeZone $zone): array {
		['session' => $session, 'cohort' => $cohort] = $lesson;
		$labels = new LessonLabels();
		return [
			'hour'  => $labels->hourText(hour: (new LessonFacts())->hourOf(session: $session)),
			'time'  => self::timeOf(session: $session, zone: $zone),
			'title' => $labels->titleOf(session: $session, cohortName: (string)($cohort['name'] ?? '')),
		];
	}//end labelsOf()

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
