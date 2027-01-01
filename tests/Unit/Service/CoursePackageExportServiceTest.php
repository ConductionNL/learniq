<?php

/**
 * Learniq CoursePackageExportService unit tests.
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
 * @spec openspec/specs/course-management/spec.md#requirement-export-a-full-course-as-common-cartridge-and-scholiq-native-json-with-resolved-file-attachments
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Service\CoursePackageExportService;
use OCA\Learniq\Service\QtiExportService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use ZipArchive;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for CoursePackageExportService.
 */
#[CoversClass(\OCA\Learniq\Service\CoursePackageExportService::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
#[UsesClass(\OCA\Learniq\Service\InMemoryZip::class)]
class CoursePackageExportServiceTest extends TestCase {

	/**
	 * Build a service wired against a fixed object graph: one Course, one
	 * Lesson, one file-backed Material, one Assessment referencing one Item
	 * (whose ItemBank export is delegated to QtiExportService, never
	 * re-serialised by the course exporter), and one Assignment with a
	 * Rubric.
	 *
	 * @return CoursePackageExportService
	 */
	private function service(): CoursePackageExportService {
		$objectService = $this->createMock(ObjectService::class);
		// `ObjectService::find()` is declared
		// `find($id, $_extend, $files, $register, $schema, ...): ?ObjectEntity`
		// — the callback receives those positionally, and may only hand back an
		// ObjectEntity or null.
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$row = match ([$schema, $id]) {
					['course', 'course-1'] => ['id' => 'course-1', 'name' => 'Physics 101', 'tenant_id' => 't1'],
					['item', 'item-1'] => ['id' => 'item-1', 'itemBankId' => 'bank-1', 'qtiBody' => '<x/>'],
					['rubric', 'rubric-1'] => ['id' => 'rubric-1', 'name' => 'Essay rubric'],
					default => null,
				};

				if ($row === null) {
					return null;
				}

				return OrEntityFactory::make($row, (string)$schema);
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config): array {
				return match ($config['filters']['schema']) {
					'course' => [],
					'lesson' => [['id' => 'lesson-1', 'name' => 'Intro', 'courseId' => 'course-1']],
					'material' => [['id' => 'material-1', 'title' => 'Slides', 'kind' => 'document', 'fileRef' => '/Scholiq/materials/slides.pdf', 'courseId' => 'course-1']],
					'exam' => [['id' => 'assessment-1', 'title' => 'Midterm', 'itemRefs' => ['item-1'], 'courseId' => 'course-1']],
					'assignment' => [['id' => 'assignment-1', 'title' => 'Essay', 'rubricId' => 'rubric-1', 'courseId' => 'course-1']],
					'lti-tool-placement' => [],
					default => [],
				};
			}
		);

		$qtiExportService = $this->createMock(QtiExportService::class);
		$qtiExportService->method('export')->with('bank-1')->willReturn('FAKE-QTI-ZIP-BYTES');

		$folder = $this->createMock(Folder::class);
		$folder->method('get')->willReturnCallback(
			function (string $path) {
				if ($path === 'Scholiq/materials/slides.pdf') {
					$node = $this->createMock(\OCP\Files\File::class);
					$node->method('getContent')->willReturn('PDF-BYTES');
					return $node;
				}

				throw new NotFoundException($path);
			}
		);

		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($folder);

		return new CoursePackageExportService($objectService, $qtiExportService, $rootFolder, new NullLogger());
	}//end service()

	/**
	 * A Common Cartridge export contains a manifest entry per Lesson/Material/Item
	 * (via the delegated ItemBank package), and resolves Material file bytes.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-portable-common-cartridge-package
	 */
	public function testExportCommonCartridgeContainsManifestAndResolvedFiles(): void {
		$zipBytes = $this->service()->exportCommonCartridge('course-1', 'teacher1');

		$tmpFile = tempnam(sys_get_temp_dir(), 'learniq_course_export_test_');
		file_put_contents($tmpFile, $zipBytes);

		$zip = new ZipArchive();
		self::assertTrue($zip->open($tmpFile) === true);

		$manifest = $zip->getFromName('imsmanifest.xml');
		self::assertIsString($manifest);
		self::assertStringContainsString('Physics 101', $manifest);
		self::assertStringContainsString('LESSON-lesson-1', $manifest);

		self::assertSame('FAKE-QTI-ZIP-BYTES', $zip->getFromName('assessments/qti-item-bank-bank-1.zip'), 'Assessment items are delegated to QtiExportService, not re-serialised.');

		$zip->close();
		unlink($tmpFile);
	}//end testExportCommonCartridgeContainsManifestAndResolvedFiles()

	/**
	 * A scholiq-native JSON export round-trips the full object graph, including
	 * base64-encoded resolved Material bytes for losslessness.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
	 */
	public function testExportScholiqJsonProducesALosslessTree(): void {
		$json = $this->service()->exportScholiqJson('course-1', 'teacher1');
		$decoded = json_decode($json, true);

		self::assertSame('Physics 101', $decoded['course']['name']);
		self::assertCount(1, $decoded['lessons']);
		self::assertSame('Intro', $decoded['lessons'][0]['name']);
		self::assertCount(1, $decoded['materials']);
		self::assertSame(base64_encode('PDF-BYTES'), $decoded['materials'][0]['contentBase64']);
		self::assertArrayNotHasKey('content', $decoded['materials'][0], 'Raw bytes are base64-encoded, not duplicated as a raw key.');
		self::assertCount(1, $decoded['rubrics']);
		self::assertSame('Essay rubric', $decoded['rubrics'][0]['name']);
	}//end testExportScholiqJsonProducesALosslessTree()

	/**
	 * Exporting an unknown Course throws so the controller can return a clean 404/422.
	 *
	 * @return void
	 */
	public function testExportThrowsForUnknownCourse(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn(null);
		$qtiExportService = $this->createMock(QtiExportService::class);
		$rootFolder = $this->createMock(IRootFolder::class);

		$service = new CoursePackageExportService($objectService, $qtiExportService, $rootFolder, new NullLogger());

		$this->expectException(RuntimeException::class);
		$service->exportScholiqJson('missing-course', 'teacher1');
	}//end testExportThrowsForUnknownCourse()
	/**
	 * Every best-effort branch degrades to "nothing" rather than failing the export:
	 * empty/missing rubric refs, non-string and unresolvable item refs, an ItemBank
	 * whose export throws (logged, skipped), and Material refs that are empty,
	 * not a file, missing (logged) or unreadable.
	 *
	 * @return void
	 */
	public function testBestEffortBranchesContributeNothing(): void {
		$objectService = $this->createMock(type: ObjectService::class);
		$found = [];
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options=null) use (&$found) {
				$found[] = $options?->schema . ':' . $id;
				$row = match ([$options?->schema, $id]) {
					['course', 'course-1'] => ['id' => 'course-1', 'name' => 'C'],
					['item', 'item-ok'] => ['id' => 'item-ok', 'itemBankId' => 'bank-bad'],
					['item', 'item-ok2'] => ['id' => 'item-ok2', 'itemBankId' => 'bank-good'],
					['item', 'item-nobank'] => ['id' => 'item-nobank', 'itemBankId' => ''],
					default => null,
				};

				if ($row === null) {
					return null;
				}

				return OrEntityFactory::make($row, (string)$options?->schema);
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config): array {
				return match ($config['filters']['schema']) {
					'material' => [
						['id' => 'm-empty', 'title' => 'Link', 'fileRef' => ''],
						['id' => 'm-folder', 'title' => 'Folder', 'fileRef' => '/dir'],
						['id' => 'm-missing', 'title' => 'Gone', 'fileRef' => '/gone.pdf'],
						['id' => 'm-broken', 'title' => 'Broken', 'fileRef' => '/broken.pdf'],
					],
					'exam' => [['id' => 'a-1', 'itemRefs' => [42, 'item-unknown', 'item-nobank', 'item-ok', 'item-ok2']]],
					'assignment' => [['id' => 'as-1', 'rubricId' => ''], ['id' => 'as-2'], ['id' => 'as-3', 'rubricId' => 'rubric-gone']],
					default => [],
				};
			}
		);

		$qti = $this->createMock(type: QtiExportService::class);
		$qti->expects($this->exactly(count: 2))->method('export')->willReturnCallback(
			static function (string $itemBankId): string {
				if ($itemBankId === 'bank-bad') {
					throw new RuntimeException('bank broken');
				}

				return 'GOOD-BYTES';
			}
		);

		$folder = $this->createMock(type: Folder::class);
		$folder->method('get')->willReturnCallback(
			function (string $path) {
				return match ($path) {
					'dir' => $this->createMock(type: Folder::class),
					'gone.pdf' => throw new NotFoundException($path),
					default => throw new RuntimeException('storage offline'),
				};
			}
		);
		$rootFolder = $this->createMock(type: IRootFolder::class);
		$rootFolder->method('getUserFolder')->with('teacher1')->willReturn($folder);

		$logger = $this->createMock(type: LoggerInterface::class);
		$logged = [];
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context=[]) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$service = new CoursePackageExportService(objectService: $objectService, qtiExportService: $qti, rootFolder: $rootFolder, logger: $logger);
		$tree    = $service->gatherCourseTree(courseId: 'course-1', exportingUser: 'teacher1');

		$this->assertSame(expected: [], actual: $tree['rubrics']);
		$this->assertSame(expected: ['bank-good' => 'GOOD-BYTES'], actual: $tree['itemBankPackages']);
		$this->assertSame(expected: [null, null, null, null], actual: array_column($tree['materials'], 'content'));
		$this->assertNotContains(needle: 'rubric:', haystack: $found);
		$this->assertContains(needle: 'rubric:rubric-gone', haystack: $found);
		$this->assertNotContains(needle: 'item:42', haystack: $found);

		$this->assertCount(expectedCount: 2, haystack: $logged);
		$this->assertStringContainsString(needle: 'Could not resolve Material fileRef', haystack: $logged[0][0]);
		$this->assertSame(expected: ['ref' => '/gone.pdf'], actual: $logged[0][1]);
		$this->assertStringContainsString(needle: 'Could not export ItemBank', haystack: $logged[1][0]);
		$this->assertSame(expected: ['id' => 'bank-bad', 'msg' => 'bank broken'], actual: $logged[1][1]);
	}//end testBestEffortBranchesContributeNothing()
}//end class
