<?php

/**
 * Learniq Pupil Attendance Weeks
 *
 * A pupil's attendance this school year as board vaartveld/LqDetail draws it
 * ("Aanwezigheid dit schooljaar"): a row per week, a square per school day
 * (Monday to Friday) with a one-letter mark for a day she was absent, late or
 * left early, today outlined and the days to come blank, and under it a legend
 * that counts each kind this school year. The answer is what nextcloud-vue's
 * `mark-grid` widget draws. Pure: the records, the days and the words are
 * passed in.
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
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-shows-her-attendance-this-school-year-per-week
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use OCP\IL10N;

/**
 * Lays out a pupil's attendance records as weeks of marked school days.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-shows-her-attendance-this-school-year-per-week
 */
class PupilAttendanceWeeks {

	/**
	 * The most weeks the grid shows: the latest ones up to this week.
	 *
	 * @var int
	 */
	public const MAX_WEEKS = 18;

	/**
	 * The record statuses that mark a day, the strongest first: a day with
	 * several records shows the first of these it has.
	 *
	 * @var list<string>
	 */
	private const MARKED = ['absent-unexcused', 'absent-excused', 'left-early', 'late'];

	/**
	 * The tone each marked status draws in.
	 *
	 * @var array<string, string>
	 */
	private const TONES = [
		'absent-unexcused' => 'error',
		'absent-excused'   => 'info',
		'left-early'       => 'warning',
		'late'             => 'warning',
	];

	/**
	 * The weekday columns, ISO day number to key.
	 *
	 * @var array<int, string>
	 */
	private const DAYS = [1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri'];

	/**
	 * The grid's answer for the `mark-grid` widget.
	 *
	 * @param list<array<string, mixed>> $records  The pupil's attendance records.
	 * @param string                     $firstDay The school year's first day, `Y-m-d`.
	 * @param string                     $today    Today, `Y-m-d` in the school's zone.
	 * @param DateTimeZone               $zone     The school's zone.
	 * @param IL10N                      $l10n     The reader's language.
	 *
	 * @return array<string, mixed> columns, rows, legend and note, as the `mark-grid` widget reads them.
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-shows-her-attendance-this-school-year-per-week
	 */
	public static function weeksOf(array $records, string $firstDay, string $today, DateTimeZone $zone, IL10N $l10n): array {
		$isDay = '/^\d{4}-\d{2}-\d{2}$/';
		if (preg_match($isDay, $firstDay) !== 1 || preg_match($isDay, $today) !== 1 || $firstDay > $today) {
			return ['columns' => [], 'rows' => [], 'legend' => [], 'note' => ''];
		}

		$start = new DateTimeImmutable($firstDay, $zone);
		$end   = new DateTimeImmutable($today, $zone);

		$byDay = self::byDay(records: $records, from: $firstDay, until: $today, zone: $zone);

		return [
			'columns' => self::columns(monday: self::mondayOf(date: $end), l10n: $l10n),
			'rows'    => self::rows(byDay: $byDay, start: $start, end: $end, l10n: $l10n),
			'legend'  => self::legend(byDay: $byDay, l10n: $l10n),
			'note'    => self::note(byDay: $byDay, l10n: $l10n),
		];
	}//end weeksOf()

	/**
	 * The records from the first day up to today, per day (`Y-m-d`) the statuses
	 * marked that day with how often, and the reasons given.
	 *
	 * @param list<array<string, mixed>> $records The records.
	 * @param string                     $from    The first day, `Y-m-d`.
	 * @param string                     $until   Today, `Y-m-d`.
	 * @param DateTimeZone               $zone    The school's zone.
	 *
	 * @return array<string, array{counts: array<string, int>, reasons: array<string, list<string>>}>
	 */
	private static function byDay(array $records, string $from, string $until, DateTimeZone $zone): array {
		$byDay = [];
		foreach ($records as $record) {
			$status = (string)($record['status'] ?? '');
			$stamp  = strtotime((string)($record['markedAt'] ?? ''));
			if (in_array($status, self::MARKED, true) === false || $stamp === false) {
				continue;
			}

			$day = (new DateTimeImmutable('@' . $stamp))->setTimezone($zone)->format('Y-m-d');
			if ($day < $from || $day > $until) {
				continue;
			}

			$byDay[$day]['counts'][$status] = (($byDay[$day]['counts'][$status] ?? 0) + 1);
			$byDay[$day]['reasons'][$status] ??= [];
			$reason = trim((string)($record['reason'] ?? ''));
			if ($reason !== '' && in_array($reason, $byDay[$day]['reasons'][$status], true) === false) {
				$byDay[$day]['reasons'][$status][] = $reason;
			}
		}//end foreach

		return $byDay;
	}//end byDay()

	/**
	 * The weekday columns, each named in the reader's language ("ma", "di").
	 *
	 * @param DateTimeImmutable $monday A Monday.
	 * @param IL10N             $l10n   The reader's language.
	 *
	 * @return list<array{key: string, label: string}>
	 */
	private static function columns(DateTimeImmutable $monday, IL10N $l10n): array {
		$formatter = new IntlDateFormatter(
			$l10n->getLocaleCode(),
			IntlDateFormatter::NONE,
			IntlDateFormatter::NONE,
			$monday->getTimezone(),
			null,
			'EEEEEE'
		);
		$columns   = [];
		foreach (self::DAYS as $offset => $key) {
			$day   = $monday->modify('+' . ($offset - 1) . ' days');
			$label = $formatter->format($day);
			if ($label === false) {
				$label = $day->format('D');
			}

			$columns[] = ['key' => $key, 'label' => str_replace('.', '', $label)];
		}

		return $columns;
	}//end columns()

	/**
	 * The week rows, oldest first: from the school year's first week, at most the
	 * latest MAX_WEEKS weeks up to this one.
	 *
	 * @param array<string, array<string, mixed>> $byDay The marked days.
	 * @param DateTimeImmutable                   $start The school year's first day.
	 * @param DateTimeImmutable                   $end   Today.
	 * @param IL10N                               $l10n  The reader's language.
	 *
	 * @return list<array{key: string, label: string, cells: array<string, array<string, string>>}>
	 */
	private static function rows(array $byDay, DateTimeImmutable $start, DateTimeImmutable $end, IL10N $l10n): array {
		$lastMonday  = self::mondayOf(date: $end);
		$firstMonday = self::mondayOf(date: $start);
		$earliest    = $lastMonday->modify('-' . (self::MAX_WEEKS - 1) . ' weeks');
		if ($firstMonday < $earliest) {
			$firstMonday = $earliest;
		}

		$firstDay = $start->format('Y-m-d');
		$today    = $end->format('Y-m-d');
		$rows     = [];
		for ($monday = $firstMonday; $monday <= $lastMonday; $monday = $monday->modify('+1 week')) {
			$cells = [];
			foreach (self::DAYS as $offset => $key) {
				$date = $monday->modify('+' . ($offset - 1) . ' days')->format('Y-m-d');
				$cells[$key] = self::cell(day: ($byDay[$date] ?? null), date: $date, firstDay: $firstDay, today: $today, l10n: $l10n);
			}

			$rows[] = [
				'key'   => $monday->format('o-W'),
				'label' => $l10n->t('Week %s', [(string)(int)$monday->format('W')]),
				'cells' => $cells,
			];
		}

		return $rows;
	}//end rows()

	/**
	 * One school day's square: its state and, for a marked day, its mark, tone and label.
	 *
	 * @param array<string, mixed>|null $day      The day's marks, or null.
	 * @param string                    $date     The day, `Y-m-d`.
	 * @param string                    $firstDay The school year's first day.
	 * @param string                    $today    Today.
	 * @param IL10N                     $l10n     The reader's language.
	 *
	 * @return array<string, string>
	 */
	private static function cell(?array $day, string $date, string $firstDay, string $today, IL10N $l10n): array {
		if ($date < $firstDay || $date > $today) {
			return ['state' => 'future'];
		}

		$cell = ['state' => 'past'];
		if ($date === $today) {
			$cell['state'] = 'today';
		}

		foreach (self::MARKED as $status) {
			if (($day['counts'][$status] ?? 0) > 0) {
				$label = self::statusLabel(status: $status, l10n: $l10n);
				$reasons = ($day['reasons'][$status] ?? []);
				if ($reasons !== []) {
					$label .= ': ' . implode(', ', $reasons);
				}

				return array_merge(
					$cell,
					['mark' => self::mark(status: $status, l10n: $l10n), 'tone' => self::TONES[$status], 'label' => $label]
				);
			}
		}

		return $cell;
	}//end cell()

	/**
	 * The legend: per kind marked this school year a line with its mark and how
	 * many days (absences) or times (late, left early), in the order of MARKED.
	 * A kind on one reason only names it ("1 dag geoorloofd afwezig: Ziek gemeld door vader").
	 *
	 * @param array<string, array<string, mixed>> $byDay The marked days.
	 * @param IL10N                               $l10n  The reader's language.
	 *
	 * @return list<array{mark: string, tone: string, text: string}>
	 */
	private static function legend(array $byDay, IL10N $l10n): array {
		$legend = [];
		foreach (self::MARKED as $status) {
			$days    = 0;
			$times   = 0;
			$reasons = [];
			foreach ($byDay as $day) {
				$count = ($day['counts'][$status] ?? 0);
				if ($count === 0) {
					continue;
				}

				$days++;
				$times  += $count;
				$reasons = array_merge($reasons, ($day['reasons'][$status] ?? []));
			}

			if ($days === 0) {
				continue;
			}

			$text    = self::countLine(status: $status, days: $days, times: $times, l10n: $l10n);
			$reasons = array_values(array_unique($reasons));
			if (count($reasons) === 1) {
				$text .= ': ' . $reasons[0];
			}

			$legend[] = ['mark' => self::mark(status: $status, l10n: $l10n), 'tone' => self::TONES[$status], 'text' => $text];
		}//end foreach

		return $legend;
	}//end legend()

	/**
	 * The line under the legend: that she was never absent without permission this school year.
	 *
	 * @param array<string, array<string, mixed>> $byDay The marked days.
	 * @param IL10N                               $l10n  The reader's language.
	 *
	 * @return string Empty when she was.
	 */
	private static function note(array $byDay, IL10N $l10n): string {
		foreach ($byDay as $day) {
			if (($day['counts']['absent-unexcused'] ?? 0) > 0) {
				return '';
			}
		}

		return $l10n->t('No hours absent without permission');
	}//end note()

	/**
	 * A kind's count in words.
	 *
	 * @param string $status The status.
	 * @param int    $days   The days it was marked.
	 * @param int    $times  The times it was marked.
	 * @param IL10N  $l10n   The reader's language.
	 *
	 * @return string
	 */
	private static function countLine(string $status, int $days, int $times, IL10N $l10n): string {
		return match ($status) {
			'absent-unexcused' => $l10n->n('%n day absent without permission', '%n days absent without permission', $days),
			'absent-excused'   => $l10n->n('%n day absent with permission', '%n days absent with permission', $days),
			'left-early'       => $l10n->n('Left early %n time', 'Left early %n times', $times),
			default            => $l10n->n('Late %n time', 'Late %n times', $times),
		};
	}//end countLine()

	/**
	 * A status's one-letter mark in the reader's language.
	 *
	 * @param string $status The status.
	 * @param IL10N  $l10n   The reader's language.
	 *
	 * @return string
	 */
	private static function mark(string $status, IL10N $l10n): string {
		return match ($status) {
			'absent-unexcused' => $l10n->t('Mark: absent without permission'),
			'absent-excused'   => $l10n->t('Mark: absent with permission'),
			'left-early'       => $l10n->t('Mark: left early'),
			default            => $l10n->t('Mark: late'),
		};
	}//end mark()

	/**
	 * A status's name in the reader's language.
	 *
	 * @param string $status The status.
	 * @param IL10N  $l10n   The reader's language.
	 *
	 * @return string
	 */
	private static function statusLabel(string $status, IL10N $l10n): string {
		return match ($status) {
			'absent-unexcused' => $l10n->t('Absent without permission'),
			'absent-excused'   => $l10n->t('Absent with permission'),
			'left-early'       => $l10n->t('Left early'),
			default            => $l10n->t('Late'),
		};
	}//end statusLabel()

	/**
	 * The Monday of a day's week.
	 *
	 * @param DateTimeImmutable $date The day.
	 *
	 * @return DateTimeImmutable
	 */
	private static function mondayOf(DateTimeImmutable $date): DateTimeImmutable {
		return $date->modify('-' . ((int)$date->format('N') - 1) . ' days');
	}//end mondayOf()
}//end class
