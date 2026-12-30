<?php
/**
 * Learniq ListenerObjectAccess tests
 *
 * The reads and saves a listener makes through OpenRegister, with and without
 * the caller's own access checks.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude test of a shared listener helper: it adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\ListenerObjectAccess;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the listeners' object access helpers.
 *
 * @spec exclude test of a shared listener helper: it adds no behaviour of its own
 */
class ListenerObjectAccessTest extends TestCase {

	/**
	 * The mocked OpenRegister object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objectService;

	/**
	 * The mocked logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The class that uses the trait, exposing its private helpers.
	 *
	 * @var object
	 */
	private object $subject;

	/**
	 * Build the subject around fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->subject       = new class ($this->objectService, $this->logger) {
			use ListenerObjectAccess;

			public function __construct(private ObjectService $objectService, private LoggerInterface $logger) {
			}

			public function call(string $method, mixed ...$arguments): mixed {
				return $this->{$method}(...$arguments);
			}
		};
	}//end setUp()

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
	 * A checked read asks for the register and schema and returns the row, or null when absent.
	 *
	 * @return void
	 */
	public function testFindRowReturnsTheRowOrNull(): void {
		$this->objectService->expects($this->exactly(2))->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options, bool $_rbac=true): ?ObjectEntity {
				$this->assertSame('reg', $options->register);
				$this->assertSame('sch', $options->schema);
				$this->assertTrue($_rbac);
				return ($id === 'one') ? $this->entity(['id' => 'one']) : null;
			}
		);

		$this->assertSame(['id' => 'one'], $this->subject->call('findRow', 'reg', 'sch', 'one'));
		$this->assertNull($this->subject->call('findRow', 'reg', 'sch', 'gone'));
	}//end testFindRowReturnsTheRowOrNull()

	/**
	 * An unchecked read skips RBAC and answers null, logging why, when the read throws.
	 *
	 * @return void
	 */
	public function testFindRowUncheckedSkipsRbacAndLogsAFailure(): void {
		$this->objectService->expects($this->exactly(2))->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options, bool $_rbac=true): ?ObjectEntity {
				$this->assertFalse($_rbac);
				if ($id === 'bad') {
					throw new \RuntimeException('no access');
				}

				return $this->entity(['id' => $id]);
			}
		);
		$this->logger->expects($this->once())->method('debug')->with(
			'[lbl] {schema} {id} not readable: {msg}',
			['schema' => 'sch', 'id' => 'bad', 'msg' => 'no access']
		);

		$this->assertSame(['id' => 'ok'], $this->subject->call('findRowUnchecked', 'reg', 'sch', 'ok', 'lbl'));
		$this->assertNull($this->subject->call('findRowUnchecked', 'reg', 'sch', 'bad', 'lbl'));
	}//end testFindRowUncheckedSkipsRbacAndLogsAFailure()

	/**
	 * A system read of an empty id is answered without a read; otherwise it skips RBAC and tenancy.
	 *
	 * @return void
	 */
	public function testFindRowAsSystemSkipsChecksAndEmptyIds(): void {
		$this->objectService->expects($this->once())->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options, bool $_rbac=true, bool $_multitenancy=true): ?ObjectEntity {
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				return $this->entity(['id' => $id]);
			}
		);

		$this->assertNull($this->subject->call('findRowAsSystem', 'reg', 'sch', ''));
		$this->assertSame(['id' => 'x'], $this->subject->call('findRowAsSystem', 'reg', 'sch', 'x'));
	}//end testFindRowAsSystemSkipsChecksAndEmptyIds()

	/**
	 * The saves differ in which checks they skip, and the uuid variant carries the uuid.
	 *
	 * @return void
	 */
	public function testSavesSkipOnlyTheirOwnChecks(): void {
		$seen = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac=true, bool $_multitenancy=true) use (&$seen): ObjectEntity {
				$seen[] = [$options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy];
				return $this->entity(['saved' => true]);
			}
		);

		$this->subject->call('saveRow', ['a' => 1], 'reg', 'sch');
		$this->subject->call('saveRowAsSystem', ['a' => 1], 'reg', 'sch');
		$this->subject->call('saveRowWithUuidUnchecked', ['a' => 1], 'reg', 'sch', 'u-1');
		$returned = $this->subject->call('saveRowReturning', ['a' => 1], 'reg', 'sch');

		$this->assertSame(
			[
				['reg', 'sch', null, true, true],
				['reg', 'sch', null, false, false],
				['reg', 'sch', 'u-1', false, true],
				['reg', 'sch', null, true, true],
			],
			$seen
		);
		$this->assertSame(['saved' => true], $returned);
	}//end testSavesSkipOnlyTheirOwnChecks()

	/**
	 * An unchecked entity read skips RBAC and hands the entity back untouched.
	 *
	 * @return void
	 */
	public function testFindEntityUncheckedReturnsTheEntity(): void {
		$entity = $this->entity(['id' => 'e']);
		$this->objectService->expects($this->once())->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options, bool $_rbac=true) use ($entity): ObjectEntity {
				$this->assertFalse($_rbac);
				return $entity;
			}
		);

		$this->assertSame($entity, $this->subject->call('findEntityUnchecked', 'reg', 'sch', 'e'));
	}//end testFindEntityUncheckedReturnsTheEntity()
}//end class
