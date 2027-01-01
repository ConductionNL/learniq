<?php

/**
 * Unit tests for ResultArrays.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use OCA\Learniq\Support\ResultArrays;
use PHPUnit\Framework\TestCase;

/**
 * A result list becomes a list of plain arrays.
 *
 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
 */
class ResultArraysTest extends TestCase {

	/**
	 * Arrays stay as they are, in order and renumbered from zero.
	 *
	 * @return void
	 *
	 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
	 */
	public function testArraysKeepTheirOrderAndAreRenumbered(): void {
		$result = (new ResultArrays())->arraysOf(['b' => ['id' => 'two'], 'a' => ['id' => 'one']]);
		self::assertSame([['id' => 'two'], ['id' => 'one']], $result);
	}//end testArraysKeepTheirOrderAndAreRenumbered()

	/**
	 * A serialisable object becomes its data.
	 *
	 * @return void
	 *
	 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
	 */
	public function testSerialisableObjectBecomesItsData(): void {
		$object = new class () implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'obj-1', 'title' => 'Course'];
			}
		};
		$result = (new ResultArrays())->arraysOf([['id' => 'first'], $object]);
		self::assertSame([['id' => 'first'], ['id' => 'obj-1', 'title' => 'Course']], $result);
	}//end testSerialisableObjectBecomesItsData()

	/**
	 * Anything else, scalars and objects without jsonSerialize, is left out.
	 *
	 * @return void
	 *
	 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
	 */
	public function testOtherValuesAreLeftOut(): void {
		$result = (new ResultArrays())->arraysOf(['text', 12, null, new \stdClass(), ['id' => 'kept']]);
		self::assertSame([['id' => 'kept']], $result);
		self::assertSame([], (new ResultArrays())->arraysOf([]));
	}//end testOtherValuesAreLeftOut()
}//end class
