<?php

/**
 * Learniq PicksFields unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/assessment/spec.md#requirement-per-item-statistics-are-computed-from-graded-results-gated-by-a-minimum-sample-size
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\PicksFields;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PicksFields::pick().
 */
class PicksFieldsTest extends TestCase {

	/**
	 * Run the trait's private static pick() on a throwaway host class.
	 *
	 * @param array<string,mixed> $row  The row.
	 * @param list<string>        $keys The keys.
	 *
	 * @return array<string,mixed>
	 */
	private function pick(array $row, array $keys): array {
		$host = new class {
			use PicksFields;

			/**
			 * Expose the trait method.
			 *
			 * @param array<string,mixed> $row  The row.
			 * @param list<string>        $keys The keys.
			 *
			 * @return array<string,mixed>
			 */
			public static function run(array $row, array $keys): array {
				return self::pick(row: $row, keys: $keys);
			}
		};

		return $host::run(row: $row, keys: $keys);
	}//end pick()

	/**
	 * Only the named keys are copied, in the order of the keys.
	 *
	 * @return void
	 */
	public function testPicksNamedKeysInKeyOrder(): void {
		$row    = ['a' => 1, 'b' => 2, 'c' => 3];
		$picked = $this->pick(row: $row, keys: ['c', 'a']);

		self::assertSame(expected: ['c' => 3, 'a' => 1], actual: $picked);
		self::assertSame(expected: ['c', 'a'], actual: array_keys(array: $picked));
	}//end testPicksNamedKeysInKeyOrder()

	/**
	 * No keys gives an empty result.
	 *
	 * @return void
	 */
	public function testNoKeysPicksNothing(): void {
		self::assertSame(expected: [], actual: $this->pick(row: ['a' => 1], keys: []));
	}//end testNoKeysPicksNothing()

	/**
	 * A null value is copied as null, not dropped.
	 *
	 * @return void
	 */
	public function testNullValueIsKept(): void {
		self::assertSame(expected: ['a' => null], actual: $this->pick(row: ['a' => null], keys: ['a']));
	}//end testNullValueIsKept()
}//end class
