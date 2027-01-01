<?php

/**
 * Learniq RolloverService unit tests.
 *
 * Covers the default-mapping proposal (leerjaar increment + unparseable block),
 * the side-effect-free preview (counts, blocked state, preview-matches-mappings),
 * and the idempotent execution (cohort creation, archival, enrolment carry-over,
 * per-mapping resume).
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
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

use OCA\Learniq\Exception\RolloverInterruptedException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Service\RolloverExecutionService;
use OCA\Learniq\Service\RolloverService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for RolloverService.
 */
class RolloverServiceTest extends TestCase {
	/**
	 * Build a service with a configurable ObjectService.
	 *
	 * @param ObjectService|null $objectService Optional pre-built object service mock.
	 *
	 * @return RolloverService
	 */
	private function makeService(?ObjectService $objectService = null): RolloverService {
		return new RolloverService(
			$objectService ?? $this->createMock(ObjectService::class)
		);
	}//end makeService()

	/**
	 * Build the execution service (the write half) over the same ObjectService.
	 *
	 * @param ObjectService|null $objectService Optional pre-built object service mock.
	 *
	 * @return RolloverExecutionService
	 */
	private function makeExecutionService(?ObjectService $objectService = null): RolloverExecutionService {
		$objectService ??= $this->createMock(ObjectService::class);

		return new RolloverExecutionService(
			$objectService,
			$this->createMock(IGroupManager::class),
			$this->createMock(LoggerInterface::class),
			new RolloverService($objectService),
			$this->createMock(\OCA\Learniq\Service\IntegriqExchangeClient::class)
		);
	}//end makeExecutionService()

	/**
	 * Default mapping increments the leerjaar and preserves the suffix.
	 *
	 * @return void
	 */
	public function testProposeDefaultMappingIncrementsLeerjaar(): void {
		$svc = $this->makeService();

		$mappings = $svc->proposeDefaultMapping([
			['id' => 'c1', 'name' => '2A', 'programmeId' => 'p1'],
			['id' => 'c2', 'name' => '4-VWO'],
		]);

		$this->assertSame('promote', $mappings[0]['action']);
		$this->assertSame('3A', $mappings[0]['toCohortName']);
		$this->assertSame('p1', $mappings[0]['toProgrammeId']);
		$this->assertSame('promote', $mappings[1]['action']);
		$this->assertSame('5-VWO', $mappings[1]['toCohortName']);
	}//end testProposeDefaultMappingIncrementsLeerjaar()

	/**
	 * An unparseable cohort name yields a null action (blocks preview).
	 *
	 * @return void
	 * @spec   openspec/specs/school-year-rollover/spec.md#scenario-unmappable-cohort-blocks-preview
	 */
	public function testProposeDefaultMappingBlocksUnparseableName(): void {
		$svc = $this->makeService();

		$mappings = $svc->proposeDefaultMapping([['id' => 'c1', 'name' => 'Examenklas']]);

		$this->assertNull($mappings[0]['action']);
		$this->assertNull($mappings[0]['toCohortName']);
	}//end testProposeDefaultMappingBlocksUnparseableName()

	/**
	 * A null mapping action makes the preview blocked.
	 *
	 * @return void
	 */
	public function testPreviewBlockedOnNullAction(): void {
		$svc = $this->makeService();

		$plan = [
			'fromAcademicYear' => '2025/2026',
			'toAcademicYear' => '2026/2027',
			'mappings' => [['fromCohortId' => 'c1', 'action' => null]],
		];

		$report = $svc->preview($plan);
		$this->assertTrue($report['blocked']);
		$this->assertContains('c1', $report['blockingCohorts']);
	}//end testPreviewBlockedOnNullAction()

	/**
	 * Preview counts promote/graduate per member and lists cohorts to create.
	 *
	 * @return void
	 */
	public function testPreviewCountsAndCohortsToCreate(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($this->cohortEntity(['id' => 'c1', 'name' => '2A', 'learnerIds' => ['l1', 'l2', 'l3']]));
		// No enrolments returned (carry count 0).
		$objectService->method('findAll')->willReturn([]);

		$svc = $this->makeService($objectService);

		$plan = [
			'fromAcademicYear' => '2025/2026',
			'toAcademicYear' => '2026/2027',
			'mappings' => [['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => '3A']],
			'learnerOverrides' => [['learnerId' => 'l2', 'action' => 'graduate']],
		];

		$report = $svc->preview($plan);

		$this->assertFalse($report['blocked']);
		$this->assertSame(2, $report['counts']['promote'], 'l1 + l3 promote');
		$this->assertSame(1, $report['counts']['graduate'], 'l2 graduates');
		$this->assertContains('3A', $report['cohortsToCreate']);
		$this->assertContains('scholiq-cohort-2026-2027-3a', $report['ncGroupsToSync']);
	}//end testPreviewCountsAndCohortsToCreate()

	/**
	 * previewMatchesMappings is false when no report is stored, true when it matches.
	 *
	 * @return void
	 * @spec   openspec/specs/school-year-rollover/spec.md#scenario-editing-a-previewed-plan-invalidates-the-preview
	 */
	public function testPreviewMatchesMappings(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($this->cohortEntity(['id' => 'c1', 'name' => '2A', 'learnerIds' => ['l1']]));
		$objectService->method('findAll')->willReturn([]);

		$svc = $this->makeService($objectService);

		$plan = [
			'fromAcademicYear' => '2025/2026',
			'toAcademicYear' => '2026/2027',
			'mappings' => [['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => '3A']],
		];

		$this->assertFalse($svc->previewMatchesMappings($plan), 'no stored report');

		$plan['dryRunReport'] = $svc->preview($plan);
		$this->assertTrue($svc->previewMatchesMappings($plan), 'stored report matches current mappings');

		// Editing the mappings invalidates the stored preview.
		$plan['mappings'][0]['toCohortName'] = '3B';
		// counts unchanged but cohortsToCreate differs.
		$this->assertFalse($svc->previewMatchesMappings($plan), 'edited mappings invalidate preview');
	}//end testPreviewMatchesMappings()

	/**
	 * Execution creates the to-year cohort, archives the from-year cohort, and
	 * records per-mapping progress.
	 *
	 * @return void
	 * @spec   openspec/specs/school-year-rollover/spec.md#scenario-klas-2a-becomes-3a
	 */
	public function testExecuteCreatesCohortArchivesAndRecordsProgress(): void {
		$saved = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($this->cohortEntity(['id' => 'c1', 'name' => '2A', 'learnerIds' => ['l1', 'l2'], 'lifecycle' => 'active']));
		// No existing to-year cohort, no enrolments.
		$objectService->method('findAll')->willReturn([]);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved) {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$saved[] = ['schema' => (string)$schema, 'object' => $object];
				return OrEntityFactory::make($object, (string)$schema, (string)$register);
			}
		);

		$svc = $this->makeExecutionService($objectService);

		$plan = [
			'fromAcademicYear' => '2025/2026',
			'toAcademicYear' => '2026/2027',
			'tenant_id' => 'tenant-a',
			'mappings' => [['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => '3A']],
		];

		$progress = $svc->execute($plan);

		$this->assertSame('done', $progress['c1']);

		$schemasWritten = array_column($saved, 'schema');
		$this->assertContains('cohort', $schemasWritten, 'to-year cohort created + from-year archived');

		// The from-year cohort archival must be present.
		$archived = array_filter($saved, static fn ($s): bool => $s['schema'] === 'cohort' && ($s['object']['lifecycle'] ?? '') === 'archived');
		$this->assertNotEmpty($archived, 'from-year cohort archived');
	}//end testExecuteCreatesCohortArchivesAndRecordsProgress()

	/**
	 * Moving a group up raises its year of the programme and keeps the programme.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-the-rollover-moves-a-group-into-its-second-year
	 */
	public function testExecuteRaisesTheProgrammeYear(): void {
		$saved = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn(
			$this->cohortEntity(['id' => 'c1', 'name' => 'MV1A', 'programmeId' => 'p-mv', 'programmeYear' => 1, 'learnerIds' => ['l1'], 'lifecycle' => 'active'])
		);
		$objectService->method('findAll')->willReturn([]);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved) {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$saved[] = $object;
				return OrEntityFactory::make($object, (string)$schema, (string)$register);
			}
		);

		$this->makeExecutionService($objectService)->execute(
			[
				'toAcademicYear' => '2026-2027',
				'tenant_id' => 'tenant-a',
				'mappings' => [['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => 'MV2A']],
			]
		);

		$created = array_values(array_filter($saved, static fn (array $o): bool => ($o['name'] ?? '') === 'MV2A'));
		$this->assertSame(2, $created[0]['programmeYear']);
		$this->assertSame('p-mv', $created[0]['programmeId']);
	}//end testExecuteRaisesTheProgrammeYear()

	/**
	 * A group without a known year, or moving to another programme, gets no year.
	 *
	 * @return void
	 */
	public function testNextProgrammeYearNeedsTheSameProgramme(): void {
		$svc = $this->makeExecutionService();

		$this->assertSame(3, $svc->nextProgrammeYear(fromCohort: ['programmeId' => 'p', 'programmeYear' => 2], mapping: []));
		$this->assertNull($svc->nextProgrammeYear(fromCohort: ['programmeId' => 'p'], mapping: []));
		$this->assertNull($svc->nextProgrammeYear(fromCohort: ['programmeId' => 'p', 'programmeYear' => 2], mapping: ['toProgrammeId' => 'q']));
		$this->assertSame(3, $svc->nextProgrammeYear(fromCohort: ['programmeId' => 'p', 'programmeYear' => 2], mapping: ['toProgrammeId' => 'p']));
		$this->assertSame(5, $svc->nextProgrammeYear(fromCohort: ['programmeId' => 'p', 'programmeYear' => '4'], mapping: ['toProgrammeId' => '']));
		$this->assertSame(0, $svc->nextProgrammeYear(fromCohort: ['programmeYear' => -1], mapping: []));
		$this->assertNull($svc->nextProgrammeYear(fromCohort: ['programmeId' => 'p', 'programmeYear' => '4a'], mapping: []));
		$this->assertNull($svc->nextProgrammeYear(fromCohort: ['programmeId' => 'p', 'programmeYear' => 2.0], mapping: []));
		$this->assertNull($svc->nextProgrammeYear(fromCohort: ['programmeYear' => 2], mapping: ['toProgrammeId' => 'p']));
	}//end testNextProgrammeYearNeedsTheSameProgramme()

	/**
	 * A mapping already marked done is skipped on re-run (idempotency).
	 *
	 * @return void
	 */
	public function testExecuteSkipsCompletedMappings(): void {
		$objectService = $this->createMock(ObjectService::class);
		// find/saveObject must never be called for an already-done mapping.
		$objectService->expects($this->never())->method('find');
		$objectService->expects($this->never())->method('saveObject');

		$svc = $this->makeExecutionService($objectService);

		$plan = [
			'fromAcademicYear' => '2025/2026',
			'toAcademicYear' => '2026/2027',
			'tenant_id' => 'tenant-a',
			'mappings' => [['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => '3A']],
			'perMappingProgress' => ['c1' => 'done'],
		];

		$progress = $svc->execute($plan);
		$this->assertSame('done', $progress['c1']);
	}//end testExecuteSkipsCompletedMappings()

	/**
	 * A from-cohort that no longer exists is skipped without writes, and the next mapping still runs.
	 *
	 * OpenRegister's find() throws DoesNotExistException for a missing object.
	 *
	 * @return void
	 */
	public function testExecuteSkipsAMissingFromCohort(): void {
		$saved         = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id): ObjectEntity {
				if ($id !== 'c1') {
					throw new DoesNotExistException('Object not found');
				}

				return $this->cohortEntity(['id' => 'c1', 'name' => '2A', 'learnerIds' => ['l1'], 'lifecycle' => 'active']);
			}
		);
		$objectService->method('findAll')->willReturn([]);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved) {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$saved[] = $object;
				return OrEntityFactory::make($object, (string)$schema, (string)$register);
			}
		);

		$progress = $this->makeExecutionService($objectService)->execute(
			[
				'toAcademicYear' => '2026/2027',
				'tenant_id'      => 'tenant-a',
				'mappings'       => [
					['fromCohortId' => 'c-gone', 'action' => 'promote', 'toCohortName' => '9Z'],
					['fromCohortId' => 'c-gone-too', 'action' => 'dissolve'],
					['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => '3A'],
				],
			]
		);

		$this->assertSame(['c1' => 'done'], $progress);
		$this->assertSame(
			[['3A', null], ['2A', 'archived']],
			array_map(static fn (array $o): array => [$o['name'] ?? null, $o['lifecycle'] ?? null], $saved),
			'only the existing mapping writes'
		);
	}//end testExecuteSkipsAMissingFromCohort()

	/**
	 * A save that fails mid-plan keeps the progress of the mappings finished before it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-year-rollover/spec.md#scenario-resume-after-mid-run-failure
	 */
	public function testAFailureMidPlanKeepsTheProgressSoFar(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			fn (int|string $id): ObjectEntity => $this->cohortEntity(['id' => (string)$id, 'name' => 'G-' . $id, 'learnerIds' => [], 'lifecycle' => 'active'])
		);
		$objectService->method('findAll')->willReturn([]);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				if (($object['id'] ?? '') === 'c3') {
					throw new RuntimeException('database gone');
				}

				return OrEntityFactory::make($object, (string)$schema, (string)$register);
			}
		);

		$plan = [
			'toAcademicYear'     => '2026/2027',
			'tenant_id'          => 'tenant-a',
			'mappings'           => [
				['fromCohortId' => 'c0', 'action' => 'dissolve'],
				['fromCohortId' => 'c1', 'action' => 'dissolve'],
				['fromCohortId' => 'c2', 'action' => 'dissolve'],
				['fromCohortId' => 'c3', 'action' => 'dissolve'],
				['fromCohortId' => 'c4', 'action' => 'dissolve'],
			],
			'perMappingProgress' => ['c0' => 'done'],
		];

		try {
			$this->makeExecutionService($objectService)->execute($plan);
			$this->fail('no failure');
		} catch (RolloverInterruptedException $e) {
			$this->assertSame(['c0' => 'done', 'c1' => 'done', 'c2' => 'done'], $e->getProgress());
			$this->assertSame('database gone', $e->getMessage());
			$this->assertInstanceOf(RuntimeException::class, $e->getPrevious());
		}
	}//end testAFailureMidPlanKeepsTheProgressSoFar()

	/**
	 * The preview reads a missing from-cohort as empty instead of failing.
	 *
	 * @return void
	 */
	public function testPreviewReadsAMissingFromCohortAsEmpty(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willThrowException(new DoesNotExistException('Object not found'));
		$objectService->method('findAll')->willReturn([]);

		$this->assertSame([], $this->makeService($objectService)->loadCohort(cohortId: 'c-gone'));
		$report = $this->makeService($objectService)->preview(
			['toAcademicYear' => '2026/2027', 'mappings' => [['fromCohortId' => 'c-gone', 'action' => 'graduate']]]
		);
		$this->assertSame(0, $report['counts']['graduate']);
	}//end testPreviewReadsAMissingFromCohortAsEmpty()

	/**
	 * Any other read failure is not read as a missing cohort: it stops the run and the preview.
	 *
	 * @return void
	 */
	public function testAReadFailureOtherThanAMissingCohortPropagates(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willThrowException(new RuntimeException('database gone'));
		$objectService->method('findAll')->willReturn([]);
		$objectService->expects($this->never())->method('saveObject');

		try {
			$this->makeService($objectService)->loadCohort(cohortId: 'c1');
			$this->fail('loadCohort swallowed the failure');
		} catch (RuntimeException $e) {
			$this->assertSame('database gone', $e->getMessage());
		}

		$this->expectException(RuntimeException::class);
		$this->makeExecutionService($objectService)->execute(
			['toAcademicYear' => '2026/2027', 'mappings' => [['fromCohortId' => 'c1', 'action' => 'dissolve']]]
		);
	}//end testAReadFailureOtherThanAMissingCohortPropagates()

	/**
	 * groupName produces a stable, slugified identifier.
	 *
	 * @return void
	 */
	public function testGroupNameIsDeterministic(): void {
		$svc = $this->makeService();
		$this->assertSame('scholiq-cohort-2026-2027-3a', $svc->groupName('2026/2027', '3A'));
		$this->assertSame(
			$svc->groupName('2026/2027', '3A'),
			$svc->groupName('2026/2027', '3A'),
			'deterministic across calls'
		);
	}//end testGroupNameIsDeterministic()

	/**
	 * A dissolving cohort counts once; an empty cohort id or a null read is an empty cohort.
	 *
	 * @return void
	 */
	public function testPreviewCountsDissolveAndReadsEmptyOrNullCohortsAsEmpty(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn(null);
		$objectService->method('findAll')->willReturn([]);
		$svc = $this->makeService($objectService);

		$this->assertSame([], $svc->loadCohort(cohortId: ''));
		$this->assertSame([], $svc->loadCohort(cohortId: 'c-null'));

		$report = $svc->preview(
			['toAcademicYear' => '2026/2027', 'mappings' => [['fromCohortId' => 'c1', 'action' => 'dissolve'], ['fromCohortId' => 'c2', 'action' => 'dissolve']]]
		);
		$this->assertSame(2, $report['counts']['dissolve']);
		$this->assertSame(0, $report['counts']['promote']);
		$this->assertSame([], $report['cohortsToCreate']);
	}//end testPreviewCountsDissolveAndReadsEmptyOrNullCohortsAsEmpty()

	/**
	 * Carryable enrolments: only promoting or retained learners, never terminal ones,
	 * mandatory ones always and non-mandatory ones only when the mapping carries them.
	 *
	 * @return void
	 */
	public function testPreviewCountsCarryableEnrolments(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($this->cohortEntity(['id' => 'c1', 'name' => '2A', 'learnerIds' => ['l1', 'l2', 'l3']]));
		$asked = [];
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use (&$asked): array {
				$asked[] = $config['filters']['learnerId'];
				return [
					['id' => 'e1', 'mandatory' => true, 'lifecycle' => 'active'],
					['id' => 'e2', 'mandatory' => false, 'lifecycle' => 'active'],
					OrEntityFactory::make(['id' => 'e3', 'mandatory' => true, 'lifecycle' => 'completed'], 'enrolment'),
				];
			}
		);
		$svc  = $this->makeService($objectService);
		$plan = [
			'toAcademicYear' => '2026/2027',
			'mappings' => [['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => '3A']],
			'learnerOverrides' => [['learnerId' => 'l2', 'action' => 'retain'], ['learnerId' => 'l3', 'action' => 'outflow']],
		];

		$report = $svc->preview($plan);
		$this->assertSame(2, $report['enrolmentsToCarry'], 'one mandatory, non-terminal enrolment for l1 and l2');
		$this->assertSame(['l1', 'l2'], $asked, 'the outflowing learner is not read');

		$plan['mappings'][0]['carryNonMandatory'] = true;
		$this->assertSame(4, $svc->preview($plan)['enrolmentsToCarry'], 'non-mandatory enrolments carry too');
	}//end testPreviewCountsCarryableEnrolments()

	/**
	 * A preview of 28 learners with 2 retain overrides counts 26 promotions, 2
	 * retentions and 1 new cohort, and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-year-rollover/spec.md#scenario-dry-run-changes-nothing
	 */
	public function testADryRunReportsTheCountsAndChangesNothing(): void {
		$learners = array_map(static fn (int $n): string => 'l' . $n, range(1, 28));
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($this->cohortEntity(['id' => 'c1', 'name' => '2A', 'learnerIds' => $learners]));
		$objectService->method('findAll')->willReturn([]);
		$objectService->expects($this->never())->method('saveObject');
		$objectService->expects($this->never())->method('deleteObject');

		$report = $this->makeService($objectService)->preview(
			[
				'fromAcademicYear' => '2025/2026',
				'toAcademicYear' => '2026/2027',
				'mappings' => [['fromCohortId' => 'c1', 'action' => 'promote', 'toCohortName' => '3A']],
				'learnerOverrides' => [['learnerId' => 'l5', 'action' => 'retain'], ['learnerId' => 'l9', 'action' => 'retain']],
			]
		);

		$this->assertFalse($report['blocked']);
		$this->assertSame(26, $report['counts']['promote']);
		$this->assertSame(2, $report['counts']['retain']);
		$this->assertSame(['3A'], $report['cohortsToCreate']);
		$this->assertSame(0, $report['enrolmentsToCarry']);
	}//end testADryRunReportsTheCountsAndChangesNothing()

	/**
	 * Build the cohort ObjectEntity that ObjectService::find() returns.
	 *
	 * `find()` is declared `: ?ObjectEntity`, so an anonymous jsonSerialize()
	 * carrier is not an acceptable stand-in — the mock rejects it with an
	 * IncompatibleReturnValueException.
	 *
	 * @param array<string,mixed> $data The cohort data.
	 *
	 * @return ObjectEntity
	 */
	private function cohortEntity(array $data): ObjectEntity {
		return OrEntityFactory::make($data, 'cohort');
	}//end cohortEntity()
}//end class
