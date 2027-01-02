<?php

/**
 * Tests for MigrateDataExchangeToIntegriq: archive always, migrate once when
 * integriq is there, delete nothing.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Repair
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
 * @spec openspec/specs/data-exchange/spec.md#requirement-existing-exchange-rows-are-moved-to-integriq-or-archived
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Repair;

use DateTime;
use OCA\Learniq\Repair\LegacyExchangeTranslator;
use OCA\Learniq\Repair\MigrateDataExchangeToIntegriq;
use OCA\Learniq\Service\IntegriqExchangeClient;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The repair step over an in-memory register and app data folder.
 */
#[CoversClass(\OCA\Learniq\Repair\MigrateDataExchangeToIntegriq::class)]
#[UsesClass(\OCA\Learniq\Repair\LegacyExchangeTranslator::class)]
class MigrateDataExchangeToIntegriqTest extends TestCase {

	/**
	 * Rows per schema slug.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Saved objects.
	 *
	 * @var array<int, array{schema: string, object: array<string, mixed>, uuid: mixed}>
	 */
	private array $saved = [];

	/**
	 * Archive files: name => content.
	 *
	 * @var array<string, string>
	 */
	private array $files = [];

	/**
	 * App config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The integriq client double.
	 *
	 * @var IntegriqExchangeClient&MockObject
	 */
	private $integriq;

	/**
	 * Schemas whose reads throw.
	 *
	 * @var array<int, string>
	 */
	private array $unreadable = [];

	/**
	 * Schemas whose saves throw.
	 *
	 * @var array<int, string>
	 */
	private array $unsavable = [];

	/**
	 * Whether the app data folder cannot be opened.
	 *
	 * @var bool
	 */
	private bool $appDataBroken = false;

	/**
	 * Build the step.
	 *
	 * @param bool $integriqThere Whether integriq is installed.
	 *
	 * @return MigrateDataExchangeToIntegriq The step.
	 */
	private function step(bool $integriqThere, ?\Psr\Log\LoggerInterface $logger = null): MigrateDataExchangeToIntegriq {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = [], ...$rest): array {
				$filters = $config['filters'] ?? [];
				if (in_array((string)($filters['schema'] ?? ''), $this->unreadable, true) === true) {
					throw new \RuntimeException('schema gone');
				}

				$rows = $this->rows[(string)($filters['schema'] ?? '')] ?? [];
				if (isset($filters['dataExchangeJobId']) === true) {
					$rows = array_values(array_filter($rows, static fn (array $row): bool => ($row['dataExchangeJobId'] ?? null) === $filters['dataExchangeJobId']));
				}

				return OrEntityFactory::makeMany(array_slice($rows, (int)($config['offset'] ?? 0), (int)($config['limit'] ?? 200)), (string)($filters['schema'] ?? ''));
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				if (in_array((string)$schema, $this->unsavable, true) === true) {
					throw new \RuntimeException('save refused');
				}

				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->saved[] = ['schema' => (string)$schema, 'object' => $data, 'uuid' => $uuid];
				return OrEntityFactory::make($data, (string)$schema);
			}
		);

		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('fileExists')->willReturnCallback(fn (string $name): bool => isset($this->files[$name]));
		$folder->method('newFile')->willReturnCallback(
			function (string $name, $content = null): ISimpleFile {
				$this->files[$name] = (string)$content;
				return $this->createMock(ISimpleFile::class);
			}
		);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willThrowException(new NotFoundException('data-exchange-archive'));
		$appData->method('newFolder')->willReturn($folder);
		$factory = $this->createMock(IAppDataFactory::class);
		if ($this->appDataBroken === true) {
			$factory->method('get')->willThrowException(new \RuntimeException('disk full'));
		} else {
			$factory->method('get')->willReturn($appData);
		}

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-09-28T09:00:00+00:00'));

		$this->integriq = $this->createMock(IntegriqExchangeClient::class);
		$this->integriq->method('isAvailable')->willReturn($integriqThere);

		return new MigrateDataExchangeToIntegriq($objects, $this->integriq, new LegacyExchangeTranslator(), $factory, $appConfig, $clock, ($logger ?? new NullLogger()));
	}//end step()

	/**
	 * Two jobs, one with a waived rejection, one waiting for a parent, a
	 * seeded and a customised mapping profile, and a flag naming a job.
	 *
	 * @return void
	 */
	private function givenRows(): void {
		$this->rows = [
			'data-exchange-job' => [
				['id' => 'old-1', 'target' => 'bron-rod', 'direction' => 'export', 'lifecycle' => 'succeeded', 'mappingProfileId' => 'dmp-1',
					'scope' => ['schema' => 'learner-profile', 'filters' => []], 'requestedBy' => 'admin', 'tenant_id' => 't1',
					'result' => ['recordsProcessed' => 2, 'recordsAccepted' => 1, 'recordsRejected' => 1], 'connectorRunId' => 'run-9'],
				['id' => 'old-2', 'target' => 'oso', 'direction' => 'export', 'lifecycle' => 'pending-parent-review', 'mappingProfileId' => null,
					'scope' => ['schema' => 'learner-profile', 'filters' => ['learnerId' => 'pupil-1']], 'requestedBy' => 'rollover', 'tenant_id' => 't1'],
			],
			'exchange-rejection' => [
				['id' => 'rej-1', 'dataExchangeJobId' => 'old-1', 'errorCode' => 'BRON-102', 'errorMessage' => 'Sanne Bakker has no birth date',
					'sourceKind' => 'learner-profile', 'learnerProfileId' => 'lp-2', 'status' => 'waived', 'waiveReason' => 'Left the school.', 'rawRecord' => ['bsn' => 'X']],
			],
			'data-mapping-profile' => [
				['id' => 'dmp-1', 'name' => 'BRON/ROD learner export', 'target' => 'bron-rod', 'direction' => 'export', 'fieldMappings' => []],
				['id' => 'dmp-2', 'name' => 'Our HR sync', 'target' => 'hr', 'direction' => 'export',
					'fieldMappings' => [['scholiqField' => 'familyName', 'targetField' => 'achternaam'], ['scholiqField' => 'bsnEncrypted', 'targetField' => 'bsn']]],
			],
			'exchange-error-code' => [['id' => 'code-1', 'code' => 'BRON-101']],
			'attendance-flag' => [['id' => 'flag-1', 'dataExchangeJobId' => 'old-2', 'lifecycle' => 'in-handling']],
		];
	}//end givenRows()

	/**
	 * An output double.
	 *
	 * @return IOutput The output.
	 */
	private function repairOutput(): IOutput {
		return $this->createMock(IOutput::class);
	}//end repairOutput()

	/**
	 * An install with integriq: every job and the custom mapping move, once.
	 *
	 * @return void
	 * @spec   openspec/specs/data-exchange/spec.md#scenario-an-install-with-integriq
	 */
	public function testAnInstallWithIntegriq(): void {
		$this->givenRows();
		$step = $this->step(true);
		$requests = [];
		$this->integriq->method('requestJob')->willReturnCallback(
			static function (...$args) use (&$requests): string {
				$requests[] = $args;
				return 'new-' . count($requests);
			}
		);
		$this->integriq->expects($this->once())->method('requestMapping')->with(
			'learniq-custom-our-hr-sync',
			'learniq: Our HR sync',
			$this->anything(),
			['achternaam' => 'familyName']
		)->willReturn('map-1');

		$step->run($this->repairOutput());

		$this->assertCount(2, $requests);
		[$target, , $ownerRef, $scope, $mapping, $requestedBy, , $history] = $requests[0];
		$this->assertSame('bron-rod', $target);
		$this->assertSame('data-exchange-job/old-1', $ownerRef);
		$this->assertSame('t1', $scope['tenantId']);
		$this->assertSame('learniq-bron-rod-export-learner', $mapping);
		$this->assertSame('admin', $requestedBy);
		$this->assertSame('old-1', $history['legacyId']);
		$this->assertSame('run-9', $history['result']['runId']);
		$this->assertCount(1, $history['rejections']);
		$this->assertSame('lp-2', $history['rejections'][0]['recordId']);
		$this->assertSame('waived', $history['rejections'][0]['status']);
		$this->assertArrayNotHasKey('errorMessage', $history['rejections'][0], 'DUO\'s text quotes names; it stays behind.');
		$this->assertArrayNotHasKey('rawRecord', $history['rejections'][0]);

		$reviews = array_values(array_filter($this->saved, static fn (array $s): bool => $s['schema'] === 'dossier-review'));
		$this->assertSame([['exchangeJobId' => 'new-2', 'target' => 'oso', 'learnerUserId' => 'pupil-1', 'status' => 'pending', 'tenant_id' => 't1']], array_column($reviews, 'object'));

		$flags = array_values(array_filter($this->saved, static fn (array $s): bool => $s['schema'] === 'attendance-flag'));
		$this->assertSame('new-2', $flags[0]['object']['dataExchangeJobId'], 'A flag in flight names its integriq job.');

		$archive = json_decode($this->files['retired-data-exchange.json'], true);
		$this->assertSame(['data-exchange-job' => 2, 'data-mapping-profile' => 2, 'exchange-rejection' => 1, 'exchange-error-code' => 1], $archive['counts']);
		$this->assertNotSame('', $this->config['exchange_migrated_to_integriq'] ?? '');

		// A second run sends nothing.
		$again = count($requests);
		$step->run($this->repairOutput());
		$this->assertCount($again, $requests);
	}//end testAnInstallWithIntegriq()

	/**
	 * An install without integriq: everything archived, nothing dispatched, not marked.
	 *
	 * @return void
	 * @spec   openspec/specs/data-exchange/spec.md#scenario-an-install-without-integriq
	 */
	public function testAnInstallWithoutIntegriq(): void {
		$this->givenRows();
		$step = $this->step(false);
		$this->integriq->expects($this->never())->method('requestJob');

		$step->run($this->repairOutput());

		$this->assertArrayHasKey('retired-data-exchange.json', $this->files);
		$this->assertSame([], $this->saved, 'Nothing is deleted or rewritten.');
		$this->assertArrayNotHasKey('exchange_migrated_to_integriq', $this->config, 'The move waits for integriq.');
	}//end testAnInstallWithoutIntegriq()

	/**
	 * A new install has nothing to move and is marked done.
	 *
	 * @return void
	 */
	public function testANewInstall(): void {
		$step = $this->step(true);
		$this->integriq->expects($this->never())->method('requestJob');

		$step->run($this->repairOutput());

		$this->assertSame([], $this->files);
		$this->assertArrayHasKey('exchange_migrated_to_integriq', $this->config);
	}//end testANewInstall()

	/**
	 * Which mapping profiles move: only named, non-seeded profiles with
	 * rules; each request carries the profile's slug, name, description and
	 * rules; a refused request is logged and not counted.
	 *
	 * @return void
	 */
	public function testWhichMappingProfilesMove(): void {
		$hr = ['name' => 'Our HR sync', 'target' => 'hr', 'fieldMappings' => [['scholiqField' => 'familyName', 'targetField' => 'achternaam']]];
		$warnings = [];
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$step = $this->step(true, $logger);
		$requests = [];
		$this->integriq->method('requestMapping')->willReturnCallback(
			static function (string $slug, string $name, string $description, array $mapping) use (&$requests): string {
				$requests[] = [$slug, $name, $description, $mapping];
				if ($name === 'learniq: Refused') {
					throw new \RuntimeException('integriq said no');
				}

				return 'map';
			}
		);

		$stored = (new \ReflectionMethod(MigrateDataExchangeToIntegriq::class, 'migrateMappings'))->invoke(
			$step,
			[
				['name' => '', 'fieldMappings' => $hr['fieldMappings']],
				['name' => 'BRON/ROD learner export', 'target' => 'bron-rod', 'fieldMappings' => $hr['fieldMappings']],
				['name' => 'No rules', 'target' => 'hr', 'fieldMappings' => []],
				['name' => 'Refused', 'fieldMappings' => $hr['fieldMappings']],
				$hr,
			]
		);

		self::assertSame(1, $stored);
		self::assertSame(
			[
				['learniq-custom-refused', 'learniq: Refused', 'Migrated from learniq DataMappingProfile "Refused" (target ).', ['achternaam' => 'familyName']],
				['learniq-custom-our-hr-sync', 'learniq: Our HR sync', 'Migrated from learniq DataMappingProfile "Our HR sync" (target hr).', ['achternaam' => 'familyName']],
			],
			$requests
		);
		self::assertSame(['[MigrateDataExchangeToIntegriq] mapping "Refused" not moved: integriq said no'], $warnings);
	}//end testWhichMappingProfilesMove()
	/**
	 * The step names itself for the upgrade log.
	 *
	 * @return void
	 */
	public function testName(): void {
		$this->assertSame(
			expected: 'Move learniq\'s data exchange jobs and mappings to integriq, archiving every row first',
			actual: $this->step(integriqThere: true)->getName()
		);
	}//end testName()

	/**
	 * An archive written by an earlier run is never overwritten.
	 *
	 * @return void
	 */
	public function testAnExistingArchiveIsKept(): void {
		$this->givenRows();
		$this->files['retired-data-exchange.json'] = 'earlier';
		$output = $this->createMock(type: IOutput::class);
		$output->expects($this->never())->method('info');

		$this->step(integriqThere: false)->run($output);

		$this->assertSame(expected: ['retired-data-exchange.json' => 'earlier'], actual: $this->files);
	}//end testAnExistingArchiveIsKept()

	/**
	 * Every failure is logged and the rest of the move goes on: an archive that
	 * cannot be written, an unreadable schema, a job integriq refuses, a review
	 * that cannot be opened, a referring row without id and one that cannot be saved.
	 *
	 * @return void
	 */
	public function testFailuresAreLoggedAndTheRestGoesOn(): void {
		$this->givenRows();
		$this->rows['support-request'] = [['dataExchangeJobId' => 'old-2']];
		$this->unreadable = ['exchange-error-code'];
		$this->unsavable = ['dossier-review', 'attendance-flag'];
		$this->appDataBroken = true;

		$logs = [];
		$logger = $this->createMock(type: \Psr\Log\LoggerInterface::class);
		foreach (['warning', 'info'] as $level) {
			$logger->method($level)->willReturnCallback(
				static function (string $message) use (&$logs, $level): void {
					$logs[] = $level . ': ' . $message;
				}
			);
		}

		$step = $this->step(integriqThere: true, logger: $logger);
		$this->integriq->method('requestJob')->willReturnCallback(
			static function (string $target): string {
				if ($target === 'bron-rod') {
					throw new \RuntimeException('integriq said no');
				}

				return 'new-oso';
			}
		);
		$this->integriq->method('requestMapping')->willReturn('map');

		$warnings = [];
		$output = $this->createMock(type: IOutput::class);
		$output->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$step->run($output);

		$this->assertSame(expected: ['Learniq data exchange: could not write the archive (disk full).'], actual: $warnings);
		$this->assertSame(expected: [], actual: $this->files);
		$this->assertSame(
			expected: [],
			actual: $this->saved,
			message: 'Neither the review nor the flag was saved; the id-less row was skipped.'
		);
		$this->assertSame(
			expected: [
				'info: [MigrateDataExchangeToIntegriq] exchange-error-code is not readable, nothing to move: schema gone',
				'warning: [MigrateDataExchangeToIntegriq] job old-1 not moved: integriq said no',
				'warning: [MigrateDataExchangeToIntegriq] no review opened for job new-oso: save refused',
				'warning: [MigrateDataExchangeToIntegriq] attendance-flag rows naming job old-2 not repointed: save refused',
				'info: [MigrateDataExchangeToIntegriq] Learniq data exchange: 1 of 2 job(s) and 1 customised mapping(s) moved to integriq; '
				. 'error codes archived only.',
			],
			actual: $logs
		);
	}//end testFailuresAreLoggedAndTheRestGoesOn()
}//end class
