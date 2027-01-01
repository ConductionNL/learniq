<?php

/**
 * Learniq CoursePackageImportService unit tests.
 *
 * Integration-style: exercises the real `QtiImportService`, `MbzExtractor`,
 * `CommonCartridgeParser`, `MoodleBackupParser`, and `MoodleQuizQuestionMapper`
 * against the fixture archives, with only `ObjectService` (persistence) and
 * `IRootFolder` (NC file writes) mocked — the same shape task 3.5's
 * acceptance criteria describes.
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
 * @spec openspec/specs/course-management/spec.md#requirement-import-a-common-cartridge-or-moodle-course-package-into-the-course-lesson-material-hierarchy
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Service\CommonCartridgeParser;
use OCA\Learniq\Service\CoursePackage\ArchivePackage;
use OCA\Learniq\Service\CoursePackage\CommonCartridgeCourseImporter;
use OCA\Learniq\Service\CoursePackage\CommonCartridgeResourceRouter;
use OCA\Learniq\Service\CoursePackage\CoursePackageFileWriter;
use OCA\Learniq\Service\CoursePackage\CoursePackageImportReporter;
use OCA\Learniq\Service\CoursePackage\CoursePackageObjectWriter;
use OCA\Learniq\Service\CoursePackage\CoursePackageImporters;
use OCA\Learniq\Service\CoursePackage\CoursePackageOutput;
use OCA\Learniq\Service\CoursePackage\MoodleActivityRouter;
use OCA\Learniq\Service\CoursePackage\MoodleCourseImporter;
use OCA\Learniq\Service\CoursePackage\PackageXmlValueReader;
use OCA\Learniq\Service\CoursePackage\LearniqJsonCourseImporter;
use OCA\Learniq\Service\CoursePackage\ImportOrigin;
use OCA\Learniq\Service\CoursePackage\ScormCourseImporter;
use OCA\Learniq\Service\CoursePackageImportService;
use OCA\Learniq\Service\MbzExtractor;
use OCA\Learniq\Service\MoodleBackupParser;
use OCA\Learniq\Service\MoodleQuizQuestionMapper;
use OCA\Learniq\Service\QtiImportService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for CoursePackageImportService.
 */
class CoursePackageImportServiceTest extends TestCase {

	private const CC_FIXTURE = __DIR__ . '/../../fixtures/course-packages/minimal-cc.imscc';
	private const MOODLE_FIXTURE = __DIR__ . '/../../fixtures/course-packages/minimal-moodle.mbz';
	private const CORRUPT_FIXTURE = __DIR__ . '/../../fixtures/course-packages/corrupt.bin';
	private const NO_MANIFEST_FIXTURE = __DIR__ . '/../../fixtures/course-packages/no-manifest.imscc';

	/**
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $savedByschema = [];

	/**
	 * Build a CoursePackageImportService with real parsers/extractors and
	 * mocked persistence (ObjectService) / file-writing (IRootFolder).
	 *
	 * @param ScormCourseImporter|null $scorm The SCORM importer, if any.
	 *
	 * @return CoursePackageImportService
	 */
	private function service(?ScormCourseImporter $scorm = null): CoursePackageImportService {
		$this->savedByschema = [];

		$objectService = $this->createMock(ObjectService::class);

		// `ObjectService::saveObject()` takes the PAYLOAD first
		// ($object, $extend, $register, $schema, ...) and returns a
		// non-nullable ObjectEntity — the uuid the importer reads back via
		// `extractUuid()` lives on the entity, not in the payload array.
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$schemaSlug = (string)$schema;

				$this->savedByschema[$schemaSlug] ??= [];
				$this->savedByschema[$schemaSlug][] = $object;

				return OrEntityFactory::make(
					$object,
					$schemaSlug,
					(string)$register,
					$schemaSlug . '-' . count($this->savedByschema[$schemaSlug])
				);
			}
		);

		$folder = $this->createMock(Folder::class);
		$folder->method('get')->willThrowException(new NotFoundException('not found'));
		$folder->method('nodeExists')->willReturn(false);
		$folder->method('newFolder')->willReturn($this->createMock(Folder::class));
		$folder->method('newFile')->willReturn($this->createMock(File::class));

		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($folder);

		$qtiImportService = new QtiImportService($objectService, new NullLogger());

		$logger = new NullLogger();
		$objectWriter = new CoursePackageObjectWriter($objectService);
		$fileWriter = new CoursePackageFileWriter($rootFolder, $logger);
		$reporter = new CoursePackageImportReporter($objectService);
		$xmlReader = new PackageXmlValueReader();

		$ccImporter = new CommonCartridgeCourseImporter(
			$qtiImportService,
			new CommonCartridgeParser(),
			new CommonCartridgeResourceRouter(new CoursePackageOutput($objectWriter, $fileWriter, $reporter), $xmlReader, $logger),
			new CoursePackageOutput($objectWriter, $fileWriter, $reporter),
		);

		$moodleImporter = new MoodleCourseImporter(
			new MbzExtractor(),
			new MoodleBackupParser(),
			new MoodleActivityRouter(
				new MoodleQuizQuestionMapper(), new CoursePackageOutput($objectWriter, $fileWriter, $reporter),
				$xmlReader,
				$logger
			),
			new CoursePackageOutput($objectWriter, $fileWriter, $reporter),
		);

		return new CoursePackageImportService(
			new CoursePackageImporters($ccImporter, $moodleImporter, new LearniqJsonCourseImporter($objectWriter, $fileWriter, $reporter), $scorm),
			new CoursePackageOutput($objectWriter, $fileWriter, $reporter),
			$logger,
		);
	}//end service()

	/**
	 * A Common Cartridge fixture import creates the expected object counts and
	 * report entries: the CC organization tree materialises Course/Lesson-ish
	 * structure, the embedded QTI item imports via the shared
	 * `QtiImportService::importFromDirectory()` path, the basiclti resource
	 * degrades to an LtiToolPlacement, and the discussion resource drops —
	 * every one of the 6 fixture resources produces exactly one entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-a-common-cartridge-package-materialises-its-course-structure
	 */
	public function testImportCommonCartridgeFixtureProducesExpectedReport(): void {
		$report = $this->service()->import(self::CC_FIXTURE, 'minimal-cc.imscc', 'admin', 'tenant-1');

		self::assertSame('common-cartridge-1.3', $report['sourceFormat']);
		self::assertSame(6, $report['resourcesTotal']);
		self::assertSame(4, $report['resourcesImported'], 'I1 (webcontent), I2 (folder), I3 (qti item), I5 (weblink) all import cleanly.');
		self::assertSame(1, $report['resourcesDegraded'], 'I4 (basiclti) degrades — no live OpenConnector deployment.');
		self::assertSame(1, $report['resourcesDropped'], 'I6 (discussion) has no learniq schema representation.');
		self::assertSame('partial', $report['lifecycle']);
		self::assertNotNull($report['courseId']);

		// Leaf organization items are reported under the underlying CC *resource*
		// identifier (RES_*), not the organization item id — one row per source
		// package resource, matching the fidelity table. The one exception is the
		// "Module A" folder (I2), which has no underlying resource of its own.
		$outcomesByResourceId = [];
		foreach ($report['entries'] as $entry) {
			$outcomesByResourceId[$entry['resourceIdentifier']] = $entry['outcome'];
		}

		self::assertSame('imported', $outcomesByResourceId['RES_WEB']);
		self::assertSame('imported', $outcomesByResourceId['I2']);
		self::assertSame('imported', $outcomesByResourceId['RES_QTI']);
		self::assertSame('degraded', $outcomesByResourceId['RES_LTI']);
		self::assertSame('imported', $outcomesByResourceId['RES_WL']);
		self::assertSame('dropped', $outcomesByResourceId['RES_FORUM']);

		self::assertNotEmpty($this->savedByschema['item'] ?? [], 'The embedded QTI item was created via QtiImportService::importFromDirectory().');
		self::assertSame('choice', $this->savedByschema['item'][0]['interactionType']);
	}//end testImportCommonCartridgeFixtureProducesExpectedReport()

	/**
	 * A Moodle backup fixture import creates the equivalent Course/Lesson/
	 * Material/Item objects from the section/module structure and the
	 * supported quiz-question subset, reporting every resource including the
	 * dropped forum module and the degraded assign/quiz-question rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-a-moodle-backup-materialises-the-same-structural-shapes
	 */
	public function testImportMoodleFixtureProducesExpectedReport(): void {
		$report = $this->service()->import(self::MOODLE_FIXTURE, 'minimal-moodle.mbz', 'admin', 'tenant-1');

		self::assertSame('moodle-backup', $report['sourceFormat']);
		self::assertSame('partial', $report['lifecycle']);
		self::assertNotNull($report['courseId']);

		$byResourceId = [];
		foreach ($report['entries'] as $entry) {
			$byResourceId[$entry['resourceIdentifier']] = $entry;
		}

		// Section entry + resource/url modules import cleanly.
		self::assertSame('imported', $byResourceId['2']['outcome']);
		self::assertSame('imported', $byResourceId['5']['outcome']);
		self::assertSame('imported', $byResourceId['8']['outcome']);

		// forum has no learniq schema representation.
		self::assertSame('dropped', $byResourceId['7']['outcome']);

		// assign degrades (Moodle-specific grading workflow not carried).
		self::assertSame('degraded', $byResourceId['9']['outcome']);

		// quiz questions: 4 supported subtypes degrade (Moodle-derived, not QTI),
		// the unsupported ddwtos subtype drops.
		$quizQuestionEntries = array_filter(
			$report['entries'],
			static fn (array $e): bool => str_starts_with($e['resourceIdentifier'], '6-q')
		);
		self::assertCount(5, $quizQuestionEntries);
		$outcomes = array_column($quizQuestionEntries, 'outcome');
		self::assertSame(4, count(array_filter($outcomes, static fn ($o) => $o === 'degraded')));
		self::assertSame(1, count(array_filter($outcomes, static fn ($o) => $o === 'dropped')));
	}//end testImportMoodleFixtureProducesExpectedReport()

	/**
	 * An archive that is not a valid ZIP/gzipped-tar at all resolves to
	 * `lifecycle: failed` with a non-empty `errorMessage`, `courseId` stays
	 * null, and no partial objects are created.
	 *
	 * @return void
	 */
	public function testCorruptArchiveFailsLoudlyNotSilently(): void {
		$service = $this->service();
		$report = $service->import(self::CORRUPT_FIXTURE, 'corrupt.bin', 'admin', 'tenant-1');

		self::assertSame('failed', $report['lifecycle']);
		self::assertNotEmpty($report['errorMessage']);
		self::assertNull($report['courseId']);
		self::assertSame([], $report['entries']);
		self::assertArrayNotHasKey('course', $this->savedByschema, 'No partial Course objects are left behind on a failed import.');
	}//end testCorruptArchiveFailsLoudlyNotSilently()

	/**
	 * A valid ZIP that has no recognisable `imsmanifest.xml` also fails loudly.
	 *
	 * @return void
	 */
	public function testZipWithoutManifestFailsLoudly(): void {
		$report = $this->service()->import(self::NO_MANIFEST_FIXTURE, 'no-manifest.imscc', 'admin', 'tenant-1');

		self::assertSame('failed', $report['lifecycle']);
		self::assertNotEmpty($report['errorMessage']);
		self::assertNull($report['courseId']);
	}//end testZipWithoutManifestFailsLoudly()

	/**
	 * A stored failure names no server path: not the extraction directory, not the uploaded file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-a-corrupt-or-unrecognised-archive-fails-loudly-not-silently
	 */
	public function testAStoredFailureNamesNoServerPath(): void {
		$report = $this->service()->import(self::NO_MANIFEST_FIXTURE, 'no-manifest.imscc', 'admin', 'tenant-1');
		self::assertSame(
			"Could not extract or parse the package: No imsmanifest.xml found in the package — not a recognisable Common Cartridge package.",
			$report['errorMessage']
		);

		$work = sys_get_temp_dir() . '/lq-no-backup-' . bin2hex(random_bytes(4));
		mkdir($work);
		$tar = new \PharData($work . '/pkg.tar');
		$tar->addFromString('readme.txt', 'no backup here');
		$tar->compress(\Phar::GZ);
		$report = $this->service()->import($work . '/pkg.tar.gz', 'course.mbz', 'admin', 'tenant-1');
		array_map('unlink', glob($work . '/*'));
		rmdir($work);

		self::assertSame(
			"Could not extract or parse the package: No moodle_backup.xml found in the package — not a recognisable Moodle backup archive.",
			$report['errorMessage']
		);
	}//end testAStoredFailureNamesNoServerPath()

	/**
	 * Each server path in a message gives way to plain words, quoted or not.
	 *
	 * @return void
	 */
	public function testWithoutPathsReplacesBothPaths(): void {
		$package = new ArchivePackage(format: 'cc', packagePath: '/tmp/phpUP1', tmpDir: '/tmp/learniq_coursepkg_ab');

		self::assertSame(
			'Cannot read the uploaded archive; nothing in the package; the package/sub/x.xml; the uploaded archive gone; /tmp/other',
			$package->withoutPaths(message: "Cannot read '/tmp/phpUP1'; nothing in '/tmp/learniq_coursepkg_ab'; /tmp/learniq_coursepkg_ab/sub/x.xml; /tmp/phpUP1 gone; /tmp/other")
		);
	}//end testWithoutPathsReplacesBothPaths()

	/**
	 * A zip whose manifest declares SCORM goes to the SCORM importer, as uploaded, with its origin.
	 *
	 * @return void
	 */
	public function testAScormZipGoesToTheScormImporter(): void {
		$scorm = $this->createMock(ScormCourseImporter::class);
		$scorm->expects($this->once())->method('isScormPackage')->with(self::CC_FIXTURE)->willReturn(true);
		$scorm->expects($this->once())->method('importPackage')->with(
			self::CC_FIXTURE,
			$this->callback(static fn (ImportOrigin $origin): bool => $origin->sourceFilename === 'pkg.zip' && $origin->importedBy === 'admin' && $origin->tenantId === 'tenant-1')
		)->willReturn(['lifecycle' => 'completed', 'sourceFormat' => 'scorm']);

		self::assertSame(['lifecycle' => 'completed', 'sourceFormat' => 'scorm'], $this->service($scorm)->import(self::CC_FIXTURE, 'pkg.zip', 'admin', 'tenant-1'));
		self::assertArrayNotHasKey('course', $this->savedByschema);
	}//end testAScormZipGoesToTheScormImporter()

	/**
	 * A zip the SCORM importer does not claim is imported as Common Cartridge.
	 *
	 * @return void
	 */
	public function testANonScormZipIsStillACommonCartridge(): void {
		$scorm = $this->createMock(ScormCourseImporter::class);
		$scorm->method('isScormPackage')->willReturn(false);
		$scorm->expects($this->never())->method('importPackage');

		$report = $this->service($scorm)->import(self::CC_FIXTURE, 'minimal-cc.imscc', 'admin', 'tenant-1');

		self::assertSame('common-cartridge-1.3', $report['sourceFormat']);
		self::assertArrayHasKey('course', $this->savedByschema);
	}//end testANonScormZipIsStillACommonCartridge()

	/**
	 * A file shorter than any magic number fails as unrecognised.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-a-zip-that-is-not-a-scorm-package
	 */
	public function testATooShortFileIsUnrecognised(): void {
		$path = tempnam(sys_get_temp_dir(), 'lq-short-');
		file_put_contents($path, 'P');
		try {
			$report = $this->service()->import($path, 'x.imscc', 'admin', 'tenant-1');
		} finally {
			unlink($path);
		}

		self::assertSame('failed', $report['lifecycle']);
		self::assertStringContainsString('not a recognised IMS Common Cartridge', $report['errorMessage']);
	}//end testATooShortFileIsUnrecognised()
}//end class
