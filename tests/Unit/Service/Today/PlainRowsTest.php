<?php

/**
 * Learniq PlainRows unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\PlainRows;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the PlainRows trait.
 */
class PlainRowsTest extends TestCase {

	/**
	 * A class using the trait, exposing plainRow() to the test.
	 *
	 * @return object
	 */
	private function reader(): object {
		return new class {
			use PlainRows;

			/**
			 * Expose the private plainRow().
			 *
			 * @param mixed $object The found object.
			 *
			 * @return array<string, mixed>|null
			 */
			public function row(mixed $object): ?array {
				return $this->plainRow(object: $object);
			}//end row()
		};
	}//end reader()

	/**
	 * An array is returned as it is.
	 *
	 * @return void
	 */
	public function testAnArrayIsReturnedUnchanged(): void {
		$row = ['id' => 'leave-1', 'status' => 'requested'];

		$this->assertSame(expected: $row, actual: $this->reader()->row($row));
	}//end testAnArrayIsReturnedUnchanged()

	/**
	 * An entity is turned into its serialised array.
	 *
	 * @return void
	 */
	public function testAnEntityIsSerialisedToAnArray(): void {
		$row = $this->reader()->row(OrEntityFactory::make(['id' => 'leave-1', 'status' => 'requested'], 'leave-request'));

		$this->assertIsArray(actual: $row);
		$this->assertSame(expected: 'leave-1', actual: $row['id']);
		$this->assertSame(expected: 'requested', actual: $row['status']);
	}//end testAnEntityIsSerialisedToAnArray()

	/**
	 * A JsonSerializable that serialises to a scalar, a plain object or a scalar is no row.
	 *
	 * @return void
	 */
	public function testAnythingThatIsNotAnArrayGivesNull(): void {
		$scalarJson = new class implements \JsonSerializable {
			/**
			 * Serialise to a string.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'not a row';
			}//end jsonSerialize()
		};

		$reader = $this->reader();
		$this->assertNull(actual: $reader->row($scalarJson));
		$this->assertNull(actual: $reader->row(new \stdClass()));
		$this->assertNull(actual: $reader->row('leave-1'));
		$this->assertNull(actual: $reader->row(null));
	}//end testAnythingThatIsNotAnArrayGivesNull()
}//end class
