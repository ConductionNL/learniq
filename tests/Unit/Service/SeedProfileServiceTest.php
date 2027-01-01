<?php

/**
 * Learniq SeedProfileService unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Portal\ExamplePortalProvisioner;
use OCA\Learniq\Service\ExampleSetFileList;
use OCA\Learniq\Service\ExampleSetFiles;
use OCA\Learniq\Service\ExampleSetPreparation;
use OCA\Learniq\Service\ExampleSetSources;
use OCA\Learniq\Service\DemoDataService;
use OCA\Learniq\Service\LoadedExampleSets;
use OCA\Learniq\Service\ExampleSetDates;
use OCA\Learniq\Service\ExampleSetOrganisation;
use OCA\Learniq\Service\SeedProfileService;
use OCA\Learniq\Service\SharedCodeFilter;
use OCA\Learniq\Tests\Support\DelegatingDouble;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Listing, loading and naming the uuids of the example sets.
 */
class SeedProfileServiceTest extends TestCase {
	use DelegatingDouble;

	/**
	 * A throwaway app directory.
	 *
	 * @var string
	 */
	private string $appPath;

	/**
	 * The app manager double.
	 *
	 * @var IAppManager
	 */
	private IAppManager $appManager;

	/**
	 * Build a temp app with an empty profiles directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appPath = sys_get_temp_dir() . '/lq-profiles-' . uniqid();
		mkdir($this->appPath . '/lib/Settings/profiles', 0777, true);

		$this->appManager = $this->createMock(IAppManager::class);
		$this->appManager->method('getAppPath')->willReturn($this->appPath);
		$this->appManager->method('getAppVersion')->willReturn('1.2.3');
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
	}//end setUp()

	/**
	 * Remove the temp app.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach (glob($this->appPath . '/lib/Settings/profiles/*') ?: [] as $file) {
			unlink($file);
		}

		@rmdir($this->appPath . '/lib/Settings/profiles');
		@rmdir($this->appPath . '/lib/Settings');
		@rmdir($this->appPath . '/lib');
		@rmdir($this->appPath);
	}//end tearDown()

	/**
	 * Write a descriptor into the temp profiles directory.
	 *
	 * @param string $file  File name.
	 * @param string $id    Profile id.
	 * @param int    $order Wizard order.
	 *
	 * @return void
	 */
	private function writeProfile(string $file, string $id, int $order): void {
		$fixture = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/profiles/po.json'), true);
		$fixture['x-openregister']['profile']['id']      = $id;
		$fixture['x-openregister']['profile']['segment'] = $id;
		$fixture['x-openregister']['profile']['order']   = $order;
		$fixture['x-openregister']['profile']['label']   = 'Set ' . $id;
		file_put_contents($this->appPath . '/lib/Settings/profiles/' . $file, json_encode($fixture));
	}//end writeProfile()

	/**
	 * Build the service.
	 *
	 * @param ContainerInterface|null $container The container double.
	 * @param LoggerInterface|null    $logger    The logger double.
	 * @param bool                    $generated Whether the generated set ships.
	 * @param LoadedExampleSets|null  $loaded    The loaded-set list, when a test reads it.
	 * @param ExamplePortalProvisioner|null $portals The portal provisioner, when a test asserts on it.
	 * @param ExampleSetDates|null          $dates   The date offsets, when a test asserts on them.
	 * @param ExampleSetOrganisation|null   $organisation The organisation step, when a test runs it for real.
	 * @param ExampleSetFiles|null          $files        The file step, when a test asserts on it.
	 *
	 * @return SeedProfileService
	 */
	private function service(
		?ContainerInterface $container = null,
		?LoggerInterface $logger = null,
		bool $generated = true,
		?LoadedExampleSets $loaded = null,
		?ExamplePortalProvisioner $portals = null,
		?ExampleSetDates $dates = null,
		?ExampleSetOrganisation $organisation = null,
		?ExampleSetFiles $files = null
	): SeedProfileService {
		$demo = $this->createMock(DemoDataService::class);
		$demo->method('isAvailable')->willReturn($generated);
		$choices = [['id' => 'none', 'label' => 'None', 'description' => '', 'objectCount' => 0, 'icon' => 'CloseCircleOutline']];
		if ($generated === true) {
			$choices[] = ['id' => 'demo', 'label' => 'Every schema, generated values', 'description' => 'x', 'objectCount' => 405, 'icon' => 'DatabaseOutline'];
		}

		$demo->method('listChoices')->willReturn($choices);
		$demo->method('install')->willReturn(['objects' => 405, 'registers' => 0, 'schemas' => 0]);

		return new SeedProfileService(
			sources: new ExampleSetSources(
				appManager: $this->appManager,
				demoData: $demo,
				loadedSets: ($loaded ?? $this->createMock(type: LoadedExampleSets::class)),
				files: ($files ?? $this->createMock(type: ExampleSetFiles::class))
			),
			preparation: new ExampleSetPreparation(
				sharedCodes: $this->passThroughFilter(),
				dates: ($dates ?? $this->passThroughDates()),
				organisation: ($organisation ?? $this->quietOrganisation()),
				examplePortals: ($portals ?? $this->createMock(ExamplePortalProvisioner::class))
			),
			container: ($container ?? $this->createMock(ContainerInterface::class)),
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end service()

	/**
	 * An organisation step that resolves one organisation and writes nothing.
	 *
	 * @return ExampleSetOrganisation
	 */
	/**
	 * The organisation step over the seeding OpenRegister's organisation service, object service and mapper.
	 *
	 * @param ContainerInterface $container The seeding OpenRegister.
	 *
	 * @return ExampleSetOrganisation
	 */
	private function organisationOver(ContainerInterface $container): ExampleSetOrganisation {
		return new ExampleSetOrganisation(
			$this->organisationServiceOver($container->get('OCA\OpenRegister\Service\OrganisationService')),
			$this->delegatingMock(ObjectService::class, [$container->get('OCA\OpenRegister\Service\ObjectService'), ['find']]),
			$this->delegatingMock(MagicMapper::class, [$container->get('OCA\OpenRegister\Db\MagicMapper'), ['update']]),
			$this->createMock(LoggerInterface::class)
		);
	}//end organisationOver()

	/**
	 * An organisation step that resolves one organisation and writes nothing.
	 *
	 * @return ExampleSetOrganisation
	 */
	private function quietOrganisation(): ExampleSetOrganisation {
		$organisation = $this->createMock(ExampleSetOrganisation::class);
		$organisation->method('resolve')->willReturn('00000000-0000-4000-8000-0000000000aa');
		$organisation->method('stamp')->willReturn(['given' => 0, 'kept' => 0, 'missing' => 0]);
		return $organisation;
	}//end quietOrganisation()

	/**
	 * Date offsets that leave every descriptor as it is (offset 0, never loaded).
	 *
	 * @return ExampleSetDates
	 */
	private function passThroughDates(): ExampleSetDates {
		$dates = $this->createMock(ExampleSetDates::class);
		$dates->method('prepare')->willReturnCallback(static fn (string $setId, array $data): array => ['data' => $data, 'offset' => 0, 'previous' => null]);
		return $dates;
	}//end passThroughDates()

	/**
	 * A shared-code filter that leaves every descriptor as it is.
	 *
	 * @return SharedCodeFilter
	 */
	private function passThroughFilter(): SharedCodeFilter {
		$filter = $this->createMock(SharedCodeFilter::class);
		$filter->method('withoutCodesHeldElsewhere')->willReturnArgument(0);
		return $filter;
	}//end passThroughFilter()

	/**
	 * `none` first, the sets by their order (not their file names), then
	 * the generated set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-two-sets-on-disk
	 */
	public function testChoicesListNoneThenTheSetsByOrderThenTheGeneratedSet(): void {
		$this->writeProfile('a-vo.json', 'vo', 2);
		$this->writeProfile('b-po.json', 'po', 1);

		$choices = $this->service()->listChoices();

		self::assertSame(['none', 'po', 'vo', 'demo'], array_column($choices, 'id'));
		self::assertSame(3, $choices[1]['objectCount']);
		self::assertArrayNotHasKey('order', $choices[1]);
	}//end testChoicesListNoneThenTheSetsByOrderThenTheGeneratedSet()

	/**
	 * The shipped Company set is offered with the number of objects its file holds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-set-is-offered-with-its-true-size
	 */
	public function testTheShippedCompanySetIsOfferedWithItsTrueSize(): void {
		$shipped = __DIR__ . '/../../../lib/Settings/profiles/corporate.json';
		copy($shipped, $this->appPath . '/lib/Settings/profiles/corporate.json');
		$data  = json_decode((string)file_get_contents($shipped), true);
		$count = 0;
		foreach ($data['x-openregister']['seedData']['objects'] as $forSchema) {
			$count += count($forSchema);
		}

		$choices = array_column($this->service()->listChoices(), null, 'id');

		self::assertGreaterThan(0, $count);
		self::assertSame($count, $choices['corporate']['objectCount']);
	}//end testTheShippedCompanySetIsOfferedWithItsTrueSize()

	/**
	 * A malformed file is skipped and logged; the others stay reachable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-broken-file-does-not-hide-the-others
	 */
	public function testABrokenFileIsSkippedAndLogged(): void {
		$this->writeProfile('po.json', 'po', 1);
		file_put_contents($this->appPath . '/lib/Settings/profiles/vo.json', 'not json');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::atLeastOnce())->method('warning');

		$ids = array_column($this->service(logger: $logger)->listChoices(), 'id');

		self::assertSame(['none', 'po', 'demo'], $ids);
	}//end testABrokenFileIsSkippedAndLogged()

	/**
	 * Each set's card: its own fields with their defaults, in wizard order,
	 * without its order and segment; every file that is not a set is skipped
	 * with the warning that names why; the generated set comes last.
	 *
	 * @return void
	 */
	public function testEveryCardAndEverySkippedFile(): void {
		$dir = $this->appPath . '/lib/Settings/profiles/';
		file_put_contents($dir . 'a.json', json_encode(['x-openregister' => ['type' => 'profile', 'profile' => ['id' => 'bare']]]));
		file_put_contents($dir . 'b.json', json_encode(['x-openregister' => ['type' => 'profile', 'profile' => ['id' => 'full', 'segment' => 'vo', 'label' => 'Vol', 'description' => 'D', 'order' => 1, 'objectCount' => '7', 'icon' => 'School']]]));
		file_put_contents($dir . 'c.json', json_encode(['x-openregister' => ['type' => 'register', 'profile' => ['id' => 'x']]]));
		file_put_contents($dir . 'd.json', json_encode(['x-openregister' => ['type' => 'profile', 'profile' => 'x']]));
		file_put_contents($dir . 'e.json', json_encode(['x-openregister' => ['type' => 'profile', 'profile' => ['id' => 5]]]));
		file_put_contents($dir . 'f.json', 'not json');
		$warnings = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$profiles = $this->service(logger: $logger)->listProfiles();

		self::assertSame(
			[
				['id' => 'full', 'label' => 'Vol', 'description' => 'D', 'objectCount' => 7, 'icon' => 'School'],
				['id' => 'bare', 'label' => 'bare', 'description' => '', 'objectCount' => 0, 'icon' => ''],
				['id' => 'demo', 'label' => 'Every schema, generated values', 'description' => 'x', 'objectCount' => 405, 'icon' => 'DatabaseOutline'],
			],
			$profiles
		);
		self::assertSame(
			[
				'[SeedProfileService] example set declares no profile block: c.json',
				'[SeedProfileService] example set declares no profile block: d.json',
				'[SeedProfileService] example set declares no profile block: e.json',
				'[SeedProfileService] unreadable or malformed example set: f.json',
			],
			$warnings
		);
		self::assertSame(['full', 'bare'], array_column($this->service(generated: false)->listProfiles(), 'id'));
	}//end testEveryCardAndEverySkippedFile()

	/**
	 * Only ids a file declares are known; a path never is.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-path-in-the-answer-is-refused
	 */
	public function testOnlyDeclaredIdsAreKnown(): void {
		$this->writeProfile('po.json', 'po', 1);
		$service = $this->service();

		self::assertTrue($service->isKnown('po'));
		self::assertTrue($service->isKnown('demo'));
		self::assertFalse($service->isKnown('none'));
		self::assertFalse($service->isKnown('../../config/config'));
		self::assertFalse($service->isKnown('vo'));
		self::assertFalse($this->service(generated: false)->isKnown('demo'));
	}//end testOnlyDeclaredIdsAreKnown()

	/**
	 * Loading hands the file to OpenRegister under its own config id and
	 * reports the number of objects the file carries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-loading-the-primary-school-set
	 */
	public function testInstallImportsTheDescriptorUnderItsOwnConfigId(): void {
		$this->writeProfile('po.json', 'po', 1);
		$importer = new class {
			/**
			 * Arguments of the last import.
			 *
			 * @var array<string, mixed>
			 */
			public array $call = [];

			/**
			 * Record the import.
			 *
			 * @param string               $appId   Config id.
			 * @param array<string, mixed> $data    Descriptor.
			 * @param string               $version App version.
			 * @param bool                 $force   Force flag.
			 *
			 * @return array<string, mixed>
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): array {
				$this->call = compact('appId', 'data', 'version', 'force');
				return [];
			}//end importFromApp()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ConfigurationService')->willReturn($importer);

		$portalAnswer = ['status' => 'created', 'slug' => 'wilgenboom', 'theme' => 'example-basisschool'];
		$portals = $this->getMockBuilder(ExamplePortalProvisioner::class)
			->disableOriginalConstructor()
			->onlyMethods(['provision'])
			->getMock();
		$portals->expects(self::once())->method('provision')->with('po')->willReturn($portalAnswer);

		$result = $this->service(container: $container, portals: $portals)->install('po');

		self::assertSame(
			expected: ['objects' => 3, 'skipped' => 0, 'profile' => 'po', 'portal' => $portalAnswer, 'files' => []],
			actual: $result
		);
		self::assertSame('learniq.profile.po', $importer->call['appId']);
		self::assertSame('profile', $importer->call['data']['x-openregister']['type']);
		self::assertTrue($importer->call['force']);
	}//end testInstallImportsTheDescriptorUnderItsOwnConfigId()

	/**
	 * The files a descriptor declares go to the file step after the import,
	 * and the import itself never reads them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-load-attaches-the-report-pdfs-and-the-school-guide
	 */
	public function testTheDeclaredFilesAreAttachedAfterTheImportAndNotImported(): void {
		$fixture = json_decode(json: (string)file_get_contents(filename: __DIR__ . '/../../fixtures/profiles/po.json'), associative: true);
		$declared = [[
			'uuid' => 'ee010013-0000-4000-8000-000000000147',
			'schema' => 'report-card',
			'fileName' => 'Rapport 1, februari 2026.pdf',
			'title' => 'Rapport 1',
			'lines' => ['Rekenen: 7,9'],
		]];
		$fixture[ExampleSetFileList::KEY] = $declared;
		file_put_contents(filename: $this->appPath . '/lib/Settings/profiles/po.json', data: json_encode(value: $fixture));

		$importer = new class {
			/**
			 * The descriptor the import was given.
			 *
			 * @var array<string, mixed>
			 */
			public array $data = [];

			/**
			 * Record the import.
			 *
			 * @param string               $appId   Config id.
			 * @param array<string, mixed> $data    Descriptor.
			 * @param string               $version App version.
			 * @param bool                 $force   Force flag.
			 *
			 * @return array<string, mixed>
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): array {
				$this->data = $data;
				return [];
			}//end importFromApp()
		};
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturn($importer);

		$counts = ['added' => 1, 'kept' => 0, 'missing' => 0, 'failed' => 0];
		$files  = $this->createMock(type: ExampleSetFiles::class);
		$files->expects(self::once())->method('attach')->with($declared)->willReturn($counts);

		$result = $this->service(container: $container, files: $files)->install('po');

		self::assertArrayNotHasKey(key: ExampleSetFileList::KEY, array: $importer->data);
		self::assertSame(expected: $counts, actual: $result['files']);
	}//end testTheDeclaredFilesAreAttachedAfterTheImportAndNotImported()

	/**
	 * The generated set is imported by DemoDataService; an unknown set and a
	 * missing OpenRegister throw with a reason.
	 *
	 * @return void
	 */
	public function testInstallDelegatesTheGeneratedSetAndRefusesTheRest(): void {
		$portals = $this->getMockBuilder(ExamplePortalProvisioner::class)
			->disableOriginalConstructor()
			->onlyMethods(['provision'])
			->getMock();
		$portals->expects(self::never())->method('provision');
		self::assertSame(['objects' => 405, 'skipped' => 0, 'profile' => 'demo'], $this->service(portals: $portals)->install('demo'));

		try {
			$this->service()->install('vo');
			self::fail('an unknown set must throw');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('"vo"', $e->getMessage());
		}

		$this->writeProfile('po.json', 'po', 1);
		$noOr = $this->createMock(IAppManager::class);
		$noOr->method('getAppPath')->willReturn($this->appPath);
		$noOr->method('getInstalledApps')->willReturn([]);
		$service = new SeedProfileService(
			sources: new ExampleSetSources(
				appManager: $noOr,
				demoData: $this->createMock(DemoDataService::class),
				loadedSets: $this->createMock(type: LoadedExampleSets::class),
				files: $this->createMock(type: \OCA\Learniq\Service\ExampleSetFiles::class)
			),
			preparation: new ExampleSetPreparation(
				sharedCodes: $this->passThroughFilter(),
				dates: $this->passThroughDates(),
				organisation: $this->quietOrganisation(),
				examplePortals: $this->createMock(ExamplePortalProvisioner::class)
			),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->expectExceptionMessage('OpenRegister');
		$service->install('po');
	}//end testInstallDelegatesTheGeneratedSetAndRefusesTheRest()

	/**
	 * A remover double: records the app id and answers like OpenRegister's
	 * ConfigurationService::softDeleteAppImports().
	 *
	 * @param array<string, mixed> $summary The summary it answers with.
	 *
	 * @return object
	 */
	private static function remover(array $summary): object {
		return new class($summary) {
			/**
			 * App ids it was asked to remove.
			 *
			 * @var array<int, string>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $summary The summary to answer with.
			 */
			public function __construct(private readonly array $summary) {
			}//end __construct()

			/**
			 * Record the call and answer.
			 *
			 * @param string $appId The app id.
			 *
			 * @return array<string, mixed>
			 */
			public function softDeleteAppImports(string $appId): array {
				$this->calls[] = $appId;
				return $this->summary;
			}//end softDeleteAppImports()
		};
	}//end remover()

	/**
	 * Removing a set hands OpenRegister the set's own import app id and reports
	 * what it soft-deleted, per job.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-removing-the-company-set
	 */
	public function testRemoveSoftDeletesTheSetsRecordedImports(): void {
		$this->writeProfile('po.json', 'po', 1);
		$remover   = self::remover(
			[
				'appId'       => 'learniq.profile.po',
				'jobs'        => [['importJobId' => 'job-1', 'softDeleted' => ['a', 'b', 'c'], 'errors' => []]],
				'softDeleted' => 3,
				'errors'      => [],
			]
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ConfigurationService')->willReturn($remover);

		$result = $this->service(container: $container)->remove('po');

		self::assertSame(['learniq.profile.po'], $remover->calls);
		self::assertTrue($result['supported']);
		self::assertSame(['job-1'], $result['jobs']);
		self::assertSame(3, $result['softDeleted']);
		self::assertSame(0, $result['errors']);
		self::assertSame([], $result['failedJobs']);
	}//end testRemoveSoftDeletesTheSetsRecordedImports()

	/**
	 * Errors are counted and the jobs they belong to are named, so the admin
	 * can finish them with occ.
	 *
	 * @return void
	 */
	public function testRemoveNamesTheJobsThatDidNotFinish(): void {
		$this->writeProfile('po.json', 'po', 1);
		$remover   = self::remover(
			[
				'jobs'        => [
					['importJobId' => 'job-1', 'softDeleted' => ['a'], 'errors' => []],
					['importJobId' => 'job-2', 'softDeleted' => [], 'errors' => [['uuid' => 'b', 'error' => 'locked']]],
				],
				'softDeleted' => 1,
				'errors'      => [['importJobId' => 'job-2', 'uuid' => 'b', 'error' => 'locked']],
			]
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($remover);

		$result = $this->service(container: $container)->remove('po');

		self::assertSame(1, $result['errors']);
		self::assertSame(['job-2'], $result['failedJobs']);
	}//end testRemoveNamesTheJobsThatDidNotFinish()

	/**
	 * The generated set is recorded under learniq.demo, DemoDataService's own
	 * import id.
	 *
	 * @return void
	 */
	public function testTheGeneratedSetIsRemovedUnderItsOwnImportId(): void {
		$remover   = self::remover(['jobs' => [], 'softDeleted' => 0, 'errors' => []]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($remover);

		$this->service(container: $container)->remove('demo');

		self::assertSame(['learniq.demo'], $remover->calls);
		self::assertSame(DemoDataService::CONFIG_APP_ID, $this->service()->importAppId('demo'));
		self::assertSame('learniq.profile.corporate', $this->service()->importAppId('corporate'));
	}//end testTheGeneratedSetIsRemovedUnderItsOwnImportId()

	/**
	 * An OpenRegister from before import jobs has no softDeleteAppImports():
	 * the answer says so and nothing is called; an unknown set throws.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-an-openregister-without-the-method
	 */
	public function testRemoveIsDuckTypedAndRefusesAnUnknownSet(): void {
		$this->writeProfile('po.json', 'po', 1);
		$older     = new class {
			/**
			 * The import an older ConfigurationService still has.
			 *
			 * @return array<string, mixed>
			 */
			public function importFromApp(): array {
				return [];
			}//end importFromApp()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($older);

		$result = $this->service(container: $container)->remove('po');

		self::assertFalse($result['supported']);
		self::assertSame('learniq.profile.po', $result['appId']);
		self::assertSame(0, $result['softDeleted']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"vo"');
		$this->service(container: $container)->remove('vo');
	}//end testRemoveIsDuckTypedAndRefusesAnUnknownSet()

	/**
	 * Loading a set puts it on the wizard's list with its label; a clean
	 * removal takes it off, a removal with errors leaves it on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-removing-the-company-set
	 */
	public function testLoadingAndRemovingKeepTheLoadedList(): void {
		$this->writeProfile('po.json', 'po', 1);
		$stored    = new \ArrayObject(['value' => '']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (): string => $stored['value']);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use ($stored): bool {
				$stored['value'] = $value;
				return true;
			}
		);
		$loaded = new LoadedExampleSets($appConfig);

		$summary = ['jobs' => [['importJobId' => 'job-1']], 'softDeleted' => 3, 'errors' => []];
		$openRegister = new class($summary) {
			/**
			 * The summary softDeleteAppImports() answers with.
			 *
			 * @var array<string, mixed>
			 */
			public array $summary;

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $summary The summary.
			 */
			public function __construct(array $summary) {
				$this->summary = $summary;
			}//end __construct()

			/**
			 * Accept the import.
			 *
			 * @param string               $appId   Config id.
			 * @param array<string, mixed> $data    Descriptor.
			 * @param string               $version App version.
			 * @param bool                 $force   Force flag.
			 *
			 * @return array<string, mixed>
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): array {
				return [];
			}//end importFromApp()

			/**
			 * Answer with the summary.
			 *
			 * @param string $appId The app id.
			 *
			 * @return array<string, mixed>
			 */
			public function softDeleteAppImports(string $appId): array {
				return $this->summary;
			}//end softDeleteAppImports()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($openRegister);
		$service = $this->service(container: $container, loaded: $loaded);

		$service->install('po');
		$service->install('demo');
		self::assertSame(
			[['id' => 'po', 'label' => 'Set po'], ['id' => 'demo', 'label' => 'Every schema, generated values']],
			$loaded->all()
		);

		$service->remove('po');
		self::assertSame(['demo'], array_column($loaded->all(), 'id'));

		$openRegister->summary = ['jobs' => [['importJobId' => 'job-2']], 'softDeleted' => 0, 'errors' => [['importJobId' => 'job-2']]];
		$service->remove('demo');
		self::assertSame(['demo'], array_column($loaded->all(), 'id'));
	}//end testLoadingAndRemovingKeepTheLoadedList()

	/**
	 * The removal list is every fixed uuid, last-loaded first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-loaded-set-can-be-removed-exactly
	 */
	public function testUuidsForListsEveryUuidLastLoadedFirst(): void {
		$this->writeProfile('po.json', 'po', 1);

		self::assertSame(
			[
				'ee010003-0000-4000-8000-000000000001',
				'ee010002-0000-4000-8000-000000000001',
				'ee010001-0000-4000-8000-000000000001',
			],
			$this->service()->uuidsFor('po')
		);
	}//end testUuidsForListsEveryUuidLastLoadedFirst()

	/**
	 * The generated set has no fixed uuids, so it has no removal list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-generated-set-is-refused
	 */
	public function testUuidsForRefusesTheGeneratedSet(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('fixed uuids');

		$this->service()->uuidsFor('demo');
	}//end testUuidsForRefusesTheGeneratedSet()

	/**
	 * A descriptor whose seed objects are not a list names no uuids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-loaded-set-can-be-removed-exactly
	 */
	public function testUuidsForADescriptorWithoutAnObjectListIsEmpty(): void {
		$this->writeProfile('po.json', 'po', 1);
		$path    = $this->appPath . '/lib/Settings/profiles/po.json';
		$fixture = json_decode((string)file_get_contents($path), true);
		$fixture['x-openregister']['seedData']['objects'] = 'none';
		file_put_contents($path, json_encode($fixture));

		self::assertSame([], $this->service()->uuidsFor('po'));
	}//end testUuidsForADescriptorWithoutAnObjectListIsEmpty()

	/**
	 * A descriptor that broke after its card was cached (same size and mtime,
	 * so the card cache still answers) is refused with a readable error
	 * naming the file, not a TypeError from the descriptor reader.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-loaded-set-can-be-removed-exactly
	 */
	public function testADescriptorBrokenUnderAWarmCardIsRefusedByName(): void {
		file_put_contents($this->appPath . '/lib/Settings/profiles/po.json', '{not json');

		$cache = $this->createMock(type: ICache::class);
		$cache->method('get')->willReturn(
			['card' => ['id' => 'po', 'segment' => 'po', 'label' => 'Set po', 'description' => '', 'order' => 1, 'objectCount' => 0, 'icon' => '']]
		);
		$factory = $this->createMock(type: ICacheFactory::class);
		$factory->method('createLocal')->willReturn($cache);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $id === ICacheFactory::class);
		$container->method('get')->willReturn($factory);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The example set could not be read: po.json');

		$this->service(container: $container)->uuidsFor('po');
	}//end testADescriptorBrokenUnderAWarmCardIsRefusedByName()

	/**
	 * An app without a profiles directory ships no curated sets, only the generated one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	public function testWithoutAProfilesDirectoryOnlyTheGeneratedSetIsListed(): void {
		rmdir($this->appPath . '/lib/Settings/profiles');

		self::assertSame(['none', 'demo'], array_column($this->service()->listChoices(), 'id'));
		self::assertFalse($this->service()->isKnown('po'));
	}//end testWithoutAProfilesDirectoryOnlyTheGeneratedSetIsListed()

	/**
	 * The wizard reads the same loaded-set list the service records into.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-removes-a-loaded-example-set-on-the-admin-page
	 */
	public function testLoadedSetsIsTheRecordedList(): void {
		$loaded = $this->createMock(type: LoadedExampleSets::class);

		self::assertSame($loaded, $this->service(loaded: $loaded)->loadedSets());
	}//end testLoadedSetsIsTheRecordedList()

	/**
	 * An importer double that records the descriptor it was handed.
	 *
	 * @return object
	 */
	private function recordingImporter(): object {
		return new class {
			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $imports = [];

			/**
			 * @param string               $appId
			 * @param array<string, mixed> $data
			 * @param string               $version
			 * @param bool                 $force
			 *
			 * @return array<string, mixed>
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): array {
				$this->imports[] = $data;
				return [];
			}//end importFromApp()
		};
	}//end recordingImporter()

	/**
	 * A reload in the same week moves nothing that exists and hands the
	 * importer the set at this week's offset; the portal gets the same offset.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-reload-in-another-week-moves-what-exists-and-a-reload-in-the-same-week-writes-nothing
	 * @spec   openspec/specs/example-sets/spec.md#scenario-a-reload-in-the-same-week
	 */
	public function testASameWeekReloadMovesNothingThatExists(): void {
		$this->writeProfile('po.json', 'po', 1);
		$file = $this->appPath . '/lib/Settings/profiles/po.json';
		$withDate = json_decode((string)file_get_contents($file), true);
		$withDate['x-openregister']['seedData']['objects']['session'][] = ['uuid' => 'ee010000-0000-4000-8000-000000000001', 'startsAt' => '2026-10-05T08:30:00+02:00'];
		file_put_contents($file, json_encode($withDate));
		$importer  = $this->recordingImporter();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($importer);
		$dates = $this->realDates(current: 14, applied: 14, moves: $moves);

		$portals = $this->createMock(ExamplePortalProvisioner::class);
		$portals->expects(self::once())->method('provision')->with('po', 14, 14)->willReturn(['status' => 'unchanged']);

		$this->service(container: $container, portals: $portals, dates: $dates)->install('po');

		self::assertSame([], $moves, 'nothing that exists is moved');
		$shipped = json_decode((string)file_get_contents($this->appPath . '/lib/Settings/profiles/po.json'), true);
		self::assertSame((new \OCA\Learniq\Service\DemoDates())->shift($shipped, 14), $importer->imports[0]);
		self::assertSame('14', $this->stored['example_set_date_offset_po']);
		$sessions = $importer->imports[0]['x-openregister']['seedData']['objects']['session'];
		self::assertSame('2026-10-19T08:30:00+02:00', end($sessions)['startsAt']);
	}//end testASameWeekReloadMovesNothingThatExists()

	/**
	 * A reload two weeks later first moves what exists by the difference,
	 * then imports the set at the new offset.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-reload-in-another-week-moves-what-exists-and-a-reload-in-the-same-week-writes-nothing
	 * @spec   openspec/specs/example-sets/spec.md#scenario-a-reload-two-weeks-later
	 */
	public function testAReloadInALaterWeekMovesWhatExistsFirst(): void {
		$this->writeProfile('po.json', 'po', 1);
		$importer  = $this->recordingImporter();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($importer);
		$dates = $this->realDates(current: 21, applied: 7, moves: $moves, importer: $importer);

		$portals = $this->createMock(ExamplePortalProvisioner::class);
		$portals->expects(self::once())->method('provision')->with('po', 21, 7)->willReturn(['status' => 'unchanged']);

		$this->service(container: $container, portals: $portals, dates: $dates)->install('po');

		self::assertSame([[14, 0]], $moves, 'what exists moves by the difference, before the import');
		self::assertCount(1, $importer->imports);
		self::assertSame('21', $this->stored['example_set_date_offset_po']);
	}//end testAReloadInALaterWeekMovesWhatExistsFirst()

	/**
	 * The app config the date offsets are kept in.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * A real ExampleSetDates on a fixed week, whose move of existing
	 * objects is recorded as [days, imports done before it].
	 *
	 * @param int                     $current  This week's offset.
	 * @param int|null                $applied  The offset the set carries.
	 * @param array<int, array<int, int>>|null $moves The recorded moves, by reference.
	 * @param object|null             $importer The importer, to see the order.
	 *
	 * @return ExampleSetDates
	 */
	private function realDates(int $current, ?int $applied, ?array &$moves, ?object $importer=null): ExampleSetDates {
		$moves        = [];
		$this->stored = [];
		if ($applied !== null) {
			$this->stored['example_set_date_offset_po'] = (string)$applied;
		}

		$config = $this->createMock(\OCP\IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default=''): string => ($this->stored[$key] ?? $default));
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$time = $this->createMock(\OCP\AppFramework\Utility\ITimeFactory::class);
		$time->method('now')->willReturn((new \DateTimeImmutable('2026-10-07T10:00:00+02:00'))->modify('+' . $current . ' days'));

		$dates = $this->getMockBuilder(ExampleSetDates::class)
			->setConstructorArgs([$config, $time, $this->createMock(LoadedExampleSets::class), $this->createMock(ObjectService::class), $this->createMock(LoggerInterface::class)])
			->onlyMethods(['moveExisting'])
			->getMock();
		$dates->method('moveExisting')->willReturnCallback(
			function (array $objects, int $days) use (&$moves, $importer): array {
				$moves[] = [$days, ($importer === null) ? 0 : count($importer->imports)];
				return ['moved' => count($objects), 'unchanged' => 0, 'missing' => 0, 'failed' => 0];
			}
		);

		return $dates;
	}//end realDates()

	/**
	 * Every row the load writes carries the instance's default organisation.
	 *
	 * The fake importer writes the set's rows the way OpenRegister's seed
	 * import does, without an organisation; the load gives each its organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-loaded-row-carries-the-instances-organisation
	 */
	public function testEveryRowTheLoadWritesGetsTheInstanceOrganisation(): void {
		$this->writeProfile('po.json', 'po', 1);
		$openRegister = $this->seedingOpenRegister(defaultOrganisation: 'org-instance');

		$this->service(
			container: $openRegister['container'],
			organisation: $this->organisationOver(container: $openRegister['container'])
		)->install('po');

		$rows = $openRegister['store']->rows;
		self::assertCount(3, $rows);
		foreach ($rows as $uuid => $row) {
			self::assertSame('org-instance', $row->getOrganisation(), $uuid . ' carries the instance organisation');
		}
	}//end testEveryRowTheLoadWritesGetsTheInstanceOrganisation()

	/**
	 * Without a default organisation the load refuses before it writes a row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-no-default-organisation-stops-the-load
	 */
	public function testALoadWithoutADefaultOrganisationFailsBeforeWriting(): void {
		$this->writeProfile('po.json', 'po', 1);
		$openRegister = $this->seedingOpenRegister(defaultOrganisation: null);

		$refusal = null;
		try {
			$this->service(
				container: $openRegister['container'],
				organisation: $this->organisationOver(container: $openRegister['container'])
			)->install('po');
		} catch (RuntimeException $exception) {
			$refusal = $exception->getMessage();
		}

		self::assertNotNull($refusal, 'the load went on without an organisation');
		self::assertStringContainsString('default organisation', (string)$refusal);
		self::assertSame([], $openRegister['store']->rows, 'no row was written');
	}//end testALoadWithoutADefaultOrganisationFailsBeforeWriting()

	/**
	 * An OpenRegister double whose importer writes seed rows without an
	 * organisation, with the object lookup, mapper and organisation service
	 * the load uses.
	 *
	 * @param string|null $defaultOrganisation The default organisation uuid, or null when it cannot be resolved.
	 *
	 * @return array{container: ContainerInterface, store: object}
	 */
	private function seedingOpenRegister(?string $defaultOrganisation): array {
		$store = new class {
			/**
			 * The written rows by uuid.
			 *
			 * @var array<string, \OCA\OpenRegister\Db\ObjectEntity>
			 */
			public array $rows = [];
		};

		$importer = new class ($store) {
			/**
			 * Constructor.
			 *
			 * @param object $store The row store.
			 */
			public function __construct(private object $store) {
			}

			/**
			 * Write every seed row, without an organisation.
			 *
			 * @param string               $appId   Config id.
			 * @param array<string, mixed> $data    Descriptor.
			 * @param string               $version App version.
			 * @param bool                 $force   Force flag.
			 *
			 * @return array<string, mixed>
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): array {
				foreach ((array)($data['x-openregister']['seedData']['objects'] ?? []) as $rows) {
					foreach ((array)$rows as $row) {
						$entity = new \OCA\OpenRegister\Db\ObjectEntity();
						$entity->setUuid((string)$row['uuid']);
						$this->store->rows[(string)$row['uuid']] = $entity;
					}
				}

				return [];
			}//end importFromApp()
		};

		$finder = new class ($store) {
			/**
			 * Constructor.
			 *
			 * @param object $store The row store.
			 */
			public function __construct(private object $store) {
			}

			/**
			 * The stored row, or an exception when there is none.
			 *
			 * @param int|string $id            Uuid.
			 * @param mixed      $register      Register.
			 * @param mixed      $schema        Schema.
			 * @param bool       $_rbac         Rbac.
			 * @param bool       $_multitenancy Multitenancy.
			 * @param bool       $_render       Render.
			 * @param bool       $_audit        Audit.
			 *
			 * @return \OCA\OpenRegister\Db\ObjectEntity
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): \OCA\OpenRegister\Db\ObjectEntity {
				$register = $options?->register;
				$schema = $options?->schema;
				$_render = $options?->render ?? true;
				$_audit = $options?->audit ?? true;
				if (isset($this->store->rows[(string)$id]) === false) {
					throw new \Exception('Object not found');
				}

				return $this->store->rows[(string)$id];
			}//end find()
		};

		$mapper = new class {
			/**
			 * Store the entity as it is.
			 *
			 * @param \OCA\OpenRegister\Db\ObjectEntity $entity The entity.
			 *
			 * @return \OCA\OpenRegister\Db\ObjectEntity
			 */
			public function update(\OCA\OpenRegister\Db\ObjectEntity $entity): \OCA\OpenRegister\Db\ObjectEntity {
				return $entity;
			}//end update()
		};

		$organisations = new class ($defaultOrganisation) {
			/**
			 * Constructor.
			 *
			 * @param string|null $uuid The default organisation uuid.
			 */
			public function __construct(private ?string $uuid) {
			}

			/**
			 * The default organisation.
			 *
			 * @return object
			 */
			public function ensureDefaultOrganisation(): object {
				if ($this->uuid === null) {
					throw new \Exception('no organisation could be created');
				}

				$uuid = $this->uuid;
				return new class ($uuid) {
					/**
					 * Constructor.
					 *
					 * @param string $uuid The uuid.
					 */
					public function __construct(private string $uuid) {
					}

					/**
					 * The uuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return $this->uuid;
					}
				};
			}//end ensureDefaultOrganisation()
		};

		$services = [
			'OCA\OpenRegister\Service\ConfigurationService' => $importer,
			'OCA\OpenRegister\Service\ObjectService'        => $finder,
			'OCA\OpenRegister\Db\MagicMapper'               => $mapper,
			'OCA\OpenRegister\Service\OrganisationService'  => $organisations,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		return ['container' => $container, 'store' => $store];
	}//end seedingOpenRegister()
}//end class
