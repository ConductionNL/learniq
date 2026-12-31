<?php

/**
 * RolloverExecutionService: an archived from-cohort, an enrolment already
 * carried, an existing cohort group and an OSO export that cannot be requested.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\IntegriqExchangeClient;
use OCA\Learniq\Service\RolloverExecutionService;
use OCA\Learniq\Service\RolloverService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IGroup;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edges of one promotion run.
 */
#[CoversClass(\OCA\Learniq\Service\RolloverExecutionService::class)]
#[UsesClass(\OCA\Learniq\Service\RolloverService::class)]
#[UsesClass(\OCA\Learniq\Service\NextProgrammeYear::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
class RolloverExecutionServiceTest extends TestCase {

	/**
	 * Stored rows per schema.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Every save: [schema, object].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $saves = [];

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The Integriq client.
	 *
	 * @var IntegriqExchangeClient&MockObject
	 */
	private IntegriqExchangeClient&MockObject $integriq;

	/**
	 * The service over the stored rows.
	 *
	 * @return RolloverExecutionService
	 */
	private function service(): RolloverExecutionService {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				foreach (($this->rows[(string)$options?->schema] ?? []) as $row) {
					if ($row['id'] === $id) {
						return OrEntityFactory::make($row, (string)$options?->schema);
					}
				}

				return null;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$filters = $config['filters'];
				$found = [];
				foreach (($this->rows[$filters['schema']] ?? []) as $row) {
					if (($filters['learnerId'] ?? null) !== null && ($row['learnerId'] ?? null) !== $filters['learnerId']) {
						continue;
					}

					if (($filters['name'] ?? null) !== null && ($row['name'] ?? null) !== $filters['name']) {
						continue;
					}

					$found[] = $row;
				}

				return $found;
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->saves[] = [(string)$options->target->schema, $object];
				return OrEntityFactory::make(array_merge(['id' => 'saved-' . count($this->saves)], $object), (string)$options->target->schema);
			}
		);
		$this->groups = $this->createMock(type: IGroupManager::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);
		$this->integriq = $this->createMock(type: IntegriqExchangeClient::class);

		return new RolloverExecutionService(
			objectService: $objects,
			groupManager: $this->groups,
			logger: $this->logger,
			rolloverService: new RolloverService(objectService: $objects),
			integriq: $this->integriq
		);
	}//end service()

	/**
	 * The plan promoting cohort c1 to MV2A.
	 *
	 * @param array<int, array<string, string>> $overrides Learner overrides.
	 *
	 * @return array<string, mixed>
	 */
	private static function plan(array $overrides = []): array {
		return [
			'toAcademicYear' => '2026-2027',
			'tenant_id' => 't1',
			'mappings' => [['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => 'MV2A']],
			'learnerOverrides' => $overrides,
		];
	}//end plan()

	/**
	 * The saved objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function savesOf(string $schema): array {
		$ofSchema = array_filter($this->saves, static fn (array $save): bool => $save[0] === $schema);

		return array_values(array_map(static fn (array $save): array => $save[1], $ofSchema));
	}//end savesOf()

	/**
	 * An archived from-cohort is not saved again; an enrolment already in the
	 * to-cohort is not saved again; an existing group is logged with the member count.
	 *
	 * @return void
	 */
	public function testARerunLeavesWhatIsAlreadyDone(): void {
		$this->rows = [
			'cohort'    => [
				['id' => 'c1', 'name' => 'MV1A', 'learnerIds' => ['l1', 'l2'], 'lifecycle' => 'archived'],
				['id' => 'to-1', 'name' => 'MV2A', 'academicYear' => '2026-2027', 'tenant_id' => 't1', 'learnerIds' => ['l1', 'l2']],
			],
			'enrolment' => [
				['id' => 'e1', 'learnerId' => 'l1', 'lifecycle' => 'active', 'mandatory' => true, 'cohortId' => 'to-1'],
				['id' => 'e2', 'learnerId' => 'l2', 'lifecycle' => 'active', 'mandatory' => true, 'cohortId' => 'c1'],
			],
		];
		$service = $this->service();
		$this->groups->method('get')->willReturn(value: $this->createMock(type: IGroup::class));
		$this->groups->expects($this->never())->method('createGroup');
		$this->logger->expects($this->once())->method('info')->with(
			$this->stringContains(string: 'Synced cohort group'),
			['g' => 'scholiq-cohort-2026-2027-mv2a', 'n' => 2]
		);

		self::assertSame(expected: ['c1' => 'done'], actual: $service->execute(plan: self::plan()));

		$cohorts = $this->savesOf(schema: 'cohort');
		self::assertCount(expectedCount: 1, haystack: $cohorts, message: 'only the to-cohort; the archived from-cohort is left');
		self::assertSame(expected: 'to-1', actual: $cohorts[0]['id']);
		self::assertSame(expected: ['e2'], actual: array_column($this->savesOf(schema: 'enrolment'), 'id'));
	}//end testARerunLeavesWhatIsAlreadyDone()

	/**
	 * An outflow learner whose OSO export cannot be requested is logged and gets no dossier review.
	 *
	 * @return void
	 */
	public function testAnOutflowWithoutAnExportIsLoggedAndSkipped(): void {
		$this->rows = ['cohort' => [['id' => 'c1', 'name' => 'MV1A', 'learnerIds' => ['l3'], 'lifecycle' => 'active']]];
		$service = $this->service();
		$this->integriq->expects($this->once())->method('requestJob')->willThrowException(new RuntimeException('no oso'));
		$this->logger->expects($this->atLeastOnce())->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				if (str_contains($message, 'No OSO export') === true) {
					self::assertSame(expected: ['l' => 'l3', 'msg' => 'no oso'], actual: $context);
				}
			}
		);

		$plan = self::plan(overrides: [['learnerId' => 'l3', 'action' => 'outflow']]);
		self::assertSame(expected: ['c1' => 'done'], actual: $service->execute(plan: $plan));
		self::assertSame(expected: [], actual: $this->savesOf(schema: 'dossier-review'));
	}//end testAnOutflowWithoutAnExportIsLoggedAndSkipped()

	/**
	 * A retained learner is placed in the to-year cohort; an outflow learner is not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-year-rollover/spec.md#scenario-doubleur-stays-in-the-same-leerjaar
	 */
	public function testARetainedLearnerJoinsTheToYearCohortAndAnOutflowLearnerDoesNot(): void {
		$this->rows = ['cohort' => [['id' => 'c1', 'name' => 'MV1A', 'learnerIds' => ['l1', 'l2', 'l3'], 'lifecycle' => 'active']]];
		$service = $this->service();
		$this->integriq->method('requestJob')->willReturn('job-1');

		$service->execute(plan: self::plan([['learnerId' => 'l2', 'action' => 'retain'], ['learnerId' => 'l3', 'action' => 'outflow']]));

		$created = array_values(array_filter($this->savesOf(schema: 'cohort'), static fn (array $cohort): bool => ($cohort['name'] ?? '') === 'MV2A'));
		self::assertCount(expectedCount: 1, haystack: $created);
		self::assertSame(expected: ['l1', 'l2'], actual: $created[0]['learnerIds']);
		self::assertSame(expected: '2026-2027', actual: $created[0]['academicYear']);
	}//end testARetainedLearnerJoinsTheToYearCohortAndAnOutflowLearnerDoesNot()

	/**
	 * An active mandatory enrolment moves to the new cohort with its due date; finished ones stay.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-year-rollover/spec.md#scenario-compliance-coverage-survives-the-summer
	 */
	public function testAnActiveMandatoryEnrolmentMovesAndAFinishedOneStays(): void {
		$this->rows = [
			'cohort'    => [['id' => 'c1', 'name' => 'MV1A', 'learnerIds' => ['l1'], 'lifecycle' => 'active']],
			'enrolment' => [
				['id' => 'e-active', 'learnerId' => 'l1', 'lifecycle' => 'active', 'mandatory' => true, 'cohortId' => 'c1', 'dueDate' => '2026-10-01'],
				['id' => 'e-done', 'learnerId' => 'l1', 'lifecycle' => 'completed', 'mandatory' => true, 'cohortId' => 'c1', 'dueDate' => '2026-01-01'],
				['id' => 'e-optional', 'learnerId' => 'l1', 'lifecycle' => 'active', 'mandatory' => false, 'cohortId' => 'c1'],
			],
		];
		$service = $this->service();

		$service->execute(plan: self::plan());

		$saved = $this->savesOf(schema: 'enrolment');
		self::assertSame(expected: ['e-active'], actual: array_column($saved, 'id'), message: 'only the active mandatory enrolment moves');
		self::assertSame(expected: '2026-10-01', actual: $saved[0]['dueDate']);
		self::assertNotSame(expected: 'c1', actual: $saved[0]['cohortId']);
	}//end testAnActiveMandatoryEnrolmentMovesAndAFinishedOneStays()

	/**
	 * Non-mandatory enrolments are carried only when the mapping opts in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-year-rollover/spec.md#requirement-incomplete-mandatory-enrolments-must-carry-over
	 */
	public function testNonMandatoryEnrolmentsAreCarriedOnlyOnOptIn(): void {
		$this->rows = [
			'cohort'    => [['id' => 'c1', 'name' => 'MV1A', 'learnerIds' => ['l1'], 'lifecycle' => 'active']],
			'enrolment' => [['id' => 'e-optional', 'learnerId' => 'l1', 'lifecycle' => 'active', 'mandatory' => false, 'cohortId' => 'c1']],
		];
		$plan = self::plan();
		$plan['mappings'][0]['carryNonMandatory'] = true;

		$this->service()->execute(plan: $plan);

		self::assertSame(expected: ['e-optional'], actual: array_column($this->savesOf(schema: 'enrolment'), 'id'));
	}//end testNonMandatoryEnrolmentsAreCarriedOnlyOnOptIn()
}//end class
