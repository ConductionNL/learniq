<?php

/**
 * Learniq MomentOrNull
 *
 * Two small readers for optional row values: an ISO 8601 text as a moment,
 * and a text that is null when it is empty.
 *
 * @category Support
 * @package  OCA\Learniq\Support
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
 * @spec exclude shared conversion helper: it carries the value reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Support;

use DateTimeImmutable;
use Throwable;

/**
 * Reads an optional moment or text from a row value.
 */
trait MomentOrNull {

	/**
	 * A moment, or null when the value is not one.
	 *
	 * @param string $value An ISO 8601 date-time.
	 *
	 * @return DateTimeImmutable|null
	 */
	protected function moment(string $value): ?DateTimeImmutable {
		if ($value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $exception) {
			return null;
		}
	}//end moment()

	/**
	 * A string, or null when it is empty.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null
	 */
	protected function orNull(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end orNull()
}//end trait
