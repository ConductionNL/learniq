<?php

/**
 * Unit tests for ObjectRowValues.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\CoversTrait;
use OCA\Learniq\Support\ObjectRow;
use OCA\Learniq\Support\ObjectRowValues;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ObjectRowValues.
 */
#[CoversTrait(\OCA\Learniq\Support\ObjectRowValues::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
class ObjectRowValuesTest extends TestCase {

	/**
	 * A host exposing the trait's private steps.
	 *
	 * @return object
	 */
	private static function host(): object {
		return new class () {
			use ObjectRowValues;

			private readonly ObjectRow $objectRow;

			public function __construct() {
				$this->objectRow = new ObjectRow();
			}

			public function rowOf(mixed $object): array {
				return $this->toRow(object: $object);
			}

			public function textOf(mixed $value): string {
				return $this->text(value: $value);
			}

			public function nullWhenEmpty(string $value): ?string {
				return $this->orNull(value: $value);
			}
		};
	}//end host()

	/**
	 * A row is an array as it is, a serialisable result as its data, and
	 * anything else as an empty array.
	 *
	 * @return void
	 */
	public function testARowIsThePlainArray(): void {
		$entity = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'u-1', 'name' => 'x'];
			}
		};

		$this->assertSame(['id' => 'u-1'], self::host()->rowOf(['id' => 'u-1']));
		$this->assertSame(['id' => 'u-1', 'name' => 'x'], self::host()->rowOf($entity));
		$this->assertSame([], self::host()->rowOf('u-1'));
	}//end testARowIsThePlainArray()

	/**
	 * Text keeps a string as it is and turns anything else into ''.
	 *
	 * @return void
	 */
	public function testTextKeepsAStringAndBlanksAnythingElse(): void {
		$this->assertSame(' Jan ', self::host()->textOf(' Jan '));
		$this->assertSame('', self::host()->textOf(12));
		$this->assertSame('', self::host()->textOf(null));
		$this->assertSame('', self::host()->textOf(['Jan']));
	}//end testTextKeepsAStringAndBlanksAnythingElse()

	/**
	 * Only an empty text becomes null.
	 *
	 * @return void
	 */
	public function testOnlyAnEmptyTextBecomesNull(): void {
		$this->assertNull(self::host()->nullWhenEmpty(''));
		$this->assertSame(' ', self::host()->nullWhenEmpty(' '));
		$this->assertSame('0', self::host()->nullWhenEmpty('0'));
	}//end testOnlyAnEmptyTextBecomesNull()
}//end class
