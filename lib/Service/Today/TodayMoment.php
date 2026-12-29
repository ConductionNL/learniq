<?php

/**
 * Learniq Today Moment
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The moment reading the Today parts share: an ISO text as a moment in
 * the time zone of now.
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

/**
 * An ISO moment in the time zone of now.
 *
 * @spec exclude shared time helper: it carries the day and moment reading of the Today parts' own specs and adds no behaviour of its own
 */
trait TodayMoment {

	/**
	 * An ISO moment in the time zone of now, or null for an empty or
	 * unreadable value.
	 *
	 * @param string            $value The ISO 8601 text.
	 * @param DateTimeImmutable $now   Now.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function moment(string $value, DateTimeImmutable $now): ?DateTimeImmutable {
		if (trim($value) === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable($value, $now->getTimezone()))->setTimezone($now->getTimezone());
		} catch (\Exception) {
			return null;
		}
	}//end moment()
}//end trait
