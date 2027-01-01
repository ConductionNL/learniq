<?php

/**
 * Unit tests for the ListOfArrays trait: reading a stored list value as a list of rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-structure-can-be-saved-as-a-reusable-template-and-instantiated
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Course;

use PHPUnit\Framework\Attributes\CoversTrait;
use OCA\Learniq\Service\Course\ListOfArrays;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the ListOfArrays trait.
 */
#[CoversTrait(ListOfArrays::class)]
class ListOfArraysTest extends TestCase {

	/**
	 * Read a value through the trait's private helper.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array<int, mixed> The rows.
	 */
	private function read(mixed $value): array {
		$reader = new class {
			use ListOfArrays;

			/**
			 * @param mixed $value The stored value.
			 *
			 * @return array<int, mixed>
			 */
			public function rows(mixed $value): array {
				return self::listOf(value: $value);
			}//end rows()
		};

		return $reader->rows($value);
	}//end read()

	/**
	 * Only the array entries are kept, and they are re-indexed from zero.
	 *
	 * @return void
	 */
	public function testKeepsOnlyTheArrayEntriesAndReindexesThem(): void {
		$rows = $this->read(value: [3 => ['title' => 'Day one'], 5 => 'noise', 8 => ['title' => 'Day two'], 9 => null, 10 => 7]);

		$this->assertSame(expected: [['title' => 'Day one'], ['title' => 'Day two']], actual: $rows);
	}//end testKeepsOnlyTheArrayEntriesAndReindexesThem()

	/**
	 * A value that is not an array, such as a string, a number or null, is an empty list.
	 *
	 * @return void
	 */
	public function testAnythingThatIsNotAnArrayIsAnEmptyList(): void {
		foreach (['a string', 12, 1.5, true, null] as $value) {
			$this->assertSame(expected: [], actual: $this->read(value: $value));
		}
	}//end testAnythingThatIsNotAnArrayIsAnEmptyList()

	/**
	 * An empty list, and a list with no array entries, stay empty.
	 *
	 * @return void
	 */
	public function testAnEmptyListOrOneWithoutRowsStaysEmpty(): void {
		$this->assertSame(expected: [], actual: $this->read(value: []));
		$this->assertSame(expected: [], actual: $this->read(value: ['a', 'b', 3]));
	}//end testAnEmptyListOrOneWithoutRowsStaysEmpty()
}//end class
