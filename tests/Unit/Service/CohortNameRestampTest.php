<?php

/**
 * A renamed cohort's name is written on each of its enrolments that carries
 * another name, and a failed read or write is logged without stopping the rest.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Learniq\Service\CohortNameRestamp;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for CohortNameRestamp.
 */
class CohortNameRestampTest extends TestCase {

	/**
	 * The object service double.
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
	 * The saves made, each the saved object and its options.
	 *
	 * @var list<array{0: array<string, mixed>, 1: ObjectSaveOptions, 2: bool, 3: bool}>
	 */
	private array $saves = [];

	/**
	 * Build the service with doubles that record every save.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(originalClassName: ObjectService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->saves = [];
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy) use ($entity): ObjectEntity {
				$this->saves[] = [$object, $options, $_rbac, $_multitenancy];
				return $entity;
			}
		);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return CohortNameRestamp
	 */
	private function restamp(): CohortNameRestamp {
		return new CohortNameRestamp(objectService: $this->objectService, logger: $this->logger);
	}//end restamp()

	/**
	 * It reads the cohort's enrolments outside RBAC and writes the new name only where it differs.
	 *
	 * @return void
	 */
	public function testWritesTheNewNameOnEnrolmentsThatCarryAnother(): void {
		$this->objectService->expects($this->once())->method('findAll')->with(
			[
				'filters' => ['register' => 'learniq', 'schema' => 'enrolment', 'cohortId' => 'cohort-1'],
				'limit'   => 1000,
			],
			false,
			false
		)->willReturn(
			[
				['id' => 'enrolment-1', 'cohortName' => '3A', 'learner' => 'anna', '@self' => ['owner' => 'admin']],
				['id' => 'enrolment-2', 'cohortName' => '3B'],
				['cohortName' => '3A'],
				['id' => '', 'cohortName' => '3A'],
			]
		);

		$this->restamp()->restamp(cohortId: 'cohort-1', name: '3B');

		$this->assertCount(expectedCount: 1, haystack: $this->saves);
		[$object, $options, $rbac, $multitenancy] = $this->saves[0];
		$this->assertSame(expected: ['id' => 'enrolment-1', 'cohortName' => '3B', 'learner' => 'anna'], actual: $object);
		$this->assertSame(expected: 'enrolment-1', actual: $options->uuid);
		$this->assertSame(expected: 'learniq', actual: $options->target->register);
		$this->assertSame(expected: 'enrolment', actual: $options->target->schema);
		$this->assertFalse(condition: $rbac);
		$this->assertFalse(condition: $multitenancy);
	}//end testWritesTheNewNameOnEnrolmentsThatCarryAnother()

	/**
	 * An enrolment read as an entity is restamped from its serialised row, by its uuid.
	 *
	 * @return void
	 */
	public function testRestampsAnEnrolmentReadAsAnEntity(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * The enrolment row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'enrolment-7', 'cohortName' => 'Old'];
			}
		};
		$this->objectService->method('findAll')->willReturn([$entity, 'not a row']);

		$this->restamp()->restamp(cohortId: 'cohort-2', name: 'New');

		$this->assertCount(expectedCount: 1, haystack: $this->saves);
		$this->assertSame(expected: ['uuid' => 'enrolment-7', 'cohortName' => 'New'], actual: $this->saves[0][0]);
		$this->assertSame(expected: 'enrolment-7', actual: $this->saves[0][1]->uuid);
	}//end testRestampsAnEnrolmentReadAsAnEntity()

	/**
	 * A failed read is logged and nothing is written.
	 *
	 * @return void
	 */
	public function testFailedReadIsLoggedAndWritesNothing(): void {
		$this->objectService->method('findAll')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'could not be read'),
			['group' => 'cohort-3', 'msg' => 'database gone']
		);

		$this->restamp()->restamp(cohortId: 'cohort-3', name: 'New');

		$this->assertSame(expected: [], actual: $this->saves);
	}//end testFailedReadIsLoggedAndWritesNothing()

	/**
	 * A failed write is logged and the next enrolment is still written.
	 *
	 * @return void
	 */
	public function testFailedWriteIsLoggedAndTheRestContinues(): void {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$written = [];
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willReturn(
			[
				['id' => 'enrolment-1', 'cohortName' => 'Old'],
				['id' => 'enrolment-2', 'cohortName' => 'Old'],
			]
		);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$written, $entity): ObjectEntity {
				if ($object['id'] === 'enrolment-1') {
					throw new RuntimeException('locked');
				}

				$written[] = $object['id'];
				return $entity;
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'Could not write the group name'),
			['id' => 'enrolment-1', 'msg' => 'locked']
		);

		(new CohortNameRestamp(objectService: $objectService, logger: $this->logger))->restamp(cohortId: 'cohort-4', name: 'New');

		$this->assertSame(expected: ['enrolment-2'], actual: $written);
	}//end testFailedWriteIsLoggedAndTheRestContinues()
}//end class
