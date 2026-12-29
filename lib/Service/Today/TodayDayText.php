<?php

/**
 * Learniq Today Day Text
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The day text the Today parts share: a day as "dinsdag 13 oktober" in
 * the reader's language.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared time helper: it carries the day and moment reading of the Today parts' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use IntlDateFormatter;

/**
 * A day in the reader's language. The using class holds `$l10n` (IL10N).
 *
 * @spec exclude shared time helper: it carries the day and moment reading of the Today parts' own specs and adds no behaviour of its own
 */
trait TodayDayText {

	/**
	 * "dinsdag 13 oktober" in the reader's language, or the ISO date when the
	 * day cannot be formatted.
	 *
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return string
	 */
	private function dayText(DateTimeImmutable $day): string {
		$formatter = new IntlDateFormatter(
			$this->l10n->getLanguageCode(),
			IntlDateFormatter::FULL,
			IntlDateFormatter::NONE,
			$day->getTimezone(),
			IntlDateFormatter::GREGORIAN,
			'EEEE d MMMM'
		);
		$text      = $formatter->format($day);

		if (is_string($text) === false) {
			return $day->format('Y-m-d');
		}

		return $text;
	}//end dayText()
}//end trait
