<?php

/**
 * Whether the school must still report an attendance flag to the attendance officer.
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

/**
 * The reporting rule for one attendance flag. It needs nothing, so every Today reader can build one.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */
final class AbsenceReportRule {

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
	public function toReport(array $flag): bool {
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
}//end class
