<?php

/**
 * Learniq Pupil List
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rules of the staff list of the pupils of one group: one row per pupil
 * with what the school kinds act on (today's state, absence and lateness this
 * school year, the conference time and its state, care, a signal, the grade
 * average, and for a student in a placement the company, the approved hours
 * and the placement's state), the saved views (absent today, no conference
 * time yet, with care, with a signal) with how many pupils each holds, and the
 * signal-first order of the mentor view. Pure: the rows are built from what
 * PupilListService read.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Pupil;

use DateTimeImmutable;
use Exception;
use OCA\Learniq\Service\Attendance\TodayStateService;

/**
 * Builds, filters and orders the rows of a group's pupil list.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */
final class PupilList {

	public const VIEW_ABSENT_TODAY = 'absent-today';
	public const VIEW_NO_CONFERENCE_TIME = 'no-conference-time';
	public const VIEW_WITH_CARE = 'with-care';
	public const VIEW_WITH_SIGNAL = 'with-signal';

	/**
	 * The saved views, in the order the list offers them.
	 *
	 * @var array<int, string>
	 */
	public const VIEWS = [self::VIEW_ABSENT_TODAY, self::VIEW_NO_CONFERENCE_TIME, self::VIEW_WITH_CARE, self::VIEW_WITH_SIGNAL];

	public const SORT_SIGNAL_FIRST = 'signal-first';

	public const CONFERENCE_NONE = 'none';

	public const CARE_PLAN = 'plan';
	public const CARE_SUPPORT_REQUEST = 'support-request';
	public const CARE_WITH_COORDINATOR = 'with-care-coordinator';

	public const SIGNAL_ATTENDANCE_FLAG = 'attendance-flag';
	public const SIGNAL_NEARING_THRESHOLD = 'nearing-threshold';
	public const SIGNAL_INSUFFICIENT_GRADES = 'insufficient-grades';

	/**
	 * A grade below this is insufficient, on the Dutch 1 to 10 scale.
	 *
	 * @var float
	 */
	public const INSUFFICIENT_BELOW = 5.5;

	/**
	 * This many insufficient grades or more is a signal.
	 *
	 * @var int
	 */
	public const INSUFFICIENT_SIGNAL_COUNT = 3;

	/**
	 * Conference slot states that hold a chosen time.
	 *
	 * @var array<int, string>
	 */
	private const TIMED_SLOT_STATES = ['booked', 'confirmed', 'acknowledged'];

	/**
	 * Conference slot states that are still to come; `proposed` waits for a guardian to choose.
	 *
	 * @var array<int, string>
	 */
	private const COMING_SLOT_STATES = ['proposed', 'booked', 'confirmed', 'acknowledged'];

	/**
	 * One pupil's row. Its `id` is the profile's, so a row opens the pupil's
	 * page; a pupil without a profile keeps the user id.
	 *
	 * The pupil holds `profile` (the pupil's profile, or null when there is
	 * none), `todayState` (a TodayState constant), `todayUntil` (until what
	 * time the pupil is reported away today, `HH:MM`, or null), `summary` (the attendance
	 * summary of this school year, or null) and `records` (the pupil's
	 * conference-slot, learning-plan, support-request, attendance-flag,
	 * grade-entry and bpv-placement rows, keyed by schema) and `schoolDays`
	 * (the school days held this school year up to today, or null).
	 *
	 * @param array<string, mixed> $pupil The pupil's Nextcloud user id (`learnerId`), profile, today's state, summary and records.
	 * @param DateTimeImmutable    $now   Now, in the school's zone.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T1
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T2
	 */
	public function row(array $pupil, DateTimeImmutable $now): array {
		$learnerId = (string)($pupil['learnerId'] ?? '');
		$profile   = $this->arrayOrNull(value: ($pupil['profile'] ?? null));
		$summary   = $this->arrayOrNull(value: ($pupil['summary'] ?? null));
		$records   = (array)($pupil['records'] ?? []);
		$profileId = $this->idOf(row: ($profile ?? []));

		return array_merge(
			[
				'id'        => $this->rowId(profileId: $profileId, learnerId: $learnerId),
				'learnerId' => $learnerId,
				'profileId' => $profileId,
				'name'      => $this->nameOf(learnerId: $learnerId, profile: $profile),
			],
			$this->attendanceFields(pupil: $pupil, summary: $summary),
			$this->conferenceFields(conference: $this->nextConference(slots: ($records['conference-slot'] ?? []), now: $now)),
			$this->signalFields(pupil: $pupil, summary: $summary),
			$this->placementFields(placement: (new PupilPage())->runningPlacement(placements: ($records['bpv-placement'] ?? [])))
		);
	}//end row()

	/**
	 * Today's state and this school year's attendance figures of a pupil's row.
	 *
	 * @param array<string, mixed>      $pupil   The pupil.
	 * @param array<string, mixed>|null $summary The attendance summary of this school year.
	 *
	 * @return array<string, mixed>
	 */
	private function attendanceFields(array $pupil, ?array $summary): array {
		$absentDays = $this->count(row: $summary, key: 'absentDays');

		return [
			'todayState'     => (string)($pupil['todayState'] ?? ''),
			'todayUntil'     => $this->untilOrNull(value: ($pupil['todayUntil'] ?? null)),
			'absentDays'     => $absentDays,
			'presentPercent' => $this->presentPercent(schoolDays: ($pupil['schoolDays'] ?? null), absentDays: $absentDays),
			'lateCount'      => $this->count(row: $summary, key: 'lateCount'),
		];
	}//end attendanceFields()

	/**
	 * The care, signal and grade fields of a pupil's row.
	 *
	 * @param array<string, mixed>      $pupil   The pupil.
	 * @param array<string, mixed>|null $summary The attendance summary of this school year.
	 *
	 * @return array<string, mixed>
	 */
	private function signalFields(array $pupil, ?array $summary): array {
		$records = (array)($pupil['records'] ?? []);
		$grades  = (new PupilGrades())->grades(entries: ($records['grade-entry'] ?? []), skipScales: (array)($pupil['skipScales'] ?? []));
		$signals = new PupilSignals();

		return [
			'care'                 => $signals->care(plans: ($records['learning-plan'] ?? []), requests: ($records['support-request'] ?? [])),
			'signal'               => $signals->orGradeSignal(
				signal: $signals->attendanceSignal(flags: ($records['attendance-flag'] ?? []), summary: $summary),
				insufficient: $grades['insufficient']
			),
			'average'              => $grades['average'],
			'insufficientCount'    => $grades['insufficient'],
			'insufficientSubjects' => $grades['insufficientSubjects'],
		];
	}//end signalFields()

	/**
	 * Present this year, in whole percent: the school days held so far less
	 * the days absent, of the days held; null before the first school day or
	 * when the days held are not known.
	 *
	 * @param mixed $schoolDays The school days held up to today.
	 * @param int   $absentDays The days absent this school year.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T2
	 */
	public function presentPercent(mixed $schoolDays, int $absentDays): ?int {
		if (is_int($schoolDays) === false || $schoolDays <= 0) {
			return null;
		}

		$present = max(0, $schoolDays - $absentDays);

		return (int)round(100 * $present / $schoolDays);
	}//end presentPercent()

	/**
	 * A time of day `HH:MM`, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function untilOrNull(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end untilOrNull()

	/**
	 * A value that is an array, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<string, mixed>|null
	 */
	private function arrayOrNull(mixed $value): ?array {
		if (is_array($value) === false) {
			return null;
		}

		return $value;
	}//end arrayOrNull()

	/**
	 * The row id: the profile's id, else the user id.
	 *
	 * @param string $profileId The profile's id, '' without one.
	 * @param string $learnerId The pupil's Nextcloud user id.
	 *
	 * @return string
	 */
	private function rowId(string $profileId, string $learnerId): string {
		if ($profileId === '') {
			return $learnerId;
		}

		return $profileId;
	}//end rowId()

	/**
	 * The conference columns of a row: when and in which state the next conference is.
	 *
	 * @param array<string, mixed>|null $conference The next conference slot, or null.
	 *
	 * @return array{conferenceAt: string|null, conferenceState: string}
	 */
	private function conferenceFields(?array $conference): array {
		if ($conference === null) {
			return ['conferenceAt' => null, 'conferenceState' => self::CONFERENCE_NONE];
		}

		return ['conferenceAt' => (string)$conference['startsAt'], 'conferenceState' => (string)$conference['lifecycle']];
	}//end conferenceFields()

	/**
	 * The placement columns of a row: company, approved hours and state of the running placement.
	 *
	 * @param array<string, mixed>|null $placement The running placement, or null.
	 *
	 * @return array{company: string, bpvHoursApproved: float|null, placementState: string}
	 */
	private function placementFields(?array $placement): array {
		$bpvHoursApproved = null;
		if ($placement !== null) {
			$bpvHoursApproved = (float)($placement['hoursApprovedTotal'] ?? 0);
		}

		return [
			'company' => $this->text(row: $placement, key: 'trainingCompanyName'),
			'bpvHoursApproved' => $bpvHoursApproved,
			'placementState' => $this->text(row: $placement, key: 'lifecycle'),
		];
	}//end placementFields()

	/**
	 * Whether a row belongs to a saved view; an unknown or empty view holds every row.
	 *
	 * @param array<string, mixed> $row  The row.
	 * @param string               $view The view.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-groep-7-on-monday-morning
	 */
	public function inView(array $row, string $view): bool {
		return match ($view) {
			self::VIEW_ABSENT_TODAY => in_array($row['todayState'] ?? '', TodayStateService::ABSENT_STATES, true),
			self::VIEW_NO_CONFERENCE_TIME => in_array($row['conferenceState'] ?? self::CONFERENCE_NONE, self::TIMED_SLOT_STATES, true) === false,
			self::VIEW_WITH_CARE => ($row['care'] ?? '') !== '',
			self::VIEW_WITH_SIGNAL => ($row['signal'] ?? '') !== '',
			default => true,
		};
	}//end inView()

	/**
	 * How many rows each saved view holds.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-groep-7-on-monday-morning
	 */
	public function viewCounts(array $rows): array {
		$counts = [];
		foreach (self::VIEWS as $view) {
			$counts[$view] = count(array_filter($rows, fn (array $row): bool => $this->inView(row: $row, view: $view)));
		}

		return $counts;
	}//end viewCounts()

	/**
	 * The rows in the list's order: by name, or with a signal first and then by name.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 * @param string                     $sort The order: SORT_SIGNAL_FIRST, else by name.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function ordered(array $rows, string $sort): array {
		$signalFirst = ($sort === self::SORT_SIGNAL_FIRST);
		usort(
			$rows,
			static function (array $left, array $right) use ($signalFirst): int {
				if ($signalFirst === true) {
					$bySignal = (($left['signal'] ?? '') === '') <=> (($right['signal'] ?? '') === '');
					if ($bySignal !== 0) {
						return $bySignal;
					}
				}

				return strcasecmp((string)($left['name'] ?? ''), (string)($right['name'] ?? ''));
			}
		);

		return $rows;
	}//end ordered()

	/**
	 * The pupil's first conference slot still to come, or null.
	 *
	 * @param list<array<string, mixed>> $slots The pupil's conference slots.
	 * @param DateTimeImmutable          $now   Now.
	 *
	 * @return array<string, mixed>|null
	 */
	private function nextConference(array $slots, DateTimeImmutable $now): ?array {
		$next = null;
		$nextAt = null;
		foreach ($slots as $slot) {
			$comingAt = $this->comingAt(slot: $slot, now: $now);
			if ($comingAt !== null && ($nextAt === null || $comingAt < $nextAt)) {
				$next = $slot;
				$nextAt = $comingAt;
			}
		}

		return $next;
	}//end nextConference()

	/**
	 * When a slot starts, if it is still coming (not before now, in a coming state), else null.
	 *
	 * @param array<string, mixed> $slot The conference slot.
	 * @param DateTimeImmutable    $now  Now.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function comingAt(array $slot, DateTimeImmutable $now): ?DateTimeImmutable {
		if (in_array($slot['lifecycle'] ?? '', self::COMING_SLOT_STATES, true) === false) {
			return null;
		}

		$startsAt = $this->moment(value: ($slot['startsAt'] ?? null));
		if ($startsAt === null || $startsAt < $now) {
			return null;
		}

		return $startsAt;
	}//end comingAt()





	/**
	 * The numeric value of a grade entry that counts (published or revised), else null.
	 * A grade on one of `skipScales` (a band such as onvoldoende/voldoende/goed) never counts.
	 *
	 * @param array<string, mixed> $entry      The grade entry.
	 * @param list<string>         $skipScales Grade scales whose values are no numbers on 1 to 10.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function countingValue(array $entry, array $skipScales=[]): ?float {
		return (new PupilGrades())->countingValue(entry: $entry, skipScales: $skipScales);
	}//end countingValue()

	/**
	 * The weight of a grade entry: its positive numeric weight, else 1.
	 *
	 * @param array<string, mixed> $entry The grade entry.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
	 */
	public function weightOf(array $entry): float {
		return (new PupilGrades())->weightOf(entry: $entry);
	}//end weightOf()

	/**
	 * The pupil's name off the profile, else the user id.
	 *
	 * @param string                    $learnerId The pupil's user id.
	 * @param array<string, mixed>|null $profile   The profile, or null.
	 *
	 * @return string
	 */
	private function nameOf(string $learnerId, ?array $profile): string {
		$name = '';
		if ($profile !== null) {
			$name = (new PupilPage())->nameOf(profile: $profile);
		}

		if ($name === '') {
			return $learnerId;
		}

		return $name;
	}//end nameOf()

	/**
	 * A count off a row, 0 when it is absent or no number.
	 *
	 * @param array<string, mixed>|null $row The row, or null.
	 * @param string                    $key The field.
	 *
	 * @return int
	 */
	private function count(?array $row, string $key): int {
		$value = ($row[$key] ?? 0);
		if (is_int($value) === false) {
			return 0;
		}

		return $value;
	}//end count()

	/**
	 * A text off a row, '' when it is absent.
	 *
	 * @param array<string, mixed>|null $row The row, or null.
	 * @param string                    $key The field.
	 *
	 * @return string
	 */
	private function text(?array $row, string $key): string {
		$value = ($row[$key] ?? '');
		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end text()

	/**
	 * A row's id: its `id`, else its `uuid`, else ''.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		$id = ($row['id'] ?? ($row['uuid'] ?? ''));
		if (is_string($id) === false) {
			return '';
		}

		return $id;
	}//end idOf()

	/**
	 * A moment, or null when the value is none.
	 *
	 * @param mixed $value An ISO 8601 date-time.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function moment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Exception) {
			return null;
		}
	}//end moment()
}//end class
