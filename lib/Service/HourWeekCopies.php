<?php

/**
 * Learniq HourWeekCopies
 *
 * The readable copies a week of BPV hours carries for the workplace trainer:
 * the student's name and the week's working days in words ("28 september
 * tot en met 2 oktober"). Her overview and list read them from the row,
 * because a portal list joins nothing. The days are stored in the school's
 * own language, like the course days of CourseDayLines.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/trainer-reads-whose-week-it-is/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\Portal\CourseDayLines;

/**
 * Derives a week of hours' readable copies.
 *
 * @spec openspec/changes/trainer-reads-whose-week-it-is/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
 */
class HourWeekCopies {

	/**
	 * Constructor.
	 *
	 * @param \Closure $rows  Reads one row: fn (string $schema, mixed $id): ?array.
	 * @param \Closure $names A profile's full name, null for none: fn (?array $profile): ?string.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly \Closure $rows,
		private readonly \Closure $names,
	) {
	}//end __construct()

	/**
	 * The student's name and the week's days. The student comes from the
	 * week, else from its placement: the week's own stamp may run after this one.
	 *
	 * @param array<string, mixed> $week The week as it will be stored.
	 *
	 * @return array{learnerName: string|null, weekLabel: string|null}
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/changes/trainer-reads-whose-week-it-is/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
	 */
	public function derive(array $week): array {
		$learnerRef = ($week['learnerRef'] ?? null);
		if (is_string($learnerRef) === false || $learnerRef === '') {
			$learnerRef = (($this->rows)('bpv-placement', ($week['bpvPlacementId'] ?? null))['learnerRef'] ?? null);
		}

		return [
			'learnerName' => ($this->names)(($this->rows)('learner-profile', $learnerRef)),
			'weekLabel'   => $this->label(isoWeek: ($week['isoWeek'] ?? null)),
		];
	}//end derive()

	/**
	 * Monday to Friday of the week, or null for a value that is no ISO week.
	 *
	 * @param mixed $isoWeek The week, as `2026-W40`.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/trainer-reads-whose-week-it-is/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
	 */
	public function label(mixed $isoWeek): ?string {
		if (is_string($isoWeek) === false || preg_match('/^(\d{4})-W(\d{2})$/', $isoWeek, $parts) !== 1) {
			return null;
		}

		$week = (int) $parts[2];
		if ($week < 1 || $week > 53) {
			return null;
		}

		$monday = (new DateTimeImmutable())->setISODate((int) $parts[1], $week, 1);
		$friday = $monday->modify('+4 days');
		$first = $monday->format('j');
		if ($monday->format('n') !== $friday->format('n')) {
			$first .= ' ' . CourseDayLines::MONTHS[((int) $monday->format('n')) - 1];
		}

		return $first . ' tot en met ' . $friday->format('j') . ' ' . CourseDayLines::MONTHS[((int) $friday->format('n')) - 1];
	}//end label()
}//end class
