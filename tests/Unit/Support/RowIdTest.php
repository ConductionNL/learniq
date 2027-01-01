<?php

/**
 * Unit tests for RowId.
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

use OCA\Learniq\Support\RowId;
use PHPUnit\Framework\TestCase;

/**
 * A row names itself by id, by uuid or by its @self block, in that order.
 *
 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
 */
class RowIdTest extends TestCase {

	/**
	 * The id wins over the uuid and the @self block.
	 *
	 * @return void
	 *
	 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
	 */
	public function testIdWinsOverUuidAndSelf(): void {
		$row = ['id' => 'row-1', 'uuid' => 'uuid-1', '@self' => ['id' => 'self-1']];
		self::assertSame('row-1', (new RowId())->idOf($row));
	}//end testIdWinsOverUuidAndSelf()

	/**
	 * Without an id the uuid names the row.
	 *
	 * @return void
	 *
	 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
	 */
	public function testUuidNamesTheRowWithoutAnId(): void {
		$row = ['uuid' => 'uuid-1', '@self' => ['id' => 'self-1']];
		self::assertSame('uuid-1', (new RowId())->idOf($row));
	}//end testUuidNamesTheRowWithoutAnId()

	/**
	 * Without an id or uuid the @self block names the row.
	 *
	 * @return void
	 *
	 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
	 */
	public function testSelfBlockNamesTheRowWithoutIdOrUuid(): void {
		self::assertSame('self-1', (new RowId())->idOf(['@self' => ['id' => 'self-1']]));
	}//end testSelfBlockNamesTheRowWithoutIdOrUuid()

	/**
	 * A row that names itself nowhere has the empty id.
	 *
	 * @return void
	 *
	 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
	 */
	public function testRowWithoutAnyIdIsEmpty(): void {
		self::assertSame('', (new RowId())->idOf([]));
		self::assertSame('', (new RowId())->idOf(['@self' => ['name' => 'x']]));
		self::assertSame('', (new RowId())->idOf(['@self' => 'not-an-array']));
	}//end testRowWithoutAnyIdIsEmpty()

	/**
	 * An id that is not a string is not an id, and a set id hides later ones.
	 *
	 * @return void
	 *
	 * @spec exclude shared conversion helper test: the helper adds no behaviour of its own
	 */
	public function testNonStringIdIsEmpty(): void {
		self::assertSame('', (new RowId())->idOf(['id' => 42, 'uuid' => 'uuid-1']));
		self::assertSame('', (new RowId())->idOf(['uuid' => ['x'], '@self' => ['id' => 'self-1']]));
		self::assertSame('', (new RowId())->idOf(['@self' => ['id' => 7]]));
	}//end testNonStringIdIsEmpty()
}//end class
