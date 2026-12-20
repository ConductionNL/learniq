<?php

/**
 * Learniq Today parts
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Builds the per-card list makers of Today in the reader's language.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use OCP\IL10N;

/**
 * The list makers of the Today cards, each in the reader's language.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
 */
final class TodayParts {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * My lessons today.
	 *
	 * @return LessonsToday
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	public function lessons(): LessonsToday {
		return new LessonsToday(l10n: $this->l10n);
	}//end lessons()

	/**
	 * Marking.
	 *
	 * @return ReviewToday
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
	 */
	public function review(): ReviewToday {
		return new ReviewToday(l10n: $this->l10n);
	}//end review()

	/**
	 * Absent in my lessons.
	 *
	 * @return AbsentToday
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
	 */
	public function absent(): AbsentToday {
		return new AbsentToday(l10n: $this->l10n);
	}//end absent()

	/**
	 * The leave requests to decide.
	 *
	 * @return LeaveToDecide
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
	 */
	public function leave(): LeaveToDecide {
		return new LeaveToDecide(l10n: $this->l10n);
	}//end leave()
}//end class
