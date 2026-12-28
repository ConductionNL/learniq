<?php

/**
 * Learniq Common Cartridge manifest import characterization test.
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
 * @spec openspec/specs/course-management/spec.md#scenario-a-common-cartridge-package-materialises-its-course-structure
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CommonCartridgeParser;
use OCA\Learniq\Service\CoursePackage\CommonCartridgeCourseImporter;
use OCA\Learniq\Service\CoursePackage\CommonCartridgeResourceRouter;
use OCA\Learniq\Service\CoursePackage\CoursePackageFileWriter;
use OCA\Learniq\Service\CoursePackage\CoursePackageImportReporter;
use OCA\Learniq\Service\CoursePackage\CoursePackageObjectWriter;
use OCA\Learniq\Service\CoursePackage\CoursePackageOutput;
use OCA\Learniq\Service\CoursePackage\PackageContext;
use OCA\Learniq\Service\CoursePackage\PackageXmlValueReader;
use OCA\Learniq\Service\QtiImportService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;
use OCA\Learniq\Tests\Support\LegacyObjectArgs;

/**
 * Pins every call CommonCartridgeCourseImporter::importManifest() makes, its
 * returned Course id and its report entries, per manifest, against
 * tests/Unit/Service/golden/CommonCartridgeImport.json. With RECORD_GOLDEN=1
 * the file is written instead of compared.
 */
#[CoversClass(\OCA\Learniq\Service\CoursePackage\CommonCartridgeCourseImporter::class)]
#[CoversClass(\OCA\Learniq\Service\CoursePackage\CommonCartridgeResourceRouter::class)]
#[CoversClass(\OCA\Learniq\Service\CoursePackage\OrganizationWalk::class)]
#[CoversClass(\OCA\Learniq\Service\CoursePackage\PackageContext::class)]
#[CoversClass(\OCA\Learniq\Service\CoursePackage\ResourceSlot::class)]
#[UsesClass(\OCA\Learniq\Service\CoursePackage\CourseMetadataFilter::class)]
#[UsesClass(\OCA\Learniq\Service\CoursePackage\CoursePackageOutput::class)]
#[UsesClass(\OCA\Learniq\Service\CoursePackage\CoursePackageFileWriter::class)]
#[UsesClass(\OCA\Learniq\Service\CoursePackage\CoursePackageImportReporter::class)]
#[UsesClass(\OCA\Learniq\Service\CoursePackage\CoursePackageObjectWriter::class)]
#[UsesClass(\OCA\Learniq\Service\CoursePackage\PackageXmlValueReader::class)]
#[UsesClass(\OCA\Learniq\Service\QtiImportService::class)]
#[UsesClass(\OCA\Learniq\Service\QtiManifestScanner::class)]
#[UsesClass(\OCA\Learniq\Service\QtiItemTarget::class)]
#[UsesClass(\OCA\Learniq\Service\FolderFileWriter::class)]
class CommonCartridgeImportGoldenTest extends TestCase {

	private const GOLDEN = __DIR__ . '/golden/CommonCartridgeImport.json';

	/**
	 * Each scenario: the parsed manifest.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function scenarios(): array {
		$res  = static fn (string $id, string $class, ?string $href = null, string $type = 'webcontent') => [
			'identifier' => $id, 'type' => $type, 'title' => 'Title ' . $id, 'href' => $href, 'classification' => $class,
		];
		$node = static fn (string $id, ?string $parent, ?string $resource, bool $folder, int $order = 0) => [
			'identifier' => $id, 'title' => 'Node ' . $id, 'parentIdentifier' => $parent,
			'resourceIdentifier' => $resource, 'isFolder' => $folder, 'order' => $order,
		];
		return [
			'folders, leaf items and unreferenced resources' => [
				'organizationNodes' => [
					$node('F1', null, null, true),
					$node('F2', 'F1', null, true, 1),
					$node('I1', 'F2', 'R1', false, 2),
					$node('I2', 'F1', 'R2', false, 3),
					$node('I3', 'nowhere', 'R3', false, 4),
				],
				'resources' => [
					$res('R1', 'webcontent', 'page.html'),
					$res('R2', 'weblink', 'link.xml', 'imswl_xmlv1p1'),
					$res('R3', 'basiclti', null, 'imsbasiclti_xmlv1p0'),
					$res('R4', 'discussion', null, 'imsdt_xmlv1p1'),
					$res('R5', 'imsqti_item', 'q.xml', 'imsqti_xmlv1p2'),
					$res('R6', 'imsqti_test', 't.xml', 'imsqti_xmlv1p2/imscc_xmlv1p1/assessment'),
					$res('R7', 'other', null, 'associatedcontent/x'),
					$res('R8', 'webcontent', 'scorm.html', 'adlcp:SCORM'),
					$res('R9', 'webcontent', 'missing.html'),
				],
			],
			'leaf item without a folder makes an implicit course' => [
				'organizationNodes' => [$node('I1', null, 'R1', false, 5)],
				'resources' => [$res('R1', 'webcontent', 'page.html')],
			],
			'item referencing an unknown resource becomes a course' => [
				'organizationNodes' => [$node('I1', null, 'nope', false)],
				'resources' => [],
			],
			'weblinks: no href, unreadable descriptor, under no course' => [
				'organizationNodes' => [],
				'resources' => [
					$res('W1', 'weblink', null, 'imswl_xmlv1p1'),
					$res('W2', 'weblink', 'bad.xml', 'imswl_xmlv1p1'),
					$res('W3', 'webcontent', null),
				],
			],
			'a failing resource becomes a dropped entry' => [
				'organizationNodes' => [$node('F1', null, null, true), $node('IX', 'F1', 'BOOM', false, 1), $node('I2', 'F1', 'R2', false, 2)],
				'resources' => [$res('BOOM', 'webcontent', 'page.html'), $res('R2', 'basiclti', null, 'imsbasiclti_xmlv1p0')],
			],
		];
	}//end scenarios()

	/**
	 * Every scenario's calls, Course id and entries equal the recorded golden.
	 *
	 * @return void
	 */
	public function testEveryScenarioMakesTheRecordedCalls(): void {
		$dir = sys_get_temp_dir() . '/lq-cc-golden-' . bin2hex(random_bytes(4));
		mkdir($dir);
		file_put_contents($dir . '/page.html', '<p>page</p>');
		file_put_contents($dir . '/scorm.html', '<p>scorm</p>');
		file_put_contents($dir . '/link.xml', '<webLink><title>x</title><url href="https://example.org/target"/></webLink>');
		file_put_contents($dir . '/bad.xml', 'not xml <');

		$actual = [];
		foreach (self::scenarios() as $name => $manifest) {
			$actual[$name] = $this->callsFor($dir, $manifest);
		}

		array_map('unlink', glob($dir . '/*'));
		rmdir($dir);

		$json = json_encode($actual, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)) . "\n";
		// The extraction directory and the generated course codes differ per run.
		$json = (string)preg_replace('/"IMPORT-[0-9a-f]{8}"/', '"IMPORT-(random)"', str_replace($dir, '(dir)', $json));
		if (getenv('RECORD_GOLDEN') === '1') {
			file_put_contents(self::GOLDEN, $json);
		}

		$this->assertSame(file_get_contents(self::GOLDEN), $json);
	}//end testEveryScenarioMakesTheRecordedCalls()

	/**
	 * Import one manifest and return the calls it made, its Course id and its entries.
	 *
	 * @param string               $dir      The extracted package directory.
	 * @param array<string, mixed> $manifest The parsed manifest.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function callsFor(string $dir, array $manifest): array {
		$calls   = [];
		$service = $this->createMock(ObjectService::class);
		$params   = LegacyObjectArgs::parameters(ObjectService::class, 'saveObject');
		$service->method('saveObject')->willReturnCallback(
			static function (...$args) use ($params, &$calls) {
				$args = LegacyObjectArgs::positional(method: 'saveObject', args: $args);
				$named = [];
				foreach ($args as $i => $value) {
					if ($params[$i]->isDefaultValueAvailable() === true && $params[$i]->getDefaultValue() === $value) {
						continue;
					}

					$named[$params[$i]->getName()] = $value;
				}

				$calls[] = ['saveObject' => $named];
				if (($named['object']['name'] ?? '') === 'Node IX') {
					throw new RuntimeException('lesson store down');
				}

				return OrEntityFactory::make($named['object'], (string)$named['schema'], (string)$named['register'], 'saved-' . count($calls));
			}
		);

		$deleteParams = LegacyObjectArgs::parameters(ObjectService::class, 'deleteObject');
		$service->method('deleteObject')->willReturnCallback(
			static function (...$args) use ($deleteParams, &$calls): bool {
				$args = LegacyObjectArgs::positional(method: 'deleteObject', args: $args);
				$named = [];
				foreach ($args as $i => $value) {
					if ($deleteParams[$i]->isDefaultValueAvailable() === false || $deleteParams[$i]->getDefaultValue() !== $value) {
						$named[$deleteParams[$i]->getName()] = $value;
					}
				}

				$calls[] = ['deleteObject' => $named];
				return true;
			}
		);

		$entries  = [];
		$courseId = $this->importer($service, $calls)->importManifest($manifest, new PackageContext($dir, 'teacher1', 't1'), $entries);
		$calls[]  = ['courseId' => $courseId];
		$calls[]  = ['entries' => $entries];
		return $calls;
	}//end callsFor()

	/**
	 * The Common Cartridge importer with real routing over the given ObjectService.
	 *
	 * @param ObjectService              $objectService The recording ObjectService mock.
	 * @param list<array<string, mixed>> $calls         The call log; nc:files calls are added to it.
	 *
	 * @return CommonCartridgeCourseImporter
	 */
	private function importer(ObjectService $objectService, array &$calls): CommonCartridgeCourseImporter {
		$folder = $this->createMock(Folder::class);
		$folder->method('get')->willThrowException(new NotFoundException('not found'));
		$folder->method('nodeExists')->willReturn(false);
		$folder->method('newFolder')->willReturnCallback(
			function (string $path) use (&$calls) {
				$calls[] = ['newFolder' => $path];
				return $this->createMock(Folder::class);
			}
		);
		$folder->method('newFile')->willReturnCallback(
			function (string $path, $content = null) use (&$calls) {
				$calls[] = ['newFile' => [$path, $content]];
				return $this->createMock(File::class);
			}
		);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturnCallback(
			static function (string $userId) use ($folder, &$calls) {
				$calls[] = ['getUserFolder' => $userId];
				return $folder;
			}
		);

		$logger       = new NullLogger();
		$objectWriter = new CoursePackageObjectWriter($objectService);
		$fileWriter   = new CoursePackageFileWriter($rootFolder, $logger);
		$reporter     = new CoursePackageImportReporter($objectService);
		return new CommonCartridgeCourseImporter(
			new QtiImportService($objectService, $logger),
			new CommonCartridgeParser(),
			new CommonCartridgeResourceRouter(new CoursePackageOutput($objectWriter, $fileWriter, $reporter), new PackageXmlValueReader(), $logger),
			new CoursePackageOutput($objectWriter, $fileWriter, $reporter),
		);
	}//end importer()
	/**
	 * The pending QTI entries resolve in order against the Items the shared
	 * QTI import created: a created Item imports, the rest degrade; without
	 * an item bank nothing is imported; without QTI resources no bank is made.
	 *
	 * @return void
	 */
	public function testPendingQtiEntriesResolveAgainstTheCreatedItems(): void {
		$qti = [
			['identifier' => 'Q1', 'type' => 'imsqti_xmlv1p2', 'title' => 'Title Q1', 'href' => 'q.xml', 'classification' => 'imsqti_item'],
			['identifier' => 'Q2', 'type' => 'imsqti_xmlv1p2/imscc_xmlv1p1/assessment', 'title' => 'Title Q2', 'href' => 't.xml', 'classification' => 'imsqti_test'],
		];
		$actual = [];
		foreach (['two pending, one item' => [$qti, 'bank-1'], 'no item bank' => [$qti, null], 'no qti' => [[], 'bank-1']] as $name => [$resources, $bankId]) {
			$calls = [];
			$writer = $this->createMock(CoursePackageObjectWriter::class);
			$writer->method('createItemBank')->willReturnCallback(
				static function (string $name, string $tenantId) use (&$calls, $bankId): ?string {
					$calls[] = ['createItemBank', $name, $tenantId];
					return $bankId;
				}
			);
			$qtiImport = $this->createMock(QtiImportService::class);
			$qtiImport->method('importFromDirectory')->willReturnCallback(
				static function (string $dir, string $itemBankId, string $tenantId) use (&$calls): array {
					$calls[] = ['importFromDirectory', $dir, $itemBankId, $tenantId];
					return ['item-1'];
				}
			);
			$output = new CoursePackageOutput($writer, $this->createMock(CoursePackageFileWriter::class), new CoursePackageImportReporter($this->createMock(ObjectService::class)));
			$importer = new CommonCartridgeCourseImporter(
				$qtiImport,
				new CommonCartridgeParser(),
				new CommonCartridgeResourceRouter($output, new PackageXmlValueReader(), new NullLogger()),
				$output
			);

			$entries = [];
			$importer->importManifest(['organizationNodes' => [], 'resources' => $resources], new PackageContext('/pkg', 'teacher1', 't1'), $entries);
			$actual[$name] = ['calls' => $calls, 'entries' => $entries];
		}

		self::assertSame(
			[
				'two pending, one item' => [
					'calls' => [['createItemBank', 'Imported items', 't1'], ['importFromDirectory', '/pkg', 'bank-1', 't1']],
					'entries' => [
						['resourceIdentifier' => 'Q1', 'resourceType' => 'imsqti_xmlv1p2', 'title' => 'Title Q1', 'outcome' => 'imported', 'targetType' => 'item', 'targetId' => 'item-1', 'reason' => null],
						['resourceIdentifier' => 'Q2', 'resourceType' => 'imsqti_xmlv1p2/imscc_xmlv1p1/assessment', 'title' => 'Title Q2', 'outcome' => 'degraded', 'targetType' => null, 'targetId' => null, 'reason' => 'Item could not be parsed from the package (see application log).'],
					],
				],
			],
			['two pending, one item' => $actual['two pending, one item']]
		);
		self::assertSame([['createItemBank', 'Imported items', 't1']], $actual['no item bank']['calls']);
		self::assertSame(['degraded', 'degraded'], array_column($actual['no item bank']['entries'], 'outcome'));
		self::assertSame([[], []], [$actual['no qti']['calls'], $actual['no qti']['entries']]);
	}//end testPendingQtiEntriesResolveAgainstTheCreatedItems()
}//end class
