<?php
/**
 * Unit tests for SystemRowRead: one learniq object by uuid, read unrendered
 * without RBAC or multitenancy, as an array with its id set.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use OCA\Learniq\Support\SystemRowRead;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SystemRowRead::class)]
class SystemRowReadTest extends TestCase {

	/**
	 * An entity that serialises to the given row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($row);

		return $entity;
	}//end entity()

	/**
	 * A found object is read as the system, unrendered, in the learniq
	 * register and the given schema, and keeps its own id.
	 *
	 * @return void
	 */
	public function testAFoundObjectIsReadAsTheSystem(): void {
		$calls = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')->willReturnCallback(
			function (...$args) use (&$calls) {
				$calls = $args;
				return $this->entity(row: ['id' => 'c1', 'name' => 'Year 1']);
			}
		);

		$row = (new SystemRowRead(objects: $objects))->byId(schema: 'cohort', id: 'c1');

		$this->assertSame(['id' => 'c1', 'name' => 'Year 1'], $row);
		$this->assertSame('c1', $calls[0]);
		$this->assertInstanceOf(ObjectFindOptions::class, $calls[1]);
		$this->assertSame('learniq', $calls[1]->register);
		$this->assertSame('cohort', $calls[1]->schema);
		$this->assertFalse($calls[1]->render);
		$this->assertFalse($calls[2]);
		$this->assertFalse($calls[3]);
	}//end testAFoundObjectIsReadAsTheSystem()

	/**
	 * A row without an id of its own gets the uuid it was read by.
	 *
	 * @return void
	 */
	public function testARowWithoutAnIdGetsTheUuid(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($this->entity(row: ['name' => 'Year 1']));

		$row = (new SystemRowRead(objects: $objects))->byId(schema: 'cohort', id: 'c1');

		$this->assertSame('c1', $row['id']);
	}//end testARowWithoutAnIdGetsTheUuid()

	/**
	 * A blank uuid reads as null without a lookup.
	 *
	 * @return void
	 */
	public function testABlankUuidReadsAsNull(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');

		$this->assertNull((new SystemRowRead(objects: $objects))->byId(schema: 'cohort', id: ''));
	}//end testABlankUuidReadsAsNull()

	/**
	 * A missing object reads as null.
	 *
	 * @return void
	 */
	public function testAMissingObjectReadsAsNull(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertNull((new SystemRowRead(objects: $objects))->byId(schema: 'cohort', id: 'c1'));
	}//end testAMissingObjectReadsAsNull()
	/**
	 * rowById reads the same object but leaves a missing id missing, and a
	 * blank uuid reads nothing.
	 *
	 * @return void
	 */
	public function testRowByIdLeavesTheIdAsStored(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')->willReturn($this->entity(row: ['name' => 'Year 1']));
		$read = new SystemRowRead(objects: $objects);

		$this->assertSame(['name' => 'Year 1'], $read->rowById(schema: 'cohort', id: 'c1'));
		$this->assertNull($read->rowById(schema: 'cohort', id: ''));
	}//end testRowByIdLeavesTheIdAsStored()
}//end class
