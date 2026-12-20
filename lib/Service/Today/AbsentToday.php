<?php

/**
 * The rows of Absent in my lessons on a teacher's Today (board vaartveld/LqToday, "Afwezig in mijn lessen").
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use IntlDateFormatter;
use OCP\IL10N;

/**
 * Builds the rows of Absent in my lessons: who misses one of her lessons today, and why.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
 */
final class AbsentToday {
	use RowValues;

	/**
	 * Marks that say the pupil was there.
	 *
	 * @var list<string>
	 */
	private const THERE = ['present', 'late', 'left-early'];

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
	 * The pupils who miss one of her lessons today, by the start of the first one they miss, then by name.
	 *
	 * A pupil shows when an approved or open absence report covers today and
	 * one of her lessons (a report with lesson hours covers only those hours),
	 * or when the register of one of her lessons marks the pupil absent.
	 * Each group is `{cohort, sessions, marks, reportRows, subjectTeachers}`.
	 *
	 * @param list<array<string, mixed>>          $groups   Her groups of today.
	 * @param array<string, array<string, mixed>> $profiles The pupils' profiles by user id.
	 * @param string                              $uid      The teacher.
	 * @param DateTimeImmutable                   $now      Now, in the teacher's time zone.
	 *
	 * @return array{rows: list<array<string, mixed>>, absent: int, pupils: int, pupilsLine: string}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
	 */
	public function rows(array $groups, array $profiles, string $uid, DateTimeImmutable $now): array {
		$found  = [];
		$pupils = [];
		foreach ($groups as $group) {
			$group   = (array)$group;
			$lessons = self::herLessons(group: $group, uid: $uid);
			if ($lessons === []) {
				continue;
			}

			$pupils = array_replace($pupils, self::pupilsOf(cohort: (array)($group['cohort'] ?? [])));
			foreach ($lessons as $session) {
				$found = self::absencesOfLesson(found: $found, group: $group, session: $session);
			}
		}

		$rows = [];
		foreach ($found as $learnerId => $entry) {
			$rows[] = $this->row(learnerId: (string)$learnerId, entry: $entry, profile: (array)($profiles[$learnerId] ?? []), now: $now);
		}

		usort(
			$rows,
			static fn (array $one, array $two): int => [$one['order'], $one['name']] <=> [$two['order'], $two['name']]
		);

		return [
			'rows'       => $rows,
			'absent'     => count($rows),
			'pupils'     => count($pupils),
			'pupilsLine' => $this->l10n->n('of %n pupil', 'of %n pupils', count($pupils)),
		];
	}//end rows()

	/**
	 * The pupils of a cohort, as the keys of a set.
	 *
	 * @param array<string, mixed> $cohort The cohort.
	 *
	 * @return array<string, true>
	 */
	private static function pupilsOf(array $cohort): array {
		$pupils = [];
		foreach ((array)($cohort['learnerIds'] ?? []) as $learnerId) {
			if (is_string($learnerId) === true && $learnerId !== '') {
				$pupils[$learnerId] = true;
			}
		}

		return $pupils;
	}//end pupilsOf()

	/**
	 * The absent pupils found so far, with those the register and the reports of one lesson add.
	 *
	 * @param array<string|int, array<string, mixed>> $found   The pupils found so far, by learner id.
	 * @param array<string, mixed>                    $group   The group.
	 * @param array<string, mixed>                    $session The lesson.
	 *
	 * @return array<string|int, array<string, mixed>>
	 */
	private static function absencesOfLesson(array $found, array $group, array $session): array {
		$lesson = [
			'order'  => (string)($session['startsAt'] ?? ''),
			'cohort' => (array)($group['cohort'] ?? []),
			'hour'   => LessonsToday::hourOf(session: $session),
		];
		$marks  = (array)(((array)($group['marks'] ?? []))[self::idOf(row: $session)] ?? []);
		$found  = self::withMarks(found: $found, marks: $marks, lesson: $lesson);

		return self::withReports(found: $found, reports: (array)($group['reportRows'] ?? []), lesson: $lesson);
	}//end absencesOfLesson()

	/**
	 * The pupils found, with those the register of a lesson marks absent.
	 *
	 * @param array<string|int, array<string, mixed>> $found  The pupils found so far.
	 * @param array<string|int, mixed>                $marks  The register marks of the lesson by learner id.
	 * @param array<string, mixed>                    $lesson `order`, `cohort` and `hour`.
	 *
	 * @return array<string|int, array<string, mixed>>
	 */
	private static function withMarks(array $found, array $marks, array $lesson): array {
		foreach ($marks as $learnerId => $mark) {
			$status = (string)(((array)$mark)['status'] ?? '');
			if ($status === '' || in_array($status, self::THERE, true) === true || isset($found[$learnerId]) === true) {
				continue;
			}

			$found[$learnerId] = ($lesson + ['mark' => (array)$mark, 'report' => null]);
		}

		return $found;
	}//end withMarks()

	/**
	 * The pupils found, with those an absence report covers at the hour of a lesson.
	 *
	 * @param array<string|int, array<string, mixed>> $found   The pupils found so far.
	 * @param array<string|int, mixed>                $reports The absence reports by learner id.
	 * @param array<string, mixed>                    $lesson  `order`, `cohort` and `hour`.
	 *
	 * @return array<string|int, array<string, mixed>>
	 */
	private static function withReports(array $found, array $reports, array $lesson): array {
		foreach ($reports as $learnerId => $report) {
			$report = (array)$report;
			if (self::coversHour(report: $report, hour: $lesson['hour']) === false) {
				continue;
			}

			if (isset($found[$learnerId]) === false) {
				$found[$learnerId] = ($lesson + ['mark' => null, 'report' => $report]);
				continue;
			}

			$found[$learnerId]['report'] = ($found[$learnerId]['report'] ?? $report);
		}

		return $found;
	}//end withReports()

	/**
	 * Her lessons of a group today that are not cancelled, in order of start.
	 *
	 * @param array<string, mixed> $group The group.
	 * @param string               $uid   The teacher.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function herLessons(array $group, string $uid): array {
		$lessons = [];
		foreach ((array)($group['sessions'] ?? []) as $session) {
			$session = (array)$session;
			if (($session['lifecycle'] ?? '') !== 'cancelled' && LessonsToday::isHers(session: $session, group: $group, uid: $uid) === true) {
				$lessons[] = $session;
			}
		}

		usort(
			$lessons,
			static fn (array $one, array $two): int => strcmp((string)($one['startsAt'] ?? ''), (string)($two['startsAt'] ?? ''))
		);

		return $lessons;
	}//end herLessons()

	/**
	 * Whether a report covers a lesson hour: a report without hours covers the whole day.
	 *
	 * @param array<string, mixed> $report The report.
	 * @param int|null             $hour   The lesson hour, or null.
	 *
	 * @return bool
	 */
	private static function coversHour(array $report, ?int $hour): bool {
		$from = $report['fromLessonHour'] ?? null;
		if (is_numeric($from) === false || $hour === null) {
			return true;
		}

		$to = $report['toLessonHour'] ?? null;
		if (is_numeric($to) === false) {
			$to = $from;
		}

		return $hour >= (int)$from && $hour <= (int)$to;
	}//end coversHour()

	/**
	 * One pupil's row.
	 *
	 * @param string               $learnerId The pupil.
	 * @param array<string, mixed> $entry     Her first missed lesson, its group, mark and report.
	 * @param array<string, mixed> $profile   The pupil's profile.
	 * @param DateTimeImmutable    $now       Now.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $learnerId, array $entry, array $profile, DateTimeImmutable $now): array {
		$name = trim((string)($profile['fullName'] ?? ''));
		if ($name === '') {
			$name = trim((string)($profile['givenName'] ?? '') . ' ' . (string)($profile['familyName'] ?? ''));
		}

		if ($name === '') {
			$name = $learnerId;
		}

		$who    = $name;
		$cohort = (string)($entry['cohort']['name'] ?? '');
		if ($cohort !== '') {
			$who .= ' · ' . $cohort;
		}

		$why = $this->markText(mark: (array)($entry['mark'] ?? []), hour: $entry['hour']);
		if ($entry['report'] !== null) {
			$why = $this->reportText(report: (array)$entry['report'], learnerId: $learnerId, profile: $profile, now: $now);
		}

		return [
			'id'        => $learnerId,
			'order'     => (string)$entry['order'],
			'name'      => $name,
			'who'       => $who,
			'why'       => $why,
			'reported'  => $entry['report'] !== null,
			'cohortId'  => self::idOf(row: (array)$entry['cohort']),
		];
	}//end row()

	/**
	 * Why, from a report: "Ziek · gemeld door een ouder om 07:48 uur", "Tandarts in het 2e uur · vooraf gemeld", "Ziek sinds vrijdag".
	 *
	 * @param array<string, mixed> $report    The report.
	 * @param string               $learnerId The pupil.
	 * @param array<string, mixed> $profile   The pupil's profile.
	 * @param DateTimeImmutable    $now       Now.
	 *
	 * @return string
	 */
	private function reportText(array $report, string $learnerId, array $profile, DateTimeImmutable $now): string {
		$kind  = (string)($report['reasonKind'] ?? '');
		$today = $now->format('Y-m-d');
		$from  = substr((string)($report['dateFrom'] ?? ''), 0, 10);
		if ($kind === 'illness' && $from !== '' && $from < $today) {
			$since = DateTimeImmutable::createFromFormat('!Y-m-d', $from, $now->getTimezone());
			if ($since !== false) {
				return $this->l10n->t('Ill since %1$s', [$this->dayText(day: $since, now: $now)]);
			}
		}

		$what = $this->reasonText(report: $report);
		$fromHour = $report['fromLessonHour'] ?? null;
		if (is_numeric($fromHour) === true) {
			$toHour = $report['toLessonHour'] ?? null;
			if (is_numeric($toHour) === false || (int)$toHour === (int)$fromHour) {
				$what = $this->l10n->t('%1$s in lesson hour %2$s', [$what, (int)$fromHour]);
			} else {
				$what = $this->l10n->t('%1$s in lesson hours %2$s to %3$s', [$what, (int)$fromHour, (int)$toHour]);
			}
		}

		$parts = [$what, $this->reportedText(report: $report, learnerId: $learnerId, profile: $profile, now: $now)];

		return implode(' · ', array_values(array_filter($parts, static fn (string $part): bool => $part !== '')));
	}//end reportText()

	/**
	 * The reason in a word: Ill for an illness, else the parent's own words, else the reason's category.
	 *
	 * @param array<string, mixed> $report The report.
	 *
	 * @return string
	 */
	private function reasonText(array $report): string {
		$kind = (string)($report['reasonKind'] ?? '');
		if ($kind === 'illness') {
			return $this->l10n->t('Ill');
		}

		$reason = trim((string)($report['reason'] ?? ''));
		if ($reason !== '') {
			return $reason;
		}

		return match ($kind) {
			'medical-appointment' => $this->l10n->t('Medical appointment'),
			'family-circumstance' => $this->l10n->t('Family circumstance'),
			'religious-observance' => $this->l10n->t('Religious observance'),
			'bereavement' => $this->l10n->t('Bereavement'),
			default => $this->l10n->t('Reported absent'),
		};
	}//end reasonText()

	/**
	 * Who reported it and when: today with its time, or in advance.
	 *
	 * @param array<string, mixed> $report    The report.
	 * @param string               $learnerId The pupil.
	 * @param array<string, mixed> $profile   The pupil's profile.
	 * @param DateTimeImmutable    $now       Now.
	 *
	 * @return string
	 */
	private function reportedText(array $report, string $learnerId, array $profile, DateTimeImmutable $now): string {
		$filed = self::moment(value: ($report['created'] ?? ($report['@self']['created'] ?? null)));
		if ($filed === null) {
			return '';
		}

		$filed = $filed->setTimezone($now->getTimezone());
		if ($filed->format('Y-m-d') !== $now->format('Y-m-d')) {
			return $this->l10n->t('reported in advance');
		}

		$time = $filed->format('H:i');
		$by   = (string)($report['submittedBy'] ?? '');
		if ($by !== '' && in_array($by, (array)($profile['parentIds'] ?? []), true) === true) {
			return $this->l10n->t('reported by a parent at %1$s', [$time]);
		}

		if ($by !== '' && $by === $learnerId) {
			return $this->l10n->t('reported by the pupil at %1$s', [$time]);
		}

		return $this->l10n->t('reported at %1$s', [$time]);
	}//end reportedText()

	/**
	 * Why, from the register alone: absent without a report, or ill, in a lesson hour.
	 *
	 * @param array<string, mixed> $mark The mark.
	 * @param int|null             $hour Its lesson hour.
	 *
	 * @return string
	 */
	private function markText(array $mark, ?int $hour): string {
		$what = $this->l10n->t('Absent');
		if (($mark['absenceReasonKind'] ?? null) === 'illness') {
			$what = $this->l10n->t('Ill');
		} else if (($mark['status'] ?? '') === 'absent-unexcused') {
			$what = $this->l10n->t('Absent without a report');
		}

		if ($hour === null) {
			return $what;
		}

		return $this->l10n->t('%1$s in lesson hour %2$s', [$what, $hour]);
	}//end markText()

	/**
	 * A day near today by its weekday ("vrijdag"), else by its date ("2 oktober").
	 *
	 * @param DateTimeImmutable $day The day.
	 * @param DateTimeImmutable $now Now.
	 *
	 * @return string
	 */
	private function dayText(DateTimeImmutable $day, DateTimeImmutable $now): string {
		$pattern = 'd MMMM';
		if ((int)$now->setTime(0, 0)->diff($day)->days < 7) {
			$pattern = 'EEEE';
		}

		$formatter = new IntlDateFormatter(
			$this->l10n->getLanguageCode(),
			IntlDateFormatter::FULL,
			IntlDateFormatter::NONE,
			$day->getTimezone(),
			IntlDateFormatter::GREGORIAN,
			$pattern
		);
		$text      = $formatter->format($day);
		if (is_string($text) === false) {
			return $day->format('Y-m-d');
		}

		return $text;
	}//end dayText()
}//end class
