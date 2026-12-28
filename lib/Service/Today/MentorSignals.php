<?php

/**
 * Learniq Mentor Signals
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Signals in my class on a mentor's Today: one row per pupil of the groups
 * she mentors who has a signal, with its kind. A pupil's kind is the first of
 * attendance (an attendance flag not resolved), grades (a current final grade
 * below its pass mark), illness (reported ill for today) and care (a recent
 * dossier note by somebody else, or a support request still open). Takes the
 * rows already read, so every signal is a unit test.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateInterval;
use DateTimeImmutable;

/**
 * Finds and words the signals of a mentor's pupils.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */
final class MentorSignals {

	/**
	 * The kinds, in the order a pupil's kind is chosen and the rows are listed.
	 *
	 * @var list<string>
	 */
	public const KINDS = ['attendance', 'grades', 'illness', 'care'];

	/**
	 * Flag states that are still a signal.
	 *
	 * @var list<string>
	 */
	private const FLAG_OPEN = ['open', 'in-handling', 'reported'];

	/**
	 * Report states that do not count as illness.
	 *
	 * @var list<string>
	 */
	private const REPORT_VOID = ['rejected'];

	/**
	 * Support request states that are no signal: not sent yet, or decided.
	 *
	 * @var list<string>
	 */
	private const SUPPORT_DONE = ['draft', 'decided', 'closed'];

	/**
	 * A dossier note this many days old or newer is new.
	 *
	 * @var int
	 */
	public const NOTE_DAYS = 14;

	/**
	 * The pass mark of a final grade that names none.
	 *
	 * @var float
	 */
	private const PASS_MARK = 5.5;

	/**
	 * The signal of each pupil who has one, in KINDS order and then by pupil.
	 *
	 * @param array<string, true>                       $pupils     Her pupils (MentorGroupFacts::pupils()).
	 * @param array<string, array<string, mixed>>       $reportRows Today's reports by pupil (FirstTodayReader::groupsToday()).
	 * @param array<string, list<array<string, mixed>>> $sources    `flags`, `finalGrades` (current), `reports` (absence
	 *                                                              reports), `notes` (dossier notes), `supportRequests`.
	 * @param string                                    $uid        The mentor: her own notes are no news to her.
	 * @param string                                    $today      The reader's today, `Y-m-d`.
	 *
	 * @return list<array<string, mixed>> Each `{learnerId, kind}` with what the kind needs: `hours`; `failing`
	 *                                    (`[{course, value}]`) and `average`; `days`; `authorId` or `domain`.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 */
	public function signals(array $pupils, array $reportRows, array $sources, string $uid, string $today): array {
		$found = [];
		foreach (array_keys($pupils) as $learnerId) {
			$learnerId = (string)$learnerId;
			$signal    = $this->attendance(learnerId: $learnerId, flags: $this->sourceRows(sources: $sources, key: 'flags'))
				?? $this->grades(learnerId: $learnerId, grades: $this->sourceRows(sources: $sources, key: 'finalGrades'))
				?? $this->illness(
					learnerId: $learnerId,
					report: (array)($reportRows[$learnerId] ?? []),
					reports: $this->sourceRows(sources: $sources, key: 'reports'),
					today: $today
				)
				?? $this->care(learnerId: $learnerId, sources: $sources, uid: $uid, today: $today);
			if ($signal !== null) {
				$found[] = ['learnerId' => $learnerId] + $signal;
			}
		}

		usort(
			$found,
			static fn (array $one, array $two): int => [array_search($one['kind'], self::KINDS, true), $one['learnerId']]
				<=> [array_search($two['kind'], self::KINDS, true), $two['learnerId']]
		);

		return $found;
	}//end signals()

	/**
	 * An attendance flag on the pupil that is not resolved, with the lesson hours it was raised for.
	 *
	 * @param string                     $learnerId The pupil.
	 * @param list<array<string, mixed>> $flags     Attendance flags.
	 *
	 * @return array<string, mixed>|null
	 */
	private function attendance(string $learnerId, array $flags): ?array {
		foreach ($flags as $flag) {
			if (($flag['learnerId'] ?? null) === $learnerId && in_array(($flag['lifecycle'] ?? ''), self::FLAG_OPEN, true) === true) {
				return ['kind' => 'attendance', 'hours' => count((array)($flag['breachingRecordIds'] ?? []))];
			}
		}

		return null;
	}//end attendance()

	/**
	 * The pupil's current final grades below their pass mark, with the mean of all her current final grades.
	 *
	 * @param string                     $learnerId The pupil.
	 * @param list<array<string, mixed>> $grades    Current final grades.
	 *
	 * @return array<string, mixed>|null
	 */
	private function grades(string $learnerId, array $grades): ?array {
		$failing = [];
		$values  = [];
		foreach ($grades as $grade) {
			if (self::countsFor(grade: $grade, learnerId: $learnerId) === false) {
				continue;
			}

			$value = (float)$grade['value'];
			$values[] = $value;
			if (self::isFailing(grade: $grade, value: $value) === true) {
				$failing[] = ['course' => (string)($grade['courseName'] ?? ''), 'value' => $value];
			}
		}

		if ($failing === []) {
			return null;
		}

		return ['kind' => 'grades', 'failing' => $failing, 'average' => round((float)array_sum($values) / (float)count($values), 1)];
	}//end grades()

	/**
	 * Whether a grade is a current numeric final grade of the pupil.
	 *
	 * @param array<string, mixed> $grade     The final grade.
	 * @param string               $learnerId The pupil.
	 *
	 * @return bool
	 */
	private static function countsFor(array $grade, string $learnerId): bool {
		return ($grade['learnerId'] ?? null) === $learnerId
			&& is_numeric($grade['value'] ?? null) === true
			&& ($grade['current'] ?? true) !== false;
	}//end countsFor()

	/**
	 * Whether a grade did not pass: marked so, or below its pass mark (the school's default without one).
	 *
	 * @param array<string, mixed> $grade The final grade.
	 * @param float                $value Its value.
	 *
	 * @return bool
	 */
	private static function isFailing(array $grade, float $value): bool {
		$passMark = self::PASS_MARK;
		if (is_numeric($grade['passMark'] ?? null) === true) {
			$passMark = (float)$grade['passMark'];
		}

		return ($grade['passed'] ?? null) === false || $value < $passMark;
	}//end isFailing()

	/**
	 * The pupil reported ill for today, with the school days reported ill since the summer.
	 *
	 * @param string                     $learnerId The pupil.
	 * @param array<string, mixed>       $report    Her report that covers today, if any.
	 * @param list<array<string, mixed>> $reports   Absence reports.
	 * @param string                     $today     `Y-m-d`.
	 *
	 * @return array<string, mixed>|null
	 */
	private function illness(string $learnerId, array $report, array $reports, string $today): ?array {
		if (($report['reasonKind'] ?? null) !== 'illness') {
			return null;
		}

		$from = self::schoolYearStart(today: $today);
		$days = [];
		foreach ($reports as $row) {
			if (($row['learnerId'] ?? null) !== $learnerId || ($row['reasonKind'] ?? null) !== 'illness'
				|| in_array(($row['lifecycle'] ?? ''), self::REPORT_VOID, true) === true
			) {
				continue;
			}

			$days += self::schoolDays(
				from: max($from, substr((string)($row['dateFrom'] ?? ''), 0, 10)),
				until: min($today, substr((string)($row['dateTo'] ?? ($row['dateFrom'] ?? '')), 0, 10))
			);
		}

		$days[$today] = true;
		return ['kind' => 'illness', 'days' => count($days)];
	}//end illness()

	/**
	 * The pupil's newest dossier note by somebody else of the last NOTE_DAYS days, else a support request still open.
	 *
	 * @param string                                    $learnerId The pupil.
	 * @param array<string, list<array<string, mixed>>> $sources   The rows read.
	 * @param string                                    $uid       The mentor.
	 * @param string                                    $today     `Y-m-d`.
	 *
	 * @return array<string, mixed>|null
	 */
	private function care(string $learnerId, array $sources, string $uid, string $today): ?array {
		$since  = (new DateTimeImmutable($today))->sub(new DateInterval('P'.self::NOTE_DAYS.'D'))->format('Y-m-d');
		$newest = self::newestNote(
			notes: $this->sourceRows(sources: $sources, key: 'notes'),
			window: ['learnerId' => $learnerId, 'uid' => $uid, 'since' => $since, 'today' => $today]
		);
		if ($newest !== null) {
			return ['kind' => 'care', 'authorId' => $newest['authorId']];
		}

		return $this->openSupportRequest(learnerId: $learnerId, requests: $this->sourceRows(sources: $sources, key: 'supportRequests'));
	}//end care()

	/**
	 * The newest dossier note about the pupil that is new to the mentor.
	 *
	 * @param list<array<string, mixed>>                                         $notes  The dossier notes read.
	 * @param array{learnerId: string, uid: string, since: string, today: string} $window The pupil, the mentor and the days that are new, `Y-m-d`.
	 *
	 * @return array{date: string, authorId: string}|null The date and author, or null when none.
	 */
	private static function newestNote(array $notes, array $window): ?array {
		$newest = null;
		foreach ($notes as $note) {
			$date = substr((string)($note['date'] ?? ''), 0, 10);
			if (self::isNewNoteAbout(note: $note, window: $window) === false) {
				continue;
			}

			if ($newest === null || $date > $newest['date']) {
				$newest = ['date' => $date, 'authorId' => (string)$note['authorId']];
			}
		}

		return $newest;
	}//end newestNote()

	/**
	 * Whether a dossier note is about the pupil and new to the mentor.
	 *
	 * @param array<string, mixed>                                                $note   The note.
	 * @param array{learnerId: string, uid: string, since: string, today: string} $window The pupil, the mentor and the days that are new, `Y-m-d`.
	 *
	 * @return bool
	 */
	private static function isNewNoteAbout(array $note, array $window): bool {
		return ($note['learnerId'] ?? null) === $window['learnerId']
			&& self::newBySomebodyElse(note: $note, uid: $window['uid'], since: $window['since'], today: $window['today']) === true;
	}//end isNewNoteAbout()

	/**
	 * Whether a dossier note is new to the mentor: written by somebody else from a day on to today.
	 *
	 * @param array<string, mixed> $note  The note.
	 * @param string               $uid   The mentor.
	 * @param string               $since The first day that is new, `Y-m-d`.
	 * @param string               $today `Y-m-d`.
	 *
	 * @return bool
	 */
	private static function newBySomebodyElse(array $note, string $uid, string $since, string $today): bool {
		$date   = substr((string)($note['date'] ?? ''), 0, 10);
		$author = (string)($note['authorId'] ?? '');
		return $author !== '' && $author !== $uid && $date >= $since && $date <= $today;
	}//end newBySomebodyElse()

	/**
	 * A support request on the pupil that is sent and not yet decided.
	 *
	 * @param string                     $learnerId The pupil.
	 * @param list<array<string, mixed>> $requests  Support requests.
	 *
	 * @return array<string, mixed>|null
	 */
	private function openSupportRequest(string $learnerId, array $requests): ?array {
		foreach ($requests as $request) {
			if (($request['learnerId'] ?? null) === $learnerId && in_array(($request['lifecycle'] ?? ''), self::SUPPORT_DONE, true) === false) {
				return ['kind' => 'care', 'domain' => (string)($request['supportDomain'] ?? '')];
			}
		}

		return null;
	}//end openSupportRequest()

	/**
	 * A list of the sources, never null.
	 *
	 * @param array<string, list<array<string, mixed>>> $sources The rows read.
	 * @param string                                    $key     Which.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function sourceRows(array $sources, string $key): array {
		return array_values(array_filter((array)($sources[$key] ?? []), 'is_array'));
	}//end sourceRows()

	/**
	 * The first of August of the school year that holds today.
	 *
	 * @param string $today `Y-m-d`.
	 *
	 * @return string `Y-m-d`
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 */
	public static function schoolYearStart(string $today): string {
		$year = (int)substr($today, 0, 4);
		if ((int)substr($today, 5, 2) < 8) {
			$year--;
		}

		return sprintf('%04d-08-01', $year);
	}//end schoolYearStart()

	/**
	 * The weekdays from one day up to and including another, as a set.
	 *
	 * @param string $from  `Y-m-d`.
	 * @param string $until `Y-m-d`.
	 *
	 * @return array<string, true>
	 */
	private static function schoolDays(string $from, string $until): array {
		$days = [];
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) !== 1) {
			return $days;
		}

		for ($day = new DateTimeImmutable($from); $day->format('Y-m-d') <= $until; $day = $day->add(new DateInterval('P1D'))) {
			if ((int)$day->format('N') <= 5) {
				$days[$day->format('Y-m-d')] = true;
			}
		}

		return $days;
	}//end schoolDays()

}//end class
