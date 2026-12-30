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
 * The fields a recompute handler copies from a computed result into its stored row.
 */
final class PicksFieldsTest extends TestCase {

	/**
	 * Pick the keys from a row through the trait.
	 *
	 * @param array<string,mixed> $row  The row.
	 * @param list<string>        $keys The keys.
	 *
	 * @return array<string,mixed>
	 */
	private static function picked(array $row, array $keys): array {
		$picker = new class {
			use PicksFields;

			/**
			 * @param array<string,mixed> $row  The row.
			 * @param list<string>        $keys The keys.
			 *
			 * @return array<string,mixed>
			 */
			public static function of(array $row, array $keys): array {
				return self::pick(row: $row, keys: $keys);
			}
		};

		return $picker::of(row: $row, keys: $keys);
	}//end picked()

	/**
	 * Only the listed keys are copied, with their values unchanged, in the order of the keys.
	 *
	 * @return void
	 */
	public function testOnlyTheListedKeysAreCopiedInTheOrderOfTheKeys(): void {
		$row = ['pValue' => 0.62, 'itemId' => 'q-7', 'discrimination' => 0.31, 'sampleSize' => 40, 'internal' => 'kept out'];

		$picked = self::picked(row: $row, keys: ['sampleSize', 'pValue', 'discrimination']);

		self::assertSame(expected: ['sampleSize' => 40, 'pValue' => 0.62, 'discrimination' => 0.31], actual: $picked);
		self::assertSame(expected: ['sampleSize', 'pValue', 'discrimination'], actual: array_keys($picked));
	}//end testOnlyTheListedKeysAreCopiedInTheOrderOfTheKeys()

	/**
	 * A null value is copied as null, and no keys give an empty row.
	 *
	 * @return void
	 */
	public function testANullValueIsCopiedAndNoKeysGiveAnEmptyRow(): void {
		self::assertSame(expected: ['pValue' => null], actual: self::picked(row: ['pValue' => null, 'itemId' => 'q-1'], keys: ['pValue']));
		self::assertSame(expected: [], actual: self::picked(row: ['pValue' => 0.5], keys: []));
	}//end testANullValueIsCopiedAndNoKeysGiveAnEmptyRow()
}//end class
