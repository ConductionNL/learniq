<?php

/**
 * Learniq CohortNameRestamp unit tests.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-the-child-switcher-shows-the-childs-group
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CohortNameRestamp;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A renamed group's new name lands on each of its enrolments, once, and a failure
 * on one enrolment never stops the others.
 */
#[CoversClass(CohortNameRestamp::class)]
class CohortNameRestampTest extends TestCase {

	/**
	 * The OpenRegister object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the restamp with doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(originalClassName: ObjectService::class);
		$this->logger        = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The restamp under test.
	 *
	 * @return CohortNameRestamp
	 */
	private function restamp(): CohortNameRestamp {
		return new CohortNameRestamp(objectService: $this->objectService, logger: $this->logger);
	}//end restamp()

	/**
	 * The enrolments are read by cohort and every one with another name is saved with the new one.
	 *
	 * @return void
	 */
	public function testEachEnrolmentWithAnotherNameIsSavedWithTheNewOne(): void {
		$this->objectService->expects($this->once())
			->method('findAll')
			->with(
				$this->callback(callback: 
					static fn (array $config): bool => $config['filters'] === ['register' => 'learniq', 'schema' => 'enrolment', 'cohortId' => 'cohort-1']
						&& $config['limit'] === 1000
				)
			)
			->willReturn(
				[
					['id' => 'e-1', 'cohortName' => '1A', 'learner' => 'l-1'],
					['id' => 'e-2', 'cohortName' => '1A', 'learner' => 'l-2'],
				]
			);

		$saved = [];
		$this->objectService->expects($this->exactly(count: 2))
			->method('saveObject')
			->willReturnCallback(
				function (array $object, ObjectSaveOptions $options) use (&$saved) {
					$saved[$options->uuid] = $object;
					return $this->createMock(originalClassName: \OCA\OpenRegister\Db\ObjectEntity::class);
				}
			);

		$this->restamp()->restamp(cohortId: 'cohort-1', name: '1B');

		$this->assertSame(expected: ['e-1', 'e-2'], actual: array_keys($saved));
		$this->assertSame(expected: '1B', actual: $saved['e-1']['cohortName']);
		$this->assertSame(expected: 'l-2', actual: $saved['e-2']['learner']);
	}//end testEachEnrolmentWithAnotherNameIsSavedWithTheNewOne()

	/**
	 * An enrolment that already carries the name, has no id, or is not a row is left alone.
	 *
	 * @return void
	 */
	public function testEnrolmentsThatNeedNoWriteAreSkipped(): void {
		$this->objectService->method('findAll')->willReturn(
			[
				['id' => 'e-1', 'cohortName' => '1B'],
				['cohortName' => '1A'],
				['id' => '', 'cohortName' => '1A'],
				'not a row',
			]
		);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->restamp()->restamp(cohortId: 'cohort-1', name: '1B');
	}//end testEnrolmentsThatNeedNoWriteAreSkipped()

	/**
	 * A row that arrives as an entity is read through jsonSerialize, and a row with a uuid key counts.
	 *
	 * @return void
	 */
	public function testAnEntityRowAndAUuidKeyAreRead(): void {
		$entity = new class () implements \JsonSerializable {
			/**
			 * The entity as OpenRegister returns it.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'e-9', 'cohortName' => '1A', '@self' => ['id' => 9]];
			}//end jsonSerialize()
		};
		$this->objectService->method('findAll')->willReturn([$entity]);

		$saved = null;
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(
				function (array $object, ObjectSaveOptions $options) use (&$saved) {
					$saved = [$object, $options->uuid];
					return $this->createMock(originalClassName: \OCA\OpenRegister\Db\ObjectEntity::class);
				}
			);

		$this->restamp()->restamp(cohortId: 'cohort-1', name: '1B');

		$this->assertSame(expected: 'e-9', actual: $saved[1]);
		$this->assertSame(expected: '1B', actual: $saved[0]['cohortName']);
		$this->assertArrayNotHasKey(key: '@self', array: $saved[0], message: 'the @self block is dropped so the save checks no folder rights');
	}//end testAnEntityRowAndAUuidKeyAreRead()

	/**
	 * A failed read is logged and nothing is written.
	 *
	 * @return void
	 */
	public function testAFailedReadIsLoggedAndWritesNothing(): void {
		$this->objectService->method('findAll')->willThrowException(new RuntimeException('db down'));
		$this->objectService->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains(string: 'could not be read'),
				$this->callback(callback: static fn (array $ctx): bool => $ctx['group'] === 'cohort-1' && $ctx['msg'] === 'db down')
			);

		$this->restamp()->restamp(cohortId: 'cohort-1', name: '1B');
	}//end testAFailedReadIsLoggedAndWritesNothing()

	/**
	 * A save that fails is logged and the next enrolment is still saved.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsLoggedAndTheNextEnrolmentIsStillSaved(): void {
		$this->objectService->method('findAll')->willReturn(
			[
				['id' => 'e-1', 'cohortName' => '1A'],
				['id' => 'e-2', 'cohortName' => '1A'],
			]
		);

		$uuids = [];
		$this->objectService->expects($this->exactly(count: 2))
			->method('saveObject')
			->willReturnCallback(
				function (array $object, ObjectSaveOptions $options) use (&$uuids) {
					$uuids[] = $options->uuid;
					if ($options->uuid === 'e-1') {
						throw new RuntimeException('locked');
					}

					return $this->createMock(originalClassName: \OCA\OpenRegister\Db\ObjectEntity::class);
				}
			);
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains(string: 'Could not write'),
				$this->callback(callback: static fn (array $ctx): bool => $ctx['id'] === 'e-1' && $ctx['msg'] === 'locked')
			);

		$this->restamp()->restamp(cohortId: 'cohort-1', name: '1B');

		$this->assertSame(expected: ['e-1', 'e-2'], actual: $uuids);
	}//end testAFailedSaveIsLoggedAndTheNextEnrolmentIsStillSaved()
}//end class
