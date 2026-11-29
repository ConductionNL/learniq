<?php

/**
 * Learniq StudentHoursToday
 *
 * Today's hours on the student's overview (bpv-hours-per-day T4, board
 * esdoornveen/MijnOverzicht): on a workday of her placement, inside its
 * period, until she has written a day line for today, a warning card
 * "Je uren van vandaag zijn nog niet geschreven" with the button to her
 * placement's hours page. Portaliq decides per row on the visitor's own day
 * through the tasks block's `today` key (portaliq a-task-on-its-own-weekdays);
 * HourWeekTotalRollup keeps the placement's `hourDayDates`.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-writes-hours-per-day-and-keeps-a-draft
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * The overview block for today's hours and the placement fields its
 * Agreements card keeps.
 *
 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-writes-hours-per-day-and-keeps-a-draft
 */
final class StudentHoursToday {

	/**
	 * The tasks block over her placements.
	 *
	 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-writes-hours-per-day-and-keeps-a-draft
	 */
	public const BLOCK = [
		'type' => 'tasks',
		'collection' => 'studentBpvPlacements',
		'display' => 'highlight',
		'tone' => 'warning',
		'titleTemplate' => 'Your hours for today have not been written yet',
		'subtitleFields' => ['trainingCompanyName'],
		'buttonLabel' => 'Write today\'s hours',
		'today' => [
			'weekdays' => 'workdays',
			'doneDates' => 'hourDayDates',
			'from' => 'periodFrom',
			'until' => 'periodTo',
		],
	];

	/**
	 * The facts of her placement, the same projection her trainer reads (the
	 * school's own people and the SBB payload stay out). The Agreements card
	 * shows exactly these; the placement collection adds the two lists the
	 * overview reads (`workdays`, `hourDayDates`).
	 */
	public const AGREEMENT_FIELDS = [
		'learnerRef',
		'trainingCompanyName',
		'periodFrom',
		'periodTo',
		'agreedHours',
		'hoursApprovedTotal',
		// The bar on her hours page: approved, waiting and sent back (bpv-hours-match-the-board).
		'hoursWaitingTotal',
		'hoursReturnedTotal',
		'lifecycle',
		// The agreements on the board (Detail, "Afspraken"; board-data-the-schemas-lacked).
		'workdaysLabel',
		'workplaceAddress',
		'qualificationName',
		'crebo',
	];
}//end class
