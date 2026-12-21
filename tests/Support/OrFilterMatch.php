<?php

/**
 * OrFilterMatch: one OpenRegister findAll filter applied to one fixture row.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Support;

/**
 * Applies a findAll filter value to a fixture row the way OpenRegister reads it.
 *
 * A scalar is equality, a list is IN, and an operator map (`lt`, `lte`, `gt`,
 * `gte`, `ne`) compares the row's value; ISO 8601 timestamps compare as moments.
 * Fakes that only knew equality matched nothing once a source put a
 * `startsAt: {lt: ...}` window in its query.
 */
final class OrFilterMatch {

	/**
	 * Whether the row's field passes the filter value.
	 *
	 * @param array<string, mixed> $row   The fixture row.
	 * @param string               $key   The filtered field.
	 * @param mixed                $value The filter value.
	 *
	 * @return bool
	 */
	public static function matches(array $row, string $key, mixed $value): bool {
		$actual = ($row[$key] ?? null);
		if (is_array($value) === false) {
			return $actual === $value;
		}

		if (array_is_list($value) === true) {
			return in_array($actual, $value, true);
		}

		foreach ($value as $operator => $bound) {
			if (self::compares(actual: $actual, operator: (string)$operator, bound: $bound) === false) {
				return false;
			}
		}

		return true;
	}//end matches()

	/**
	 * One operator applied to the row's value.
	 *
	 * @param mixed  $actual   The row's value.
	 * @param string $operator lt, lte, gt, gte or ne.
	 * @param mixed  $bound    The value compared with.
	 *
	 * @return bool
	 */
	private static function compares(mixed $actual, string $operator, mixed $bound): bool {
		if ($operator === 'ne') {
			return $actual !== $bound;
		}

		if ($actual === null) {
			return false;
		}

		$order = self::order(left: $actual, right: $bound);

		return match ($operator) {
			'lt' => $order < 0,
			'lte' => $order <= 0,
			'gt' => $order > 0,
			'gte' => $order >= 0,
			default => false,
		};
	}//end compares()

	/**
	 * The order of two values: as moments when both read as dates, else as they are.
	 *
	 * @param mixed $left  The row's value.
	 * @param mixed $right The bound.
	 *
	 * @return int
	 */
	private static function order(mixed $left, mixed $right): int {
		if (is_string($left) === false || is_string($right) === false) {
			return $left <=> $right;
		}

		$leftTime  = strtotime($left);
		$rightTime = strtotime($right);
		if ($leftTime !== false && $rightTime !== false) {
			return $leftTime <=> $rightTime;
		}

		return $left <=> $right;
	}//end order()
}//end class
