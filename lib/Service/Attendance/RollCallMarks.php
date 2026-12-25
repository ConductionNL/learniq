<?php

/**
 * Learniq Roll Call Marks
 *
 * The rules of one mark in the roll-call, without any I/O: what the page
 * starts a pupil on, what a mark must carry, and the AttendanceRecord it
 * becomes.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

/**
 * Validates marks and turns them into AttendanceRecord bodies.
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
 */
class RollCallMarks {
	use RollCallRows;

	public const STATUSES = ['present', 'late', 'absent-excused', 'absent-unexcused', 'left-early'];
	public const ABSENCES = ['absent-excused', 'absent-unexcused'];
	public const REASON_KINDS = ['illness', 'appointment', 'other'];
	public const MAX_LATE_MINUTES = 600;
	public const MAX_REASON_LENGTH = 500;

	/**
	 * ExcuseRequest.reasonKind values that are not `other` in the roll-call.
	 */
	private const REPORT_REASONS = ['illness' => 'illness', 'medical-appointment' => 'appointment'];

	/**
	 * The row of one pupil as the page shows it: the saved mark, else an
	 * approved report, else present.
	 *
	 * @param array{learnerId: string, name: string, profile: array<string, mixed>|null} $pupil The pupil, the display name and the pupil's profile.
	 * @param array{record: array<string, mixed>|null, report: array<string, mixed>|null} $day   The saved record and a report covering the day.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-an-approved-absence-report-fills-in-the-register
	 */
	public function pupilRow(array $pupil, array $day): array {
		$learnerRef = null;
		if ($pupil['profile'] !== null) {
			$learnerRef = $this->idOf(row: $pupil['profile']);
		}

		$report = $day['report'];
		$row    = $this->blankRow(pupil: $pupil, learnerRef: $learnerRef, report: $report);

		if ($day['record'] !== null) {
			return $this->savedRow(row: $row, record: $day['record']);
		}

		if ($report !== null && ($report['lifecycle'] ?? null) === 'approved') {
			$row['status'] = 'absent-excused';
			$row['absenceReasonKind'] = self::reasonFromReport(reasonKind: (string)($report['reasonKind'] ?? ''));
			$row['reason'] = (string)($report['reason'] ?? '');
		}

		return $row;
	}//end pupilRow()

	/**
	 * A pupil's unmarked, present row.
	 *
	 * @param array<string, mixed>      $pupil      The pupil.
	 * @param string|null               $learnerRef The learner profile reference.
	 * @param array<string, mixed>|null $report     The day's absence report, if any.
	 *
	 * @return array<string, mixed>
	 */
	private function blankRow(array $pupil, ?string $learnerRef, ?array $report): array {
		return [
			'learnerId' => $pupil['learnerId'],
			'learnerRef' => $learnerRef,
			'name' => $pupil['name'],
			'status' => 'present',
			'lateMinutes' => null,
			'absenceReasonKind' => null,
			'reason' => '',
			'recordId' => null,
			'markedVia' => null,
			'saved' => false,
			'report' => $this->reportSummary(report: $report),
		];
	}//end blankRow()

	/**
	 * A pupil's page row with the saved mark filled in.
	 *
	 * @param array<string, mixed> $row    The row without a mark.
	 * @param array<string, mixed> $record The saved record.
	 *
	 * @return array<string, mixed>
	 */
	private function savedRow(array $row, array $record): array {
		return array_merge(
			$row,
			[
				'status' => (string)($record['status'] ?? 'present'),
				'lateMinutes' => $this->intOrNull(value: ($record['lateMinutes'] ?? null)),
				'absenceReasonKind' => $this->kindOrNull(value: ($record['absenceReasonKind'] ?? null)),
				'reason' => (string)($record['reason'] ?? ''),
				'recordId' => $this->idOf(row: $record),
				'markedVia' => (string)($record['markedVia'] ?? 'teacher'),
				'saved' => true,
			]
		);
	}//end savedRow()

	/**
	 * The roll-call reason for an ExcuseRequest.reasonKind.
	 *
	 * @param string $reasonKind ExcuseRequest.reasonKind.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-an-approved-absence-report-fills-in-the-register
	 */
	public static function reasonFromReport(string $reasonKind): string {
		return (self::REPORT_REASONS[$reasonKind] ?? 'other');
	}//end reasonFromReport()

	/**
	 * Why a mark cannot be saved, or null when it can. The keys name a message.
	 *
	 * @param array<string, mixed> $mark       The mark as posted.
	 * @param array<int, string>   $learnerIds The pupils of the group.
	 *
	 * @return string|null One of: not-in-group, status, late-minutes, reason-kind, reason.
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-a-late-mark-without-minutes-is-refused
	 */
	public function problemWith(array $mark, array $learnerIds): ?string {
		if (in_array(($mark['learnerId'] ?? null), $learnerIds, true) === false) {
			return 'not-in-group';
		}

		if (in_array(($mark['status'] ?? null), self::STATUSES, true) === false) {
			return 'status';
		}

		return ($this->detailProblem(mark: $mark) ?? $this->reasonProblem(mark: $mark));
	}//end problemWith()

	/**
	 * Why a mark's minutes or reason for absence are wrong, or null.
	 *
	 * @param array<string, mixed> $mark The mark, with a valid status.
	 *
	 * @return string|null late-minutes or reason-kind.
	 */
	private function detailProblem(array $mark): ?string {
		if ($mark['status'] === 'late' && $this->validMinutes(value: ($mark['lateMinutes'] ?? null)) === false) {
			return 'late-minutes';
		}

		return $this->reasonKindProblem(mark: $mark);
	}//end detailProblem()

	/**
	 * Why a mark's reason for absence is wrong, or null.
	 *
	 * @param array<string, mixed> $mark The mark, with a valid status.
	 *
	 * @return string|null reason-kind.
	 */
	private function reasonKindProblem(array $mark): ?string {
		if ($this->reasonKindAsked(mark: $mark) === true && in_array(($mark['absenceReasonKind'] ?? null), self::REASON_KINDS, true) === false) {
			return 'reason-kind';
		}

		return null;
	}//end reasonKindProblem()

	/**
	 * Whether a mark's reason for absence must be valid: it is required for
	 * an excused absence, and checked for any other absence that gives one.
	 *
	 * @param array<string, mixed> $mark The mark, with a valid status.
	 *
	 * @return bool
	 */
	private function reasonKindAsked(array $mark): bool {
		$status = $mark['status'];
		if ($status === 'absent-excused') {
			return true;
		}

		return in_array($status, self::ABSENCES, true) === true && ($mark['absenceReasonKind'] ?? null) !== null;
	}//end reasonKindAsked()

	/**
	 * Why a mark's note is wrong, or null.
	 *
	 * @param array<string, mixed> $mark The mark.
	 *
	 * @return string|null reason.
	 */
	private function reasonProblem(array $mark): ?string {
		if (isset($mark['reason']) === false) {
			return null;
		}

		if (is_string($mark['reason']) === false || mb_strlen($mark['reason']) > self::MAX_REASON_LENGTH) {
			return 'reason';
		}

		return null;
	}//end reasonProblem()

	/**
	 * The fields a mark sets on a record, normalised.
	 *
	 * @param array<string, mixed> $mark A valid mark.
	 *
	 * @return array{status: string, lateMinutes: int|null, absenceReasonKind: string|null, reason: string|null}
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function normalise(array $mark): array {
		$status = (string)$mark['status'];
		$normal = [
			'status' => $status,
			'lateMinutes' => null,
			'absenceReasonKind' => null,
			'reason' => $this->textOrNull(value: ($mark['reason'] ?? null)),
		];
		if ($status === 'late') {
			$normal['lateMinutes'] = (int)$mark['lateMinutes'];
		}

		if (in_array($status, self::ABSENCES, true) === true) {
			$normal['absenceReasonKind'] = $this->kindOrNull(value: ($mark['absenceReasonKind'] ?? null));
		}

		return $normal;
	}//end normalise()

	/**
	 * Whether a saved record already holds this mark.
	 *
	 * @param array<string, mixed>                                                                       $record The saved record.
	 * @param array{status: string, lateMinutes: int|null, absenceReasonKind: string|null, reason: string|null} $mark   A normalised mark.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function unchanged(array $record, array $mark): bool {
		return ($record['status'] ?? null) === $mark['status']
			&& $this->intOrNull(value: ($record['lateMinutes'] ?? null)) === $mark['lateMinutes']
			&& $this->kindOrNull(value: ($record['absenceReasonKind'] ?? null)) === $mark['absenceReasonKind']
			&& $this->textOrNull(value: ($record['reason'] ?? null)) === $mark['reason'];
	}//end unchanged()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function textOrNull(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end textOrNull()

	/**
	 * Minutes attended for a mark in a lesson of a length.
	 *
	 * @param array{status: string, lateMinutes: int|null} $mark     A normalised mark.
	 * @param int|null                                       $minutes Lesson length.
	 * @param array<string, mixed>|null                      $record  The saved record.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-a-group-teacher-takes-the-days-register-of-their-group-in-one-screen
	 */
	public function minutesAttended(array $mark, ?int $minutes, ?array $record): ?int {
		if (in_array($mark['status'], self::ABSENCES, true) === true) {
			return null;
		}

		return $this->minutesPresent(mark: $mark, minutes: $minutes, record: $record);
	}//end minutesAttended()

	/**
	 * Minutes attended for a mark that is not an absence.
	 *
	 * @param array{status: string, lateMinutes: int|null} $mark     A normalised mark.
	 * @param int|null                                       $minutes Lesson length.
	 * @param array<string, mixed>|null                      $record  The saved record.
	 *
	 * @return int|null
	 */
	private function minutesPresent(array $mark, ?int $minutes, ?array $record): ?int {
		if ($mark['status'] === 'left-early') {
			return $this->intOrNull(value: ($record['minutesAttended'] ?? null));
		}

		return $this->minutesAfterLate(mark: $mark, minutes: $minutes);
	}//end minutesPresent()

	/**
	 * Lesson length less the minutes late, or null without a length.
	 *
	 * @param array{status: string, lateMinutes: int|null} $mark    A normalised mark.
	 * @param int|null                                       $minutes Lesson length.
	 *
	 * @return int|null
	 */
	private function minutesAfterLate(array $mark, ?int $minutes): ?int {
		if ($minutes === null) {
			return null;
		}

		return max(0, ($minutes - (int)($mark['lateMinutes'] ?? 0)));
	}//end minutesAfterLate()

	/**
	 * What the page shows of a report.
	 *
	 * @param array<string, mixed>|null $report The report.
	 *
	 * @return array<string, mixed>|null
	 */
	private function reportSummary(?array $report): ?array {
		if ($report === null) {
			return null;
		}

		return [
			'id' => $this->idOf(row: $report),
			'lifecycle' => (string)($report['lifecycle'] ?? ''),
			'reasonKind' => (string)($report['reasonKind'] ?? ''),
			'reason' => (string)($report['reason'] ?? ''),
			'dateFrom' => substr((string)($report['dateFrom'] ?? ''), 0, 10),
			'dateTo' => substr((string)($report['dateTo'] ?? ''), 0, 10),
			// Who of the group's teachers first saw it, and when
			// (absence-reports-seen-and-ended).
			'seenBy' => (string)($report['seenBy'] ?? ''),
			'seenAt' => (string)($report['seenAt'] ?? ''),
		];
	}//end reportSummary()

	/**
	 * Whether a value is a whole number of late minutes.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function validMinutes(mixed $value): bool {
		return is_int($value) === true && $value >= 1 && $value <= self::MAX_LATE_MINUTES;
	}//end validMinutes()

	/**
	 * An integer, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null
	 */
	private function intOrNull(mixed $value): ?int {
		if (is_int($value) === true || (is_string($value) === true && ctype_digit($value) === true)) {
			return (int)$value;
		}

		return null;
	}//end intOrNull()

	/**
	 * A known reason for absence, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function kindOrNull(mixed $value): ?string {
		if (in_array($value, self::REASON_KINDS, true) === true) {
			return (string)$value;
		}

		return null;
	}//end kindOrNull()
}//end class
