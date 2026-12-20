<?php

/**
 * The rows of To report to the attendance officer on a head's Today (board vaartveld/LqRoleC, "Te melden bij
 * leerplicht").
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use OCP\IL10N;

/**
 * Builds the rows of To report to the attendance officer: one row per pupil whose absence the school must still
 * report, with her mentor, where the contact with home stands and the lesson hours she missed.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */
final class AbsenceToReport {
	use RowValues;

	/**
	 * Where a flag opens, the detail page of the attendance flags list (AttendanceFlagDetail).
	 */
	public const DETAIL_PATH = '/attendance/flags/';

	/**
	 * The most rows the card lists; the header link opens the whole list.
	 */
	public const LIMIT = 5;

	/**
	 * The statutory limit: lesson hours absent without a valid reason in four weeks (Leerplichtwet art. 21a).
	 */
	public const STATUTORY_HOURS = 16;

	/**
	 * Flag kinds the school reports whatever the hours: long relative absence and a pupil at home.
	 */
	private const ALWAYS_REPORTED = ['langdurig-relatief-verzuim', 'thuiszitter'];

	/**
	 * The kind a statutory 16-hour threshold gives its flag; a school's own, lower limit gives it too.
	 */
	private const SIXTEEN_HOUR_KIND = 'signal-verzuim';

	/**
	 * A flag still to report: not reported to the authority and not resolved.
	 */
	private const NOT_REPORTED = ['open', 'in-handling'];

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
	 * Whether the school must still report this flag to the attendance officer.
	 *
	 * A flag of long relative absence or of a pupil at home counts as it is. A 16-hour flag counts once it holds
	 * at least the statutory 16 lesson hours, so an early warning under a school's own lower limit does not; a
	 * course's attendance requirement never counts. Either way only while it is open or in handling.
	 *
	 * @param array<string, mixed> $flag The attendance flag.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
	 */
	public static function toReport(array $flag): bool {
		if (in_array(($flag['lifecycle'] ?? ''), self::NOT_REPORTED, true) === false) {
			return false;
		}

		$kind = (string)($flag['flagKind'] ?? self::SIXTEEN_HOUR_KIND);
		if (in_array($kind, self::ALWAYS_REPORTED, true) === true) {
			return true;
		}

		return $kind === self::SIXTEEN_HOUR_KIND
			&& is_numeric($flag['metricValue'] ?? null) === true
			&& (float)$flag['metricValue'] >= self::STATUTORY_HOURS;
	}//end toReport()

	/**
	 * The pupils to report, the most lesson hours on top.
	 *
	 * One row per pupil (her flag with the most hours), titled with her name and group ("Kevin de Groot · H5b");
	 * its line names her mentor and where the contact with home stands ("Mentor Thomas Willems · laatste contact
	 * op 29 september", or "nog geen contact met thuis" before anyone wrote down a step); its end is the lesson
	 * hours ("19 lesuren"). At most LIMIT rows.
	 *
	 * @param list<array<string, mixed>>          $flags  The attendance flags the reader may read.
	 * @param array<string, array<string, mixed>> $pupils The pupils' names and groups, by user id.
	 * @param array<string, array<string, mixed>> $staff  Staff rows by user id.
	 * @param DateTimeZone                        $zone   The reader's time zone.
	 *
	 * @return array{rows: list<array<string, mixed>>, pupils: int}
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
	 */
	public function rows(array $flags, array $pupils, array $staff, DateTimeZone $zone): array {
		$found = self::rankedWorst(flags: $flags);

		$rows = [];
		foreach (array_slice($found, 0, self::LIMIT) as $flag) {
			$id     = self::idOf(row: $flag);
			$pupil  = (array)($pupils[(string)($flag['learnerId'] ?? '')] ?? []);
			$name   = $this->nameOf(pupil: $pupil);
			$hours  = self::hoursOf(flag: $flag);
			$rows[] = [
				'id'       => $id,
				'name'     => $name,
				'title'    => $this->titleOf(name: $name, pupil: $pupil),
				'line'     => $this->lineOf(flag: $flag, staff: $staff, zone: $zone),
				'hours'    => $this->l10n->n('%n lesson hour', '%n lesson hours', $hours),
				'count'    => $hours,
				'openPath' => self::DETAIL_PATH.rawurlencode($id),
			];
		}

		return ['rows' => $rows, 'pupils' => count($found)];
	}//end rows()

	/**
	 * The worst flag of each learner, most lesson hours first, ties by learner id.
	 *
	 * @param list<array<string, mixed>> $flags The attendance flags the reader may read.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function rankedWorst(array $flags): array {
		$found = array_values(self::worstByLearner(flags: $flags));
		usort(
			$found,
			static fn (array $one, array $other): int => [self::hoursOf(flag: $other), (string)($one['learnerId'] ?? '')]
				<=> [self::hoursOf(flag: $one), (string)($other['learnerId'] ?? '')]
		);

		return $found;
	}//end rankedWorst()

	/**
	 * The flag with the most lesson hours of each learner that is to be reported, by learner id.
	 *
	 * @param list<array<string, mixed>> $flags The attendance flags the reader may read.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function worstByLearner(array $flags): array {
		$worst = [];
		foreach ($flags as $flag) {
			$learner = self::learnerToReport(flag: $flag);
			if ($learner !== '' && self::heavier(flag: $flag, known: ($worst[$learner] ?? null)) === true) {
				$worst[$learner] = $flag;
			}
		}

		return $worst;
	}//end worstByLearner()

	/**
	 * The learner id of a flag that is to be reported, or an empty string.
	 *
	 * @param mixed $flag One attendance flag.
	 *
	 * @return string
	 */
	private static function learnerToReport(mixed $flag): string {
		if (is_array($flag) === false || self::toReport(flag: $flag) === false) {
			return '';
		}

		return (string)($flag['learnerId'] ?? '');
	}//end learnerToReport()

	/**
	 * Whether a flag holds more lesson hours than the one known so far (always when none is known).
	 *
	 * @param array<string, mixed>      $flag  The flag.
	 * @param array<string, mixed>|null $known The flag known so far for the learner.
	 *
	 * @return bool
	 */
	private static function heavier(array $flag, ?array $known): bool {
		return $known === null || self::hoursOf(flag: $flag) > self::hoursOf(flag: $known);
	}//end heavier()

	/**
	 * The lesson hours a flag holds, rounded to whole hours.
	 *
	 * @param array<string, mixed> $flag The attendance flag.
	 *
	 * @return int
	 */
	private static function hoursOf(array $flag): int {
		$value = $flag['metricValue'] ?? 0;
		if (is_numeric($value) === false) {
			return 0;
		}

		return (int)round((float)$value);
	}//end hoursOf()

	/**
	 * The pupil's name.
	 *
	 * @param array<string, mixed> $pupil Her name and group.
	 *
	 * @return string
	 */
	private function nameOf(array $pupil): string {
		$name = trim((string)($pupil['fullName'] ?? ''));
		if ($name === '') {
			$name = trim(((string)($pupil['givenName'] ?? '')).' '.((string)($pupil['familyName'] ?? '')));
		}

		if ($name === '') {
			return $this->l10n->t('A pupil');
		}

		return $name;
	}//end nameOf()

	/**
	 * The pupil's name and group, "Kevin de Groot · H5b".
	 *
	 * @param string               $name  Her name.
	 * @param array<string, mixed> $pupil Her name and group.
	 *
	 * @return string
	 */
	private function titleOf(string $name, array $pupil): string {
		$group = trim((string)($pupil['groupLabel'] ?? ''));
		if ($group === '') {
			return $name;
		}

		return $name.' · '.$group;
	}//end titleOf()

	/**
	 * Her mentor and where the contact with home stands, "Mentor Thomas Willems · laatste contact op 29 september".
	 *
	 * @param array<string, mixed>                $flag  The attendance flag.
	 * @param array<string, array<string, mixed>> $staff Staff rows by user id.
	 * @param DateTimeZone                        $zone  The reader's time zone.
	 *
	 * @return string
	 */
	private function lineOf(array $flag, array $staff, DateTimeZone $zone): string {
		$contact = $this->l10n->t('no contact with home yet');
		$last    = self::lastStep(flag: $flag);
		if ($last !== null) {
			$contact = $this->l10n->t('last contact on %s', [$this->day(day: $last->setTimezone($zone))]);
		}

		$mentor = (string)($flag['mentorId'] ?? '');
		$name   = trim((string)($staff[$mentor]['name'] ?? ''));
		if ($name === '') {
			$name = $mentor;
		}

		if ($name === '') {
			return $contact;
		}

		return $this->l10n->t('Mentor %1$s · %2$s', [$name, $contact]);
	}//end lineOf()

	/**
	 * When the school last wrote down a step on this flag (a contact attempt, an agreement), or null.
	 *
	 * @param array<string, mixed> $flag The attendance flag.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function lastStep(array $flag): ?DateTimeImmutable {
		$last = null;
		foreach ((array)($flag['interventions'] ?? []) as $step) {
			if (is_array($step) === false) {
				continue;
			}

			$when = self::moment(value: $step['recordedAt'] ?? null);
			if ($when !== null && ($last === null || $when > $last)) {
				$last = $when;
			}
		}

		return $last;
	}//end lastStep()

	/**
	 * A day in the reader's language, "29 september".
	 *
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return string
	 */
	private function day(DateTimeImmutable $day): string {
		$formatter = new IntlDateFormatter(
			$this->l10n->getLanguageCode(),
			IntlDateFormatter::FULL,
			IntlDateFormatter::NONE,
			$day->getTimezone(),
			IntlDateFormatter::GREGORIAN,
			'd MMMM'
		);
		$text      = $formatter->format($day);
		if (is_string($text) === false) {
			return $day->format('Y-m-d');
		}

		return $text;
	}//end day()
}//end class
