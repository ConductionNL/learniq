<?php

/**
 * Learniq SyncRows unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/enrolment/spec.md#requirement-classes-from-the-student-administration-land-as-cohorts
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SyncRows;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SyncRows: the system-level row reads and writes of a sync.
 */
class SyncRowsTest extends TestCase {

	/**
	 * The mocked object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The service under test.
	 *
	 * @var SyncRows
	 */
	private SyncRows $rows;

	/**
	 * Build the service over a mocked object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->rows    = new SyncRows(objectService: $this->objects);
	}//end setUp()

	/**
	 * The id is read from `id`, `@self.id` or `uuid`, in that order.
	 *
	 * @return void
	 */
	public function testIdOfReadsIdSelfThenUuid(): void {
		$this->assertSame(expected: 'a', actual: $this->rows->idOf(['id' => 'a', '@self' => ['id' => 'b'], 'uuid' => 'c']));
		$this->assertSame(expected: 'b', actual: $this->rows->idOf(['@self' => ['id' => 'b'], 'uuid' => 'c']));
		$this->assertSame(expected: 'c', actual: $this->rows->idOf(['id' => '', 'uuid' => 'c']));
		$this->assertSame(expected: '7', actual: $this->rows->idOf(['id' => 7]));
		$this->assertSame(expected: '', actual: $this->rows->idOf(['id' => ['x'], 'name' => 'n']));
	}//end testIdOfReadsIdSelfThenUuid()

	/**
	 * `first` reads one row, scoped to the register and schema, without RBAC, and moves the id out of `@self`.
	 *
	 * @return void
	 */
	public function testFirstReadsOneScopedRow(): void {
		$this->objects->expects($this->once())->method('findAll')->with(
			['filters' => ['name' => 'x', 'register' => 'learniq', 'schema' => 'cohort'], 'limit' => 1],
			false,
			false
		)->willReturn([['@self' => ['id' => 'u1'], 'name' => 'x']]);

		$this->assertSame(expected: ['name' => 'x', 'id' => 'u1'], actual: $this->rows->first(schema: 'cohort', filters: ['name' => 'x']));
	}//end testFirstReadsOneScopedRow()

	/**
	 * `first` is null when nothing matches.
	 *
	 * @return void
	 */
	public function testFirstIsNullWithoutAMatch(): void {
		$this->objects->method('findAll')->willReturn([]);

		$this->assertNull(actual: $this->rows->first(schema: 'cohort', filters: []));
	}//end testFirstIsNullWithoutAMatch()

	/**
	 * `all` reads up to 5000 rows and turns entities into arrays.
	 *
	 * @return void
	 */
	public function testAllReadsEveryRowUpToTheLimit(): void {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['@self' => ['id' => 'u2'], 'name' => 'two']);
		$this->objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => 'learniq', 'schema' => 'cohort'], 'limit' => 5000],
			false,
			false
		)->willReturn([['id' => '1', 'name' => 'one'], $entity]);

		$result = $this->rows->all(schema: 'cohort', filters: []);

		$this->assertCount(expectedCount: 2, haystack: $result);
		$this->assertSame(expected: ['id' => '1', 'name' => 'one'], actual: $result[0]);
		$this->assertSame(expected: ['name' => 'two', 'id' => 'u2'], actual: $result[1]);
	}//end testAllReadsEveryRowUpToTheLimit()

	/**
	 * `save` writes without RBAC, strips `id` and `@self`, updates by the row's id and merges the saved row.
	 *
	 * @return void
	 */
	public function testSaveWritesAsTheSystemAndMergesTheSavedRow(): void {
		$saved = $this->createMock(originalClassName: ObjectEntity::class);
		$saved->method('jsonSerialize')->willReturn(['@self' => ['id' => 'u9'], 'name' => 'saved']);

		$this->objects->expects($this->once())->method('saveObject')->with(
			['name' => 'draft'],
			$this->callback(callback: static fn ($options): bool => $options->uuid === 'u9' && $options->target->schema === 'cohort'),
			false,
			false
		)->willReturn($saved);

		$result = $this->rows->save(schema: 'cohort', row: ['id' => 'u9', '@self' => ['x' => 1], 'name' => 'draft']);

		$this->assertSame(expected: ['name' => 'saved', 'id' => 'u9'], actual: $result);
	}//end testSaveWritesAsTheSystemAndMergesTheSavedRow()

	/**
	 * A row without an id is created: no uuid is passed.
	 *
	 * @return void
	 */
	public function testSaveWithoutAnIdCreates(): void {
		$saved = $this->createMock(originalClassName: ObjectEntity::class);
		$saved->method('jsonSerialize')->willReturn(['name' => 'n']);

		$this->objects->expects($this->once())->method('saveObject')->with(
			['name' => 'n'],
			$this->callback(callback: static fn ($options): bool => $options->uuid === null),
			false,
			false
		)->willReturn($saved);

		$this->assertSame(expected: ['name' => 'n'], actual: $this->rows->save(schema: 'cohort', row: ['name' => 'n']));
	}//end testSaveWithoutAnIdCreates()

}//end class
