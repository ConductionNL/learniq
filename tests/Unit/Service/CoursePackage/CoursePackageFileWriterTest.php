<?php

/**
 * Tests for CoursePackageFileWriter: resolving package files into nc:files and cleaning up.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CoursePackage
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/course-management/spec.md#requirement-export-a-full-course-as-common-cartridge-and-scholiq-native-json-with-resolved-file-attachments
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use OCA\Learniq\Service\CoursePackage\CoursePackageFileWriter;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for CoursePackageFileWriter.
 */
#[CoversClass(\OCA\Learniq\Service\CoursePackage\CoursePackageFileWriter::class)]
class CoursePackageFileWriterTest extends TestCase {

	/**
	 * A scratch directory per test, removed afterwards.
	 *
	 * @var string
	 */
	private string $scratch;

	/**
	 * Make the scratch directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->scratch = sys_get_temp_dir() . '/learniq-cpfw-' . bin2hex(random_bytes(4));
		mkdir($this->scratch);
	}//end setUp()

	/**
	 * Remove what a test left in the scratch directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new CoursePackageFileWriter($this->createMock(IRootFolder::class), $this->createMock(LoggerInterface::class)))->removeDirectory(dir: $this->scratch);
	}//end tearDown()

	/**
	 * A writer over an empty user folder, recording what is created in it.
	 *
	 * @param array<int,string> $created Receives "folder:<path>" and "file:<path>=<content>" entries.
	 *
	 * @return CoursePackageFileWriter
	 */
	private function writer(array &$created): CoursePackageFileWriter {
		$folder = $this->createMock(Folder::class);
		$folder->method('get')->willThrowException(new NotFoundException());
		$folder->method('nodeExists')->willReturn(false);
		$folder->method('newFolder')->willReturnCallback(
			function (string $path) use (&$created): Folder {
				$created[] = 'folder:' . $path;
				return $this->createMock(Folder::class);
			}
		);
		$folder->method('newFile')->willReturnCallback(
			function (string $path, $content) use (&$created) {
				$created[] = 'file:' . $path . '=' . $content;
				return $this->createMock(\OCP\Files\File::class);
			}
		);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('daan')->willReturn($folder);

		return new CoursePackageFileWriter($root, $this->createMock(LoggerInterface::class));
	}//end writer()

	/**
	 * A package file is written under the tenant's course-imports folder and its path returned.
	 *
	 * @return void
	 */
	public function testResolveFileRefWritesTheFileUnderTheTenantFolder(): void {
		file_put_contents($this->scratch . '/lesson.txt', 'hello');
		$created = [];

		$path = $this->writer($created)->resolveFileRef(dir: $this->scratch, href: 'lesson.txt', importedBy: 'daan', tenantId: 'T1');

		$this->assertSame('/Learniq/T1/course-imports/lesson.txt', $path);
		$this->assertContains('file:Learniq/T1/course-imports/lesson.txt=hello', $created);
		$this->assertContains('folder:Learniq/T1/course-imports', $created);
	}//end testResolveFileRefWritesTheFileUnderTheTenantFolder()

	/**
	 * A missing href, a missing file and a directory all resolve to nothing and write nothing.
	 *
	 * @return void
	 */
	public function testResolveFileRefIsNullWhenThereIsNoFile(): void {
		mkdir($this->scratch . '/activity');
		$created = [];
		$writer = $this->writer($created);

		$this->assertNull($writer->resolveFileRef(dir: $this->scratch, href: null, importedBy: 'daan', tenantId: 'T1'));
		$this->assertNull($writer->resolveFileRef(dir: $this->scratch, href: 'nope.txt', importedBy: 'daan', tenantId: 'T1'));
		$this->assertNull($writer->resolveFileRef(dir: $this->scratch, href: 'activity', importedBy: 'daan', tenantId: 'T1'));
		$this->assertSame([], $created);
	}//end testResolveFileRefIsNullWhenThereIsNoFile()

	/**
	 * Base64 content is decoded and the title becomes a safe file name; no tenant uses 'default'.
	 *
	 * @return void
	 */
	public function testWriteBase64DecodesAndSanitisesTheTitle(): void {
		$created = [];

		$path = $this->writer($created)->writeBase64ToFiles(base64Content: base64_encode('bytes'), title: 'Les 1: intro/deel', importedBy: 'daan', tenantId: '');

		$this->assertSame('/Learniq/default/course-imports/Les-1-intro-deel', $path);
		$this->assertContains('file:Learniq/default/course-imports/Les-1-intro-deel=bytes', $created);
	}//end testWriteBase64DecodesAndSanitisesTheTitle()

	/**
	 * A title with no usable characters is stored as 'material'; invalid base64 writes nothing.
	 *
	 * @return void
	 */
	public function testWriteBase64FallsBackToMaterialAndRefusesInvalidContent(): void {
		$created = [];
		$writer = $this->writer($created);

		$material = $writer->writeBase64ToFiles(base64Content: base64_encode('x'), title: '', importedBy: 'daan', tenantId: '');
		$this->assertSame('/Learniq/default/course-imports/material', $material);
		$this->assertNull($writer->writeBase64ToFiles(base64Content: '***not base64***', title: 'Les', importedBy: 'daan', tenantId: ''));
		$this->assertCount(1, array_filter($created, static fn (string $entry): bool => str_starts_with($entry, 'file:')));
	}//end testWriteBase64FallsBackToMaterialAndRefusesInvalidContent()

	/**
	 * A failing user folder is logged and answered with null, never thrown.
	 *
	 * @return void
	 */
	public function testWriteBytesLogsAndReturnsNullWhenTheFolderFails(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new \RuntimeException('no home'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('Could not write'), $this->callback(static fn (array $context): bool => $context['msg'] === 'no home' && $context['filename'] === 'a.txt'));

		$this->assertNull((new CoursePackageFileWriter($root, $logger))->writeBytesToFiles(content: 'x', filename: 'a.txt', importedBy: 'daan', tenantId: 'T1'));
	}//end testWriteBytesLogsAndReturnsNullWhenTheFolderFails()

	/**
	 * removeDirectory deletes nested files and folders, and ignores a path that is not a directory.
	 *
	 * @return void
	 */
	public function testRemoveDirectoryDeletesTheWholeTree(): void {
		$tree = $this->scratch . '/pkg';
		mkdir($tree . '/a/b', 0777, true);
		file_put_contents($tree . '/top.txt', '1');
		file_put_contents($tree . '/a/b/deep.txt', '2');
		$writer = new CoursePackageFileWriter($this->createMock(IRootFolder::class), $this->createMock(LoggerInterface::class));

		$writer->removeDirectory(dir: $tree);
		$writer->removeDirectory(dir: $tree);

		$this->assertDirectoryDoesNotExist($tree);
	}//end testRemoveDirectoryDeletesTheWholeTree()
}//end class
