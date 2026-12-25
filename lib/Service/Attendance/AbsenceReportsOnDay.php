<?php

/**
 * Learniq AbsenceReportsOnDay
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which absence reports and leave requests cover a day, and how they merge per pupil.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

/**
 * Pure reads over absence reports and allowed leave.
 *
 * @spec openspec/specs/attendance/spec.md
 */
class AbsenceReportsOnDay {

	/**
	 * The reports of a day with allowed leave added; an approved report of a pupil stays.
	 *
	 * @param array<string, array<string, mixed>> $reports The absence reports, keyed by pupil.
	 * @param array<string, array<string, mixed>> $leave   The allowed leave, keyed by pupil.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-leave-requests-decided-by-the-school/tasks.md
	 */
	public function withLeave(array $reports, array $leave): array {
		foreach ($leave as $learnerId => $report) {
			if (($reports[$learnerId]['lifecycle'] ?? '') !== 'approved') {
				$reports[$learnerId] = $report;
			}
		}

		return $reports;
	}//end withLeave()

	/**
	 * An allowed leave request as an approved absence report.
	 *
	 * @param array<string, mixed> $row       The leave request.
	 * @param string               $learnerId The pupil.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-leave-requests-decided-by-the-school/tasks.md
	 */
	public function leaveAsReport(array $row, string $learnerId): array {
		$reasonKind = match ($row['kind'] ?? null) {
			'wedding', 'family-circumstance' => 'family-circumstance',
			'funeral' => 'bereavement',
			'religious-observance' => 'religious-observance',
			default => 'other',
		};

		return [
			'id' => (string)($row['id'] ?? ''),
			'learnerId' => $learnerId,
			'lifecycle' => 'approved',
			'reasonKind' => $reasonKind,
			'reason' => (string)($row['reason'] ?? ''),
			'dateFrom' => substr((string)($row['dateFrom'] ?? ''), 0, 10),
			'dateTo' => substr((string)($row['dateTo'] ?? ''), 0, 10),
			'leaveRequestId' => (string)($row['id'] ?? ''),
		];
	}//end leaveAsReport()

	/**
	 * Whether a row's date range holds a day.
	 *
	 * @param array<string, mixed> $row  The row with `dateFrom` and `dateTo`.
	 * @param string               $date The day, `Y-m-d`.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-leave-requests-decided-by-the-school/tasks.md
	 */
	public function spans(array $row, string $date): bool {
		$from = substr((string)($row['dateFrom'] ?? ''), 0, 10);
		$to = substr((string)($row['dateTo'] ?? ''), 0, 10);

		return $from !== '' && $to !== '' && $date >= $from && $date <= $to;
	}//end spans()

	/**
	 * The reports with this one as its pupil's, unless that pupil already has an approved one.
	 *
	 * @param array<string, array<string, mixed>> $reports The reports so far, keyed by pupil.
	 * @param array<string, mixed>                $report  A report that covers the day.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/attendance/spec.md
	 */
	public function withReport(array $reports, array $report): array {
		$learnerId = (string)($report['learnerId'] ?? '');
		// An approved report wins over one still waiting for a decision.
		if (($reports[$learnerId]['lifecycle'] ?? '') !== 'approved') {
			$reports[$learnerId] = $report;
		}

		return $reports;
	}//end withReport()

	/**
	 * Whether an approved or open report covers a day. An illness without a
	 * last day covers every day from its first until the pupil is reported
	 * better.
	 *
	 * @param array<string, mixed> $report The report.
	 * @param string               $date   The day, `Y-m-d`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-report-may-cover-lesson-hours-and-an-illness-may-stay-open-until-the-pupil-is-better
	 */
	public function covers(array $report, string $date): bool {
		$from = substr((string)($report['dateFrom'] ?? ''), 0, 10);
		$to = $this->lastDay(report: $report);
		if ($from === '' || $to === '' || $date < $from || $date > $to) {
			return false;
		}

		return in_array(($report['lifecycle'] ?? null), ['approved', 'submitted'], true);
	}//end covers()

	/**
	 * A report's last day, `Y-m-d`; an illness without one stays open.
	 *
	 * @param array<string, mixed> $report The report.
	 *
	 * @return string The last day, or '' when there is none.
	 */
	private function lastDay(array $report): string {
		$to = substr((string)($report['dateTo'] ?? ''), 0, 10);
		if ($to === '' && ($report['reasonKind'] ?? null) === 'illness') {
			return '9999-12-31';
		}

		return $to;
	}//end lastDay()
}//end class
