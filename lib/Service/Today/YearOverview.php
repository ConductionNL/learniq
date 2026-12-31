<?php

/**
 * The rows of Absence and results per year on a head's Today (board vaartveld/LqRoleC, "Afwezigheid en resultaten
 * per leerjaar").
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use NumberFormatter;
use OCP\IL10N;

/**
 * Builds one row per year of a programme ("4 havo") over the groups a head may open: present today, lesson hours
 * without notice over four weeks, the average of the current final grades and the pupils with three or more
 * insufficient final grades.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
 */
final class YearOverview {
	use RowValues;

	/**
	 * How far back lesson hours without notice count, in days (four weeks, as the statutory limit counts them).
	 */
	public const ABSENCE_DAYS = 28;

	/**
	 * From how many insufficient final grades a pupil counts (as the tile Pupils with 3+ insufficient).
	 */
	public const INSUFFICIENT_FROM = 3;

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
	 * One row per year of a programme, the lowest year first.
	 *
	 * A group belongs to the year of its cohort's `programmeYear` and to its programme; a group without a year is
	 * left out. A pupil counts in every year whose groups hold her (normally one).
	 *
	 * @param list<array<string, mixed>>          $groups      The groups the reader may open, with today's lessons,
	 *                                                         marks and reports (FirstTodayReader::groupsToday).
	 * @param array<string, array<string, mixed>> $programmes  Programmes by id.
	 * @param list<array<string, mixed>>          $unexcused   Attendance records marked absent-unexcused.
	 * @param list<array<string, mixed>>          $finalGrades Current final grades.
	 * @param list<array<string, mixed>>          $fails       Final grades not passed.
	 * @param DateTimeImmutable                   $now         Now.
	 *
	 * @return array{rows: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
	 */
	public function rows(array $groups, array $programmes, array $unexcused, array $finalGrades, array $fails, DateTimeImmutable $now): array {
		$years  = self::byYear(groups: $groups);
		$facts  = new MentorGroupFacts();
		$hours  = self::hoursByPupil(records: $unexcused, now: $now);
		$failed = self::countByPupil(grades: $fails);
		$rows   = [];
		foreach ($years as $key => $year) {
			$pupils  = $facts->pupils(groups: $year['groups']);
			$present = $facts->presentToday(groups: $year['groups']);
			$average = $facts->classAverage(groups: $year['groups'], finalGrades: $finalGrades)['count'];
			$missed  = (int)round(array_sum(array_intersect_key($hours, $pupils)));
			$weak    = count(array_filter(array_intersect_key($failed, $pupils), static fn (int $count): bool => $count >= self::INSUFFICIENT_FROM));
			$rows[]  = [
				'id'                => $key,
				'year'              => $this->labelOf(year: $year['year'], programme: (array)($programmes[$year['programme']] ?? [])),
				'pupilsLabel'       => $this->l10n->n('%n pupil', '%n pupils', count($pupils)),
				'pupils'            => count($pupils),
				'present'           => $this->l10n->t('%1$s of %2$s', [(string)$present['count'], (string)$present['total']]),
				'unexcused'         => $this->l10n->n('%n lesson hour', '%n lesson hours', $missed),
				'unexcusedHours'    => $missed,
				'average'           => $this->decimal(value: $average),
				'insufficient'      => $this->l10n->n('%n pupil', '%n pupils', $weak),
				'insufficientCount' => $weak,
			];
		}

		return ['rows' => $rows];
	}//end rows()

	/**
	 * The groups per year and programme, sorted by year, "04|<programme id>" => {year, programme, groups}.
	 * Groups without a year are left out.
	 *
	 * @param list<array<string, mixed>> $groups The groups.
	 *
	 * @return array<string, array{year: int, programme: string, groups: list<array<string, mixed>>}>
	 */
	private static function byYear(array $groups): array {
		$years = [];
		foreach ($groups as $group) {
			$cohort = (array)($group['cohort'] ?? []);
			$year   = $cohort['programmeYear'] ?? null;
			if (is_int($year) === false) {
				continue;
			}

			$programme = (string)($cohort['programmeId'] ?? '');
			$key       = sprintf('%02d|%s', $year, $programme);
			$years[$key] ??= ['year' => $year, 'programme' => $programme, 'groups' => []];
			$years[$key]['groups'][] = $group;
		}

		ksort($years);

		return $years;
	}//end byYear()

	/**
	 * The year and its programme, "4 havo"; the year alone without a programme name.
	 *
	 * @param int                  $year      The year.
	 * @param array<string, mixed> $programme The programme.
	 *
	 * @return string
	 */
	private function labelOf(int $year, array $programme): string {
		$name = trim((string)($programme['name'] ?? ''));
		if ($name === '') {
			return $this->l10n->t('Year %s', [(string)$year]);
		}

		return $year.' '.mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1);
	}//end labelOf()

	/**
	 * Lesson hours marked without notice in the last four weeks, by pupil. A record counts its `lesuren`, else one.
	 *
	 * @param list<array<string, mixed>> $records Attendance records.
	 * @param DateTimeImmutable          $now     Now.
	 *
	 * @return array<string, float>
	 */
	private static function hoursByPupil(array $records, DateTimeImmutable $now): array {
		$since = $now->modify('-'.self::ABSENCE_DAYS.' days');
		$hours = [];
		foreach ($records as $record) {
			if (is_array($record) === false || ($record['status'] ?? '') !== 'absent-unexcused') {
				continue;
			}

			$markedAt = self::moment(value: $record['markedAt'] ?? null);
			if ($markedAt === null || $markedAt > $now || $markedAt < $since) {
				continue;
			}

			$learner         = (string)($record['learnerId'] ?? '');
			$hours[$learner] = (($hours[$learner] ?? 0.0) + self::lessonHours(record: $record));
		}

		return $hours;
	}//end hoursByPupil()

	/**
	 * The lesson hours one absence record counts for: its lesuren, else one.
	 *
	 * @param array<string, mixed> $record The attendance record.
	 *
	 * @return float The hours.
	 */
	private static function lessonHours(array $record): float {
		if (is_numeric($record['lesuren'] ?? null) === true) {
			return (float)$record['lesuren'];
		}

		return 1.0;
	}//end lessonHours()

	/**
	 * Insufficient final grades by pupil.
	 *
	 * @param list<array<string, mixed>> $grades Final grades.
	 *
	 * @return array<string, int>
	 */
	private static function countByPupil(array $grades): array {
		$counts = [];
		foreach ($grades as $grade) {
			if (is_array($grade) === false || ($grade['passed'] ?? null) !== false) {
				continue;
			}

			$learner          = (string)($grade['learnerId'] ?? '');
			$counts[$learner] = (($counts[$learner] ?? 0) + 1);
		}

		return $counts;
	}//end countByPupil()

	/**
	 * A grade average with one decimal in the reader's language ("6,5"), or nothing without grades.
	 *
	 * @param float|null $value The average.
	 *
	 * @return string
	 */
	private function decimal(?float $value): string {
		if ($value === null) {
			return '';
		}

		$formatter = new NumberFormatter($this->l10n->getLanguageCode(), NumberFormatter::DECIMAL);
		$formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, 1);
		$formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 1);
		$text = $formatter->format($value);
		if (is_string($text) === false) {
			return number_format($value, 1);
		}

		return $text;
	}//end decimal()
}//end class
