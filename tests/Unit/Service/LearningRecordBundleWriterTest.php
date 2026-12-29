<?php

/**
 * LearningRecordBundleWriter unit tests: the signed bundle lands in the owner's files.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\FolderFileWriter;
use OCA\Learniq\Service\LearningRecordBundleWriter;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A learner-initiated export writes its bundle under Learniq/{tenant}/learning-record-exports.
 *
 * @spec openspec/specs/portable-learning-record/spec.md#requirement-a-learner-initiated-export-produces-a-signed-dual-shaped-bundle
 */
#[CoversClass(LearningRecordBundleWriter::class)]
#[UsesClass(FolderFileWriter::class)]
class LearningRecordBundleWriterTest extends TestCase {

	/**
	 * The bundle is written as JSON under the tenant folder and its path returned.
	 *
	 * @return void
	 */
	public function testWritesTheBundleUnderTheTenantFolder(): void {
		$written = [];
		$folder  = $this->createMock(Folder::class);
		$folder->method('get')->willThrowException(new NotFoundException());
		$folder->method('nodeExists')->willReturn(false);
		$folder->method('newFolder')->willReturnCallback(
			function (string $path) use (&$written) {
				$written[] = 'folder:' . $path;
				return $this->createMock(Folder::class);
			}
		);
		$folder->method('newFile')->willReturnCallback(
			function (string $path, $content = null) use (&$written) {
				$written[] = 'file:' . $path . ':' . $content;
				return $this->createMock(\OCP\Files\File::class);
			}
		);

		$path = $this->writer(folder: $folder)->write(bundle: ['id' => 'b1'], ownerUid: 'anna', tenantId: 't1', exportId: 'e1');

		self::assertSame('/Learniq/t1/learning-record-exports/e1.json', $path);
		self::assertSame('folder:Learniq', $written[0]);
		self::assertSame('folder:Learniq/t1/learning-record-exports', $written[2]);
		self::assertStringStartsWith('file:Learniq/t1/learning-record-exports/e1.json:', $written[3]);
		self::assertStringContainsString('"id": "b1"', $written[3]);

	}//end testWritesTheBundleUnderTheTenantFolder()

	/**
	 * Without a tenant the bundle goes under the default folder.
	 *
	 * @return void
	 */
	public function testFallsBackToTheDefaultTenantFolder(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('get')->willReturn($this->createMock(Folder::class));
		$folder->method('nodeExists')->willReturn(false);
		$folder->expects($this->once())->method('newFile')->with('Learniq/default/learning-record-exports/e1.json');

		$path = $this->writer(folder: $folder)->write(bundle: [], ownerUid: 'anna', tenantId: '', exportId: 'e1');

		self::assertSame('/Learniq/default/learning-record-exports/e1.json', $path);

	}//end testFallsBackToTheDefaultTenantFolder()

	/**
	 * An empty owner writes nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyOwnerWritesNothing(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->never())->method('getUserFolder');

		$writer = new LearningRecordBundleWriter(rootFolder: $root, logger: $this->createMock(LoggerInterface::class));

		self::assertNull($writer->write(bundle: ['id' => 'b1'], ownerUid: '', tenantId: 't1', exportId: 'e1'));

	}//end testAnEmptyOwnerWritesNothing()

	/**
	 * A failing file system is logged and reads as no path.
	 *
	 * @return void
	 */
	public function testAFailingFileSystemReturnsNull(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new \RuntimeException('disk full'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$writer = new LearningRecordBundleWriter(rootFolder: $root, logger: $logger);

		self::assertNull($writer->write(bundle: ['id' => 'b1'], ownerUid: 'anna', tenantId: 't1', exportId: 'e1'));

	}//end testAFailingFileSystemReturnsNull()

	/**
	 * The writer on a root folder that serves one user folder.
	 *
	 * @param Folder $folder The user folder.
	 *
	 * @return LearningRecordBundleWriter The writer.
	 */
	private function writer(Folder $folder): LearningRecordBundleWriter {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);

		return new LearningRecordBundleWriter(rootFolder: $root, logger: $this->createMock(LoggerInterface::class));

	}//end writer()
}//end class
