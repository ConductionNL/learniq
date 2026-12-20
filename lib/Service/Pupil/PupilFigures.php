<?php

/**
 * Learniq Pupil Figures
 *
 * The key figures at the top of a pupil's page, as board vaartveld/LqDetail
 * draws them: the average with how many subjects are sufficient ("6,7 · 7 van
 * 8 vakken voldoende"), present this year with the days absent ("98% · 1 dag
 * afwezig") and the times late with the last one ("2 keer · laatst op ma 28
 * sep"). Pure: the records, the school days and the words are passed in.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use NumberFormatter;
use OCP\IL10N;

/**
 * Works out a pupil's key figures and words their lines.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
 */
class PupilFigures {

	/**
	 * A hand-in in one of these stages closes the work for her.
	 *
	 * @var list<string>
	 */
	private const HANDED_IN = ['submitted', 'late', 'returned'];

	/**
	 * The figures and their lines.
	 *
	 * @param list<array<string, mixed>> $grades     The pupil's grade entries.
	 * @param array<string, mixed>|null  $summary    This school year's attendance summary, or null.
	 * @param int|null                   $schoolDays The school days held this school year up to today.
	 * @param list<array<string, mixed>> $lateMarks  The pupil's register marks of being late.
	 * @param IL10N                      $l10n       Words.
	 * @param DateTimeZone               $zone       The school's zone, for the last late day.
	 * @param list<string>               $skipScales Grade scales that do not count (bands such as onvoldoende/voldoende/goed).
	 *
	 * @return array<string, mixed> average, averageLine, presentPercent, presentLine, lateCount, lateLine and subjects.
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public static function of(
		array $grades,
		?array $summary,
		?int $schoolDays,
		array $lateMarks,
		IL10N $l10n,
		DateTimeZone $zone,
		array $skipScales=[]
	): array {
		$bySubject  = self::subjectAverages(grades: $grades, skipScales: $skipScales);
		$absentDays = (int)($summary['absentDays'] ?? 0);
		$lastLate   = self::lastLate(marks: $lateMarks, zone: $zone);

		return [
			'average'        => self::average(grades: $grades, skipScales: $skipScales),
			'averageLine'    => self::averageLine(bySubject: $bySubject, l10n: $l10n),
			'presentPercent' => PupilList::presentPercent(schoolDays: $schoolDays, absentDays: $absentDays),
			'presentLine'    => self::presentLine(absentDays: $absentDays, l10n: $l10n),
			'lateCount'      => max((int)($summary['lateCount'] ?? 0), count($lateMarks)),
			'lateLine'       => self::lateLine(lastLate: $lastLate, l10n: $l10n),
			'subjects'       => self::subjectRows(bySubject: $bySubject, l10n: $l10n),
		];
	}//end of()

	/**
	 * "3 of 4 subjects sufficient", or empty without subject averages.
	 *
	 * @param array<string, float> $bySubject Average per subject.
	 * @param IL10N                $l10n      Words.
	 *
	 * @return string
	 */
	private static function averageLine(array $bySubject, IL10N $l10n): string {
		if ($bySubject === []) {
			return '';
		}

		$sufficient = count(array_filter($bySubject, static fn (float $value): bool => $value >= PupilList::INSUFFICIENT_BELOW));

		return $l10n->t('%1$s of %2$s subjects sufficient', [(string)$sufficient, (string)count($bySubject)]);
	}//end averageLine()

	/**
	 * "2 days absent", or "No days absent".
	 *
	 * @param int   $absentDays Days absent this school year.
	 * @param IL10N $l10n       Words.
	 *
	 * @return string
	 */
	private static function presentLine(int $absentDays, IL10N $l10n): string {
		if ($absentDays === 0) {
			return $l10n->t('No days absent');
		}

		return $l10n->n('%n day absent', '%n days absent', $absentDays);
	}//end presentLine()

	/**
	 * "last on <day>", or empty when she was never late.
	 *
	 * @param DateTimeImmutable|null $lastLate The last day she was late.
	 * @param IL10N                  $l10n     Words.
	 *
	 * @return string
	 */
	private static function lateLine(?DateTimeImmutable $lastLate, IL10N $l10n): string {
		if ($lastLate === null) {
			return '';
		}

		return $l10n->t('last on %s', [self::shortDay(date: $lastLate, l10n: $l10n)]);
	}//end lateLine()

	/**
	 * Her open homework (board vaartveld/LqDetail "Open huiswerk · leesverslag,
	 * vandaag"): published work that lists her, due today or earlier, that she
	 * has not handed in (a hand-in submitted, late or returned closes it); a
	 * test (an assignment with a curriculum plan component) is no homework. The
	 * line names the open work due last, with "today" or the day it was due.
	 *
	 * @param list<array<string, mixed>> $assignments Published assignments of her groups.
	 * @param list<array<string, mixed>> $submissions Her hand-ins.
	 * @param string                     $profileId   Her LearnerProfile uuid.
	 * @param string                     $today       Today, Y-m-d in the school's zone.
	 * @param DateTimeZone               $zone        The school's zone.
	 * @param IL10N                      $l10n        Words.
	 *
	 * @return array{openHomework: int, homeworkLine: string}
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-opens-with-a-header-one-next-step-and-the-people-around-the-pupil
	 */
	public static function homework(
		array $assignments,
		array $submissions,
		string $profileId,
		string $today,
		DateTimeZone $zone,
		IL10N $l10n
	): array {
		$closed = self::handedInIds(submissions: $submissions);
		$open   = [];
		foreach ($assignments as $assignment) {
			if (self::isHomework(assignment: $assignment) === false || isset($closed[self::assignmentId(assignment: $assignment)]) === true
				|| self::namesPupil(assignment: $assignment, profileId: $profileId) === false
			) {
				continue;
			}

			$due = self::dueOf(assignment: $assignment, zone: $zone);
			if ($due === null || $due->format('Y-m-d') > $today) {
				continue;
			}

			$open[] = ['title' => trim((string)($assignment['title'] ?? '')), 'due' => $due];
		}

		if ($open === []) {
			return ['openHomework' => 0, 'homeworkLine' => $l10n->t('Nothing open')];
		}

		usort($open, static fn (array $a, array $b): int => $b['due'] <=> $a['due']);
		$last = $open[0];
		$line = $l10n->t('%1$s, since %2$s', [$last['title'], self::shortDay(date: $last['due'], l10n: $l10n)]);
		if ($last['due']->format('Y-m-d') === $today) {
			$line = $l10n->t('%s, today', [$last['title']]);
		}

		return ['openHomework' => count($open), 'homeworkLine' => $line];
	}//end homework()

	/**
	 * The ids of the assignments she already handed in.
	 *
	 * @param list<array<string, mixed>> $submissions Her hand-ins.
	 *
	 * @return array<string, true>
	 */
	private static function handedInIds(array $submissions): array {
		$closed = [];
		foreach ($submissions as $submission) {
			if (in_array((string)($submission['lifecycle'] ?? ''), self::HANDED_IN, true) === true) {
				$closed[(string)($submission['assignmentId'] ?? '')] = true;
			}
		}

		return $closed;
	}//end handedInIds()

	/**
	 * Whether an assignment is published homework: a test (a part of the curriculum plan, as the weekrooster reads it) is none.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 *
	 * @return bool
	 */
	private static function isHomework(array $assignment): bool {
		return (self::assignmentId(assignment: $assignment) !== '' && (string)($assignment['lifecycle'] ?? '') === 'published'
			&& (string)($assignment['curriculumPlanComponentId'] ?? '') === '');
	}//end isHomework()

	/**
	 * The id of an assignment, from its `id` or else its `uuid`.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 *
	 * @return string
	 */
	private static function assignmentId(array $assignment): string {
		return (string)($assignment['id'] ?? ($assignment['uuid'] ?? ''));
	}//end assignmentId()

	/**
	 * Whether an assignment names the pupil's profile among its learners.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 * @param string               $profileId  Her LearnerProfile uuid.
	 *
	 * @return bool
	 */
	private static function namesPupil(array $assignment, string $profileId): bool {
		return ($profileId !== '' && in_array($profileId, (array)($assignment['learnerRefs'] ?? []), true) === true);
	}//end namesPupil()

	/**
	 * When an assignment is due in the school's zone, or null without a readable date.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 * @param DateTimeZone         $zone       The school's zone.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function dueOf(array $assignment, DateTimeZone $zone): ?DateTimeImmutable {
		$stamp = strtotime((string)($assignment['dueAt'] ?? ''));
		if ($stamp === false) {
			return null;
		}

		return (new DateTimeImmutable('@' . $stamp))->setTimezone($zone);
	}//end dueOf()

	/**
	 * The weighted average of the counting grades, one decimal, or null without any.
	 *
	 * @param list<array<string, mixed>> $grades     The grade entries.
	 * @param list<string>               $skipScales Grade scales that do not count.
	 *
	 * @return float|null
	 */
	private static function average(array $grades, array $skipScales=[]): ?float {
		$sum = 0.0;
		$weights = 0.0;
		foreach ($grades as $entry) {
			$value = PupilList::countingValue(entry: $entry, skipScales: $skipScales);
			if ($value === null) {
				continue;
			}

			$weight = PupilList::weightOf(entry: $entry);
			$sum += ($value * $weight);
			$weights += $weight;
		}

		if ($weights <= 0) {
			return null;
		}

		return round($sum / $weights, 1);
	}//end average()

	/**
	 * The weighted average per subject (course name, else course id) of the counting grades.
	 *
	 * @param list<array<string, mixed>> $grades     The grade entries.
	 * @param list<string>               $skipScales Grade scales that do not count.
	 *
	 * @return array<string, float>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public static function subjectAverages(array $grades, array $skipScales=[]): array {
		$sums = [];
		$weights = [];
		foreach ($grades as $entry) {
			$value = PupilList::countingValue(entry: $entry, skipScales: $skipScales);
			$subject = trim((string)($entry['courseName'] ?? ''));
			if ($subject === '') {
				$subject = (string)($entry['courseId'] ?? '');
			}

			if ($value === null || $subject === '') {
				continue;
			}

			$weight = PupilList::weightOf(entry: $entry);
			$sums[$subject] = (($sums[$subject] ?? 0.0) + ($value * $weight));
			$weights[$subject] = (($weights[$subject] ?? 0.0) + $weight);
		}

		$averages = [];
		foreach ($sums as $subject => $sum) {
			$averages[$subject] = round($sum / $weights[$subject], 1);
		}

		return $averages;
	}//end subjectAverages()

	/**
	 * One row per subject for the grades-per-subject card, by subject name:
	 * `{subject, average, averageText, scale, below}`, `below` 'below' when
	 * the average is under 5,5, else ''.
	 *
	 * @param array<string, float> $bySubject The average per subject.
	 * @param IL10N                $l10n      The reader's language, for the number.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function subjectRows(array $bySubject, IL10N $l10n): array {
		ksort($bySubject, SORT_NATURAL | SORT_FLAG_CASE);
		$number = new NumberFormatter($l10n->getLocaleCode(), NumberFormatter::DECIMAL);
		$number->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, 1);
		$number->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 1);

		$rows = [];
		foreach ($bySubject as $subject => $average) {
			$text = $number->format($average);
			if ($text === false) {
				$text = (string)$average;
			}

			$below = '';
			if ($average < PupilList::INSUFFICIENT_BELOW) {
				$below = 'below';
			}

			$rows[] = [
				'subject'     => (string)$subject,
				'average'     => $average,
				'averageText' => $text,
				'scale'       => 10,
				'below'       => $below,
			];
		}

		return $rows;
	}//end subjectRows()

	/**
	 * The day of the latest late mark, in the school's zone, or null.
	 *
	 * @param list<array<string, mixed>> $marks The late marks.
	 * @param DateTimeZone               $zone  The school's zone.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function lastLate(array $marks, DateTimeZone $zone): ?DateTimeImmutable {
		$latest = null;
		foreach ($marks as $mark) {
			$stamp = strtotime((string)($mark['markedAt'] ?? ''));
			if ($stamp !== false && ($latest === null || $stamp > $latest)) {
				$latest = $stamp;
			}
		}

		if ($latest === null) {
			return null;
		}

		return (new DateTimeImmutable('@' . $latest))->setTimezone($zone);
	}//end lastLate()

	/**
	 * A day as "ma 28 sep" in the reader's language.
	 *
	 * @param DateTimeImmutable $date The day.
	 * @param IL10N             $l10n The reader's language.
	 *
	 * @return string
	 */
	private static function shortDay(DateTimeImmutable $date, IL10N $l10n): string {
		$formatter = new IntlDateFormatter(
			$l10n->getLocaleCode(),
			IntlDateFormatter::NONE,
			IntlDateFormatter::NONE,
			$date->getTimezone(),
			null,
			'EEE d MMM'
		);
		$text = $formatter->format($date);
		if ($text === false) {
			return $date->format('Y-m-d');
		}

		return str_replace('.', '', $text);
	}//end shortDay()
}//end class
