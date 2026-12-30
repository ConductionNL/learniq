<?php

/**
 * Tests for SerialisedRow.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use JsonSerializable;
use OCA\Learniq\Support\SerialisedRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * An OpenRegister result becomes an array row: an array as it is, a serialisable
 * object's data when that is an array, anything else an empty row.
 */
#[CoversClass(SerialisedRow::class)]
class SerialisedRowTest extends TestCase {

	/**
	 * An array is returned as it is, including the empty array.
	 *
	 * @return void
	 */
	public function testAnArrayIsReturnedAsItIs(): void {
		$row = new SerialisedRow();

		$this->assertSame(expected: ['id' => 'a-1', 'n' => 2], actual: $row->asArray(object: ['id' => 'a-1', 'n' => 2]));
		$this->assertSame(expected: [], actual: $row->asArray(object: []));
	}//end testAnArrayIsReturnedAsItIs()

	/**
	 * A serialisable object gives the array it serialises to.
	 *
	 * @return void
	 */
	public function testASerialisableObjectGivesItsData(): void {
		$object = new class(['id' => 'a-1', 'status' => 'open']) implements JsonSerializable {

			/**
			 * Keep the data the object serialises to.
			 *
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private readonly array $data) {
			}//end __construct()

			/**
			 * The data.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}//end jsonSerialize()
		};

		$this->assertSame(expected: ['id' => 'a-1', 'status' => 'open'], actual: (new SerialisedRow())->asArray(object: $object));
	}//end testASerialisableObjectGivesItsData()

	/**
	 * An object whose serialisation is not an array, or that is not serialisable, gives an empty row.
	 *
	 * @return void
	 */
	public function testAnObjectThatDoesNotSerialiseToAnArrayGivesAnEmptyRow(): void {
		$scalar = new class() {

			/**
			 * A scalar, not a row.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'not a row';
			}//end jsonSerialize()
		};
		$row    = new SerialisedRow();

		$this->assertSame(expected: [], actual: $row->asArray(object: $scalar));
		$this->assertSame(expected: [], actual: $row->asArray(object: new stdClass()));
	}//end testAnObjectThatDoesNotSerialiseToAnArrayGivesAnEmptyRow()

	/**
	 * Null and scalars give an empty row.
	 *
	 * @param mixed $value The result.
	 *
	 * @return void
	 */
	#[DataProvider('notRows')]
	public function testAnythingElseGivesAnEmptyRow(mixed $value): void {
		$this->assertSame(expected: [], actual: (new SerialisedRow())->asArray(object: $value));
	}//end testAnythingElseGivesAnEmptyRow()

	/**
	 * Results that are neither an array nor an object.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function notRows(): array {
		return [
			'null'   => [null],
			'string' => ['a-1'],
			'int'    => [7],
			'bool'   => [true],
		];
	}//end notRows()
}//end class
