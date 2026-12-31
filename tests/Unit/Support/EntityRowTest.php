<?php

/**
 * EntityRow unit tests: an array stays as it is, an entity becomes its serialised data.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Support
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

namespace OCA\Learniq\Tests\Unit\Support;

use JsonSerializable;
use OCA\Learniq\Support\EntityRow;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The row a caller reads is the array it gave, or the entity's serialised data.
 */
#[CoversClass(EntityRow::class)]
final class EntityRowTest extends TestCase {

	/**
	 * An array comes back unchanged, keys and order included.
	 *
	 * @return void
	 */
	public function testAnArrayIsReturnedAsItIs(): void {
		$row = ['b' => 2, 'a' => ['nested' => true], 'id' => 'r1'];

		self::assertSame(expected: $row, actual: (new EntityRow())->asArray(row: $row));
	}//end testAnArrayIsReturnedAsItIs()

	/**
	 * An empty array stays an empty array.
	 *
	 * @return void
	 */
	public function testAnEmptyArrayStaysEmpty(): void {
		self::assertSame(expected: [], actual: (new EntityRow())->asArray(row: []));
	}//end testAnEmptyArrayStaysEmpty()

	/**
	 * An object is read through its jsonSerialize(), once.
	 *
	 * @return void
	 */
	public function testAnEntityBecomesItsSerialisedData(): void {
		$entity = new class() implements JsonSerializable {

			/**
			 * How often the row was asked for.
			 *
			 * @var integer
			 */
			public int $calls = 0;

			/**
			 * The serialised row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				$this->calls++;
				return ['id' => 'e1', 'name' => 'Anna'];
			}//end jsonSerialize()
		};

		self::assertSame(expected: ['id' => 'e1', 'name' => 'Anna'], actual: (new EntityRow())->asArray(row: $entity));
		self::assertSame(expected: 1, actual: $entity->calls);
	}//end testAnEntityBecomesItsSerialisedData()

	/**
	 * An OpenRegister object entity becomes the same data its own jsonSerialize() gives.
	 *
	 * @return void
	 */
	public function testAnObjectEntityBecomesItsJson(): void {
		$entity = OrEntityFactory::make(['title' => 'Les 1'], 'lesson', 'learniq', 'l1');

		self::assertSame(expected: $entity->jsonSerialize(), actual: (new EntityRow())->asArray(row: $entity));
	}//end testAnObjectEntityBecomesItsJson()
}//end class
