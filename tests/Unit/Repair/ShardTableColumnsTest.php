<?php

/**
 * ShardTableColumns: the defaults and write rules callers rely on.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Repair;

use Error;
use OCA\Learniq\Repair\ShardTableColumns;
use PHPUnit\Framework\TestCase;

/**
 * A shard table and the columns it has.
 */
final class ShardTableColumnsTest extends TestCase {

	/**
	 * The table and its columns are kept as given.
	 *
	 * @return void
	 */
	public function testTheTableAndItsColumnsAreKeptAsGiven(): void {
		$shard = new ShardTableColumns(table: 'oc_or_shard_1', columns: ['naam', 'name']);

		$this->assertSame('oc_or_shard_1', $shard->table);
		$this->assertSame(['naam', 'name'], $shard->columns);
	}//end testTheTableAndItsColumnsAreKeptAsGiven()

	/**
	 * The column list cannot be changed once the table was read.
	 *
	 * @return void
	 */
	public function testTheColumnListIsReadOnly(): void {
		$shard = new ShardTableColumns(table: 't', columns: []);

		$this->expectException(Error::class);
		$shard->columns = ['x'];
	}//end testTheColumnListIsReadOnly()
}//end class
