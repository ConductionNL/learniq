<?php

/**
 * Learniq result-to-array helper tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use JsonSerializable;
use OCA\Learniq\Support\ObjectRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * A result becomes a plain array: an array as is, a serialisable object as its
 * serialised data, anything else as an empty array.
 */
#[CoversClass(\OCA\Learniq\Support\ObjectRow::class)]
class ObjectRowTest extends TestCase {

	/**
	 * An array comes back untouched.
	 *
	 * @return void
	 */
	public function testAnArrayComesBackAsIs(): void {
		$row = ['id' => 'a-1', 'title' => 'Lesson'];

		$this->assertSame($row, (new ObjectRow())->asArray(object: $row));
	}//end testAnArrayComesBackAsIs()

	/**
	 * A serialisable object becomes the data it serialises to.
	 *
	 * @return void
	 */
	public function testASerialisableObjectBecomesItsSerialisedData(): void {
		$object = new class () implements JsonSerializable {

			/**
			 * The serialised data.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'b-2'];
			}//end jsonSerialize()
		};

		$this->assertSame(['id' => 'b-2'], (new ObjectRow())->asArray(object: $object));
	}//end testASerialisableObjectBecomesItsSerialisedData()

	/**
	 * Anything else becomes an empty array, never an error.
	 *
	 * @return void
	 */
	public function testAnythingElseBecomesAnEmptyArray(): void {
		$helper = new ObjectRow();

		$this->assertSame([], $helper->asArray(object: new stdClass()));
		$this->assertSame([], $helper->asArray(object: null));
		$this->assertSame([], $helper->asArray(object: 'text'));
		$this->assertSame([], $helper->asArray(object: 42));
	}//end testAnythingElseBecomesAnEmptyArray()
}//end class
