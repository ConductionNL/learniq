<?php

/**
 * Tests for ExampleSetFiles.
 *
 * @category Test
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExampleSetFiles;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A load attaches each declared file once, to the row it names.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */
final class ExampleSetFilesTest extends TestCase {

	/**
	 * Finds the rows.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * Lists and keeps the files.
	 *
	 * @var FileService&MockObject
	 */
	private FileService&MockObject $fileService;

	/**
	 * Logs a failure.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects     = $this->createMock(ObjectService::class);
		$this->fileService = $this->createMock(FileService::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The step under test.
	 *
	 * @return ExampleSetFiles
	 */
	private function files(): ExampleSetFiles {
		return new ExampleSetFiles(objects: $this->objects, fileService: $this->fileService, logger: $this->logger);
	}//end files()

	/**
	 * Vera's report card as declared.
	 *
	 * @return array<string, mixed>
	 */
	private function report(): array {
		return [
			'uuid' => 'ee010013-0000-4000-8000-000000000147',
			'schema' => 'report-card',
			'fileName' => 'Rapport 1, februari 2026.pdf',
			'title' => 'Rapport 1, februari 2026: Vera Hulstkamp',
			'lines' => ['Rekenen: 7,9'],
		];
	}//end report()

	/**
	 * A file node of this name.
	 *
	 * @param string $name The file's name.
	 *
	 * @return File
	 */
	private function node(string $name): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		return $file;
	}//end node()

	/**
	 * A row without the file gets the PDF under the declared name, tagged as example data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-load-attaches-the-report-pdfs-and-the-school-guide
	 */
	public function testARowWithoutTheFileGetsThePdf(): void {
		$row = new ObjectEntity();
		$this->objects->method('find')->willReturn($row);
		$this->fileService->method('getFiles')->with('ee010013-0000-4000-8000-000000000147')->willReturn([$this->node('Ander bestand.pdf')]);
		$this->fileService->expects(self::once())->method('saveFile')->with(
			$row,
			self::callback(static function (FileUpload $upload): bool {
				return $upload->fileName === 'Rapport 1, februari 2026.pdf'
					&& str_starts_with((string)$upload->content, '%PDF-')
					&& str_contains((string)$upload->content, '(Rekenen: 7,9) Tj')
					&& $upload->share === false
					&& $upload->tags === ['example-set'];
			})
		);

		self::assertSame(['added' => 1, 'kept' => 0, 'missing' => 0, 'failed' => 0], $this->files()->attach(declarations: [$this->report()]));
	}//end testARowWithoutTheFileGetsThePdf()

	/**
	 * A second load keeps the file the row already holds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-second-load-adds-no-file
	 */
	public function testASecondLoadKeepsTheFile(): void {
		$this->objects->method('find')->willReturn(new ObjectEntity());
		$this->fileService->method('getFiles')->willReturn([$this->node('Rapport 1, februari 2026.pdf')]);
		$this->fileService->expects(self::never())->method('saveFile');

		self::assertSame(['added' => 0, 'kept' => 1, 'missing' => 0, 'failed' => 0], $this->files()->attach(declarations: [$this->report()]));
	}//end testASecondLoadKeepsTheFile()

	/**
	 * A row the import left out, or a declaration without a row or a name, is missing; nothing is written.
	 *
	 * @return void
	 */
	public function testARowThatIsNotThereIsMissing(): void {
		$this->objects->method('find')->willReturnOnConsecutiveCalls(null, self::throwException(new RuntimeException('gone')));
		$this->fileService->expects(self::never())->method('saveFile');

		$incomplete = $this->report();
		unset($incomplete['fileName']);

		self::assertSame(
			['added' => 0, 'kept' => 0, 'missing' => 3, 'failed' => 0],
			$this->files()->attach(declarations: [$this->report(), $this->report(), $incomplete])
		);
	}//end testARowThatIsNotThereIsMissing()

	/**
	 * A file that cannot be kept is logged and counted; the next one is still attached.
	 *
	 * @return void
	 */
	public function testAFailedFileIsLoggedAndTheRestGoOn(): void {
		$this->objects->method('find')->willReturn(new ObjectEntity());
		$this->fileService->method('getFiles')->willReturn([]);
		$this->fileService->expects(self::exactly(2))->method('saveFile')->willReturnOnConsecutiveCalls(
			self::throwException(new RuntimeException('not permitted')),
			$this->node('Schoolgids 2026-2027.pdf')
		);
		$this->logger->expects(self::once())->method('warning');

		$guide = ['uuid' => 'ee01002e-0000-4000-8000-000000000001', 'schema' => 'school-document', 'fileName' => 'Schoolgids 2026-2027.pdf', 'lines' => []];

		self::assertSame(['added' => 1, 'kept' => 0, 'missing' => 0, 'failed' => 1], $this->files()->attach(declarations: [$this->report(), $guide]));
	}//end testAFailedFileIsLoggedAndTheRestGoOn()

	/**
	 * The declarations are read from the descriptor's own key, and the import's copy is without it.
	 *
	 * @return void
	 */
	public function testTheDeclarationsLiveUnderTheirOwnKey(): void {
		$data = ['x-openregister' => ['type' => 'profile'], ExampleSetFiles::KEY => [$this->report(), 'not a declaration']];

		self::assertSame([$this->report()], ExampleSetFiles::declaredIn(data: $data));
		self::assertSame([], ExampleSetFiles::declaredIn(data: ['x-openregister' => []]));
		self::assertSame(['x-openregister' => ['type' => 'profile']], ExampleSetFiles::withoutFiles(data: $data));
	}//end testTheDeclarationsLiveUnderTheirOwnKey()
}//end class
