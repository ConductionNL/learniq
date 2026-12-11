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
 * passed in, the reader's language and the school's zone given once.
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
	 * Lays out the grid of one school year up to today.
	 *
	 * @param IL10N        $l10n     The reader's language.
	 * @param DateTimeZone $zone     The school's zone.
	 * @param string       $firstDay The school year's first day, `Y-m-d`.
	 * @param string       $today    Today, `Y-m-d` in the school's zone.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly DateTimeZone $zone,
		private readonly string $firstDay,
		private readonly string $today,
	) {
	}//end __construct()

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
	 * @param list<array<string, mixed>> $records The pupil's attendance records.
	 *
	 * @return array<string, mixed> columns, rows, legend and note, as the `mark-grid` widget reads them.
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupils-page-shows-her-attendance-this-school-year-per-week
	 */
	public function weeksOf(array $records): array {
		$isDay = '/^\d{4}-\d{2}-\d{2}$/';
		if (preg_match($isDay, $this->firstDay) !== 1 || preg_match($isDay, $this->today) !== 1 || $this->firstDay > $this->today) {
			return ['columns' => [], 'rows' => [], 'legend' => [], 'note' => ''];
		}

		$byDay = $this->byDay(records: $records);

		return [
			'columns' => $this->columns(monday: $this->mondayOf(date: new DateTimeImmutable($this->today, $this->zone))),
			'rows'    => $this->rows(byDay: $byDay),
			'legend'  => $this->legend(byDay: $byDay),
			'note'    => $this->note(byDay: $byDay),
		];
	}//end weeksOf()

	/**
	 * The records from the first day up to today, per day (`Y-m-d`) the statuses
	 * marked that day with how often, and the reasons given.
	 *
	 * @param list<array<string, mixed>> $records The records.
	 *
	 * @return array<string, array{counts: array<string, int>, reasons: array<string, list<string>>}>
	 */
	private function byDay(array $records): array {
		$byDay = [];
		foreach ($records as $record) {
			$status = (string)($record['status'] ?? '');
			$stamp  = strtotime((string)($record['markedAt'] ?? ''));
			if (in_array($status, self::MARKED, true) === false || $stamp === false) {
				continue;
			}

			$day = (new DateTimeImmutable('@' . $stamp))->setTimezone($this->zone)->format('Y-m-d');
			if ($day < $this->firstDay || $day > $this->today) {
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
	 *
	 * @return list<array{key: string, label: string}>
	 */
	private function columns(DateTimeImmutable $monday): array {
		$formatter = new IntlDateFormatter(
			$this->l10n->getLocaleCode(),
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
	 *
	 * @return list<array{key: string, label: string, cells: array<string, array<string, string>>}>
	 */
	private function rows(array $byDay): array {
		$lastMonday  = $this->mondayOf(date: new DateTimeImmutable($this->today, $this->zone));
		$firstMonday = $this->mondayOf(date: new DateTimeImmutable($this->firstDay, $this->zone));
		$earliest    = $lastMonday->modify('-' . (self::MAX_WEEKS - 1) . ' weeks');
		if ($firstMonday < $earliest) {
			$firstMonday = $earliest;
		}

		$rows = [];
		for ($monday = $firstMonday; $monday <= $lastMonday; $monday = $monday->modify('+1 week')) {
			$cells = [];
			foreach (self::DAYS as $offset => $key) {
				$date = $monday->modify('+' . ($offset - 1) . ' days')->format('Y-m-d');
				$cells[$key] = $this->cell(day: ($byDay[$date] ?? null), date: $date);
			}

			$rows[] = [
				'key'   => $monday->format('o-W'),
				'label' => $this->l10n->t('Week %s', [(string)(int)$monday->format('W')]),
				'cells' => $cells,
			];
		}

		return $rows;
	}//end rows()

	/**
	 * One school day's square: its state and, for a marked day, its mark, tone and label.
	 *
	 * @param array<string, mixed>|null $day  The day's marks, or null.
	 * @param string                    $date The day, `Y-m-d`.
	 *
	 * @return array<string, string>
	 */
	private function cell(?array $day, string $date): array {
		if ($date < $this->firstDay || $date > $this->today) {
			return ['state' => 'future'];
		}

		$cell = ['state' => 'past'];
		if ($date === $this->today) {
			$cell['state'] = 'today';
		}

		foreach (self::MARKED as $status) {
			if (($day['counts'][$status] ?? 0) > 0) {
				$label = $this->statusLabel(status: $status);
				$reasons = ($day['reasons'][$status] ?? []);
				if ($reasons !== []) {
					$label .= ': ' . implode(', ', $reasons);
				}

				return array_merge(
					$cell,
					['mark' => $this->mark(status: $status), 'tone' => self::TONES[$status], 'label' => $label]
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
	 *
	 * @return list<array{mark: string, tone: string, text: string}>
	 */
	private function legend(array $byDay): array {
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

			$count = $times;
			if (str_starts_with($status, 'absent-') === true) {
				$count = $days;
			}

			$text    = $this->countLine(status: $status, count: $count);
			$reasons = array_values(array_unique($reasons));
			if (count($reasons) === 1) {
				$text .= ': ' . $reasons[0];
			}

			$legend[] = ['mark' => $this->mark(status: $status), 'tone' => self::TONES[$status], 'text' => $text];
		}//end foreach

		return $legend;
	}//end legend()

	/**
	 * The line under the legend: that she was never absent without permission this school year.
	 *
	 * @param array<string, array<string, mixed>> $byDay The marked days.
	 *
	 * @return string Empty when she was.
	 */
	private function note(array $byDay): string {
		foreach ($byDay as $day) {
			if (($day['counts']['absent-unexcused'] ?? 0) > 0) {
				return '';
			}
		}

		return $this->l10n->t('No hours absent without permission');
	}//end note()

	/**
	 * A kind's count in words.
	 *
	 * @param string $status The status.
	 * @param int    $count  The days (absences) or times (late, left early) it was marked.
	 *
	 * @return string
	 */
	private function countLine(string $status, int $count): string {
		return match ($status) {
			'absent-unexcused' => $this->l10n->n('%n day absent without permission', '%n days absent without permission', $count),
			'absent-excused'   => $this->l10n->n('%n day absent with permission', '%n days absent with permission', $count),
			'left-early'       => $this->l10n->n('Left early %n time', 'Left early %n times', $count),
			default            => $this->l10n->n('Late %n time', 'Late %n times', $count),
		};
	}//end countLine()

	/**
	 * A status's one-letter mark in the reader's language.
	 *
	 * @param string $status The status.
	 *
	 * @return string
	 */
	private function mark(string $status): string {
		return match ($status) {
			'absent-unexcused' => $this->l10n->t('Mark: absent without permission'),
			'absent-excused'   => $this->l10n->t('Mark: absent with permission'),
			'left-early'       => $this->l10n->t('Mark: left early'),
			default            => $this->l10n->t('Mark: late'),
		};
	}//end mark()

	/**
	 * A status's name in the reader's language.
	 *
	 * @param string $status The status.
	 *
	 * @return string
	 */
	private function statusLabel(string $status): string {
		return match ($status) {
			'absent-unexcused' => $this->l10n->t('Absent without permission'),
			'absent-excused'   => $this->l10n->t('Absent with permission'),
			'left-early'       => $this->l10n->t('Left early'),
			default            => $this->l10n->t('Late'),
		};
	}//end statusLabel()

	/**
	 * The Monday of a day's week.
	 *
	 * @param DateTimeImmutable $date The day.
	 *
	 * @return DateTimeImmutable
	 */
	private function mondayOf(DateTimeImmutable $date): DateTimeImmutable {
		return $date->modify('-' . ((int)$date->format('N') - 1) . ' days');
	}//end mondayOf()
}//end class
