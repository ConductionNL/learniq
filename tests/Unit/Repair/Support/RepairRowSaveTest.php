<?php
/**
 * Unit tests for RepairRowSave: it saves the fields a back-fill step derived
 * over the row without RBAC or multitenancy, passes an outcome key through
 * without saving, and turns a failure into a warning and `failed`.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Repair\Support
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

namespace OCA\Learniq\Tests\Unit\Repair\Support;

use OCA\Learniq\Repair\Support\RepairRowSave;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(RepairRowSave::class)]
class RepairRowSaveTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The helper under test.
	 *
	 * @var RepairRowSave
	 */
	private RepairRowSave $save;

	/**
	 * Build the helper over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->save = new RepairRowSave(
			objectService: $this->objectService,
			logger: $this->logger,
			label: 'BackfillExample',
			schema: 'grade-entry',
			noun: 'grade'
		);
	}//end setUp()

	/**
	 * Derived fields are saved over the row, by uuid, without RBAC or
	 * multitenancy, and the row counts as stamped.
	 *
	 * @return void
	 */
	public function testDerivedFieldsAreSavedOverTheRow(): void {
		$saved = [];
		$entity = $this->createMock(ObjectEntity::class);
		$this->objectService->expects($this->once())->method('saveObject')
			->willReturnCallback(
				function (...$args) use (&$saved, $entity) {
					$saved = $args;
					return $entity;
				}
			);
		$this->logger->expects($this->never())->method('warning');

		$outcome = $this->save->stamp(
			row: ['id' => 'u1', 'learnerId' => 'alice', 'learnerRef' => null],
			derive: static fn (): array => ['learnerRef' => 'p1']
		);

		$this->assertSame('stamped', $outcome);
		$this->assertSame(['id' => 'u1', 'learnerId' => 'alice', 'learnerRef' => 'p1'], $saved[0]);
		$this->assertInstanceOf(ObjectSaveOptions::class, $saved[1]);
		$this->assertSame('u1', $saved[1]->uuid);
		$this->assertSame('learniq', $saved[1]->target->register);
		$this->assertSame('grade-entry', $saved[1]->target->schema);
		$this->assertFalse($saved[2]);
		$this->assertFalse($saved[3]);
	}//end testDerivedFieldsAreSavedOverTheRow()

	/**
	 * An outcome key from the derive is returned and nothing is saved.
	 *
	 * @return void
	 */
	public function testOutcomeKeyIsCountedWithoutSaving(): void {
		$this->objectService->expects($this->never())->method('saveObject');

		$outcome = $this->save->stamp(row: ['id' => 'u1'], derive: static fn (): string => 'noProfile');

		$this->assertSame('noProfile', $outcome);
	}//end testOutcomeKeyIsCountedWithoutSaving()

	/**
	 * A null derive leaves the row uncounted and unsaved.
	 *
	 * @return void
	 */
	public function testNullDeriveLeavesTheRowUncounted(): void {
		$this->objectService->expects($this->never())->method('saveObject');

		$this->assertNull($this->save->stamp(row: ['id' => 'u1'], derive: static fn (): ?array => null));
	}//end testNullDeriveLeavesTheRowUncounted()

	/**
	 * A failing save is logged under the step's label and counts as failed.
	 *
	 * @return void
	 */
	public function testFailingSaveIsLoggedAndCountsAsFailed(): void {
		$this->objectService->method('saveObject')->willThrowException(new RuntimeException('disk full'));
		$this->logger->expects($this->once())->method('warning')
			->with('[BackfillExample] Could not stamp grade {id}: {msg}', ['id' => 'u1', 'msg' => 'disk full']);

		$outcome = $this->save->stamp(row: ['id' => 'u1'], derive: static fn (): array => ['learnerRef' => 'p1']);

		$this->assertSame('failed', $outcome);
	}//end testFailingSaveIsLoggedAndCountsAsFailed()

	/**
	 * A failing derive is logged too, and nothing is saved.
	 *
	 * @return void
	 */
	public function testFailingDeriveIsLoggedAndCountsAsFailed(): void {
		$this->objectService->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('warning');

		$outcome = $this->save->stamp(
			row: ['id' => 'u1'],
			derive: static function (): array {
				throw new RuntimeException('lookup down');
			}
		);

		$this->assertSame('failed', $outcome);
	}//end testFailingDeriveIsLoggedAndCountsAsFailed()
	/**
	 * A row without an `id` is saved under its `uuid`.
	 *
	 * @return void
	 */
	public function testARowWithoutIdIsSavedUnderItsUuid(): void {
		$saved = [];
		$this->objectService->expects($this->once())->method('saveObject')
			->willReturnCallback(
				function (...$args) use (&$saved) {
					$saved = $args;
					return $this->createMock(ObjectEntity::class);
				}
			);

		$outcome = $this->save->stamp(row: ['uuid' => 'u2'], derive: static fn (): array => ['learnerRef' => 'p1']);

		$this->assertSame('stamped', $outcome);
		$this->assertSame('u2', $saved[1]->uuid);
	}//end testARowWithoutIdIsSavedUnderItsUuid()
}//end class
