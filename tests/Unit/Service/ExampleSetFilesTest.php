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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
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
		$this->objects     = $this->createMock(originalClassName: ObjectService::class);
		$this->fileService = $this->createMock(originalClassName: FileService::class);
		$this->logger      = $this->createMock(originalClassName: LoggerInterface::class);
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
	private function node(string $name, int $id = 0): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getId')->willReturn($id);
		return $file;
	}//end node()

	/**
	 * Tom's F-gassen certificate as declared, with the field that reads its PDF.
	 *
	 * @return array<string, mixed>
	 */
	private function certificate(): array {
		return [
			'uuid' => 'ee060021-0000-4000-8000-000000000001',
			'schema' => 'credential',
			'fileName' => 'Tom Verbeek - F-gassen categorie 1.pdf',
			'title' => 'F-gassen categorie 1: Tom Verbeek',
			'lines' => ['Geldig tot 30 november 2026'],
			'fileIdField' => 'pdfDocumentRef',
		];
	}//end certificate()

	/**
	 * A loaded certificate row with these fields.
	 *
	 * @param array<string, mixed> $fields The row's data.
	 *
	 * @return ObjectEntity
	 */
	private function certificateRow(array $fields): ObjectEntity {
		$row = new ObjectEntity();
		$row->setObject(array_merge(['id' => 'ee060021-0000-4000-8000-000000000001', 'lifecycle' => 'issued', 'pdfRenderStatus' => 'rendered'], $fields));
		return $row;
	}//end certificateRow()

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
		$this->fileService->method('getFiles')->with('ee010013-0000-4000-8000-000000000147')->willReturn([$this->node(name: 'Ander bestand.pdf')]);
		$this->fileService->expects(self::once())->method('saveFile')->with(
			$row,
			self::callback(callback: static function (FileUpload $upload): bool {
				return $upload->fileName === 'Rapport 1, februari 2026.pdf'
					&& str_starts_with((string)$upload->content, '%PDF-')
					&& str_contains((string)$upload->content, '(Rekenen: 7,9) Tj')
					&& $upload->share === false
					&& $upload->tags === ['example-set'];
			})
		);

		self::assertSame(
			expected: ['added' => 1, 'kept' => 0, 'missing' => 0, 'failed' => 0],
			actual: $this->files()->attach(declarations: [$this->report()])
		);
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
		$this->fileService->method('getFiles')->willReturn([$this->node(name: 'Rapport 1, februari 2026.pdf')]);
		$this->fileService->expects(self::never())->method('saveFile');

		self::assertSame(
			expected: ['added' => 0, 'kept' => 1, 'missing' => 0, 'failed' => 0],
			actual: $this->files()->attach(declarations: [$this->report()])
		);
	}//end testASecondLoadKeepsTheFile()

	/**
	 * A row the import left out, or a declaration without a row or a name, is missing; nothing is written.
	 *
	 * @return void
	 */
	public function testARowThatIsNotThereIsMissing(): void {
		$this->objects->method('find')->willReturnOnConsecutiveCalls(null, self::throwException(exception: new RuntimeException('gone')));
		$this->fileService->expects(self::never())->method('saveFile');

		$incomplete = $this->report();
		unset($incomplete['fileName']);

		self::assertSame(
			expected: ['added' => 0, 'kept' => 0, 'missing' => 3, 'failed' => 0],
			actual: $this->files()->attach(declarations: [$this->report(), $this->report(), $incomplete])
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
		$this->fileService->expects(self::exactly(count: 2))->method('saveFile')->willReturnOnConsecutiveCalls(
			self::throwException(exception: new RuntimeException('not permitted')),
			$this->node(name: 'Schoolgids 2026-2027.pdf')
		);
		$this->logger->expects(self::once())->method('warning');

		$guide = ['uuid' => 'ee01002e-0000-4000-8000-000000000001', 'schema' => 'school-document', 'fileName' => 'Schoolgids 2026-2027.pdf', 'lines' => []];

		self::assertSame(
			expected: ['added' => 1, 'kept' => 0, 'missing' => 0, 'failed' => 1],
			actual: $this->files()->attach(declarations: [$this->report(), $guide])
		);
	}//end testAFailedFileIsLoggedAndTheRestGoOn()
	/**
	 * A declaration with a `fileIdField` writes the kept file's id onto the
	 * row after the file, so the certificate reads its PDF by that id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
	 */
	public function testTheKeptFilesIdIsWrittenOntoTheRow(): void {
		$this->objects->method('find')->willReturn($this->certificateRow(fields: []));
		$this->fileService->method('getFiles')->willReturn([]);
		$this->fileService->expects(self::once())->method('saveFile')->willReturn($this->node(name: 'Tom Verbeek - F-gassen categorie 1.pdf', id: 4711));
		$this->objects->expects(self::once())->method('saveObject')->with(
			self::callback(callback: static function (array $object): bool {
				return $object['pdfDocumentRef'] === '4711'
					&& $object['lifecycle'] === 'issued'
					&& array_key_exists('id', $object) === false;
			}),
			self::callback(callback: static function (ObjectSaveOptions $options): bool {
				return $options->uuid === 'ee060021-0000-4000-8000-000000000001'
					&& $options->target->register === 'learniq'
					&& $options->target->schema === 'credential';
			}),
			false,
			false
		);

		self::assertSame(
			expected: ['added' => 1, 'kept' => 0, 'missing' => 0, 'failed' => 0],
			actual: $this->files()->attach(declarations: [$this->certificate()])
		);
	}//end testTheKeptFilesIdIsWrittenOntoTheRow()

	/**
	 * A second load writes nothing when the row already reads its file's id,
	 * and writes the id again when the row lost it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
	 */
	public function testASecondLoadWritesTheIdOnlyWhenTheRowLostIt(): void {
		$this->objects->method('find')->willReturnOnConsecutiveCalls(
			$this->certificateRow(fields: ['pdfDocumentRef' => '4711']),
			$this->certificateRow(fields: ['pdfDocumentRef' => null])
		);
		$this->fileService->method('getFiles')->willReturn([$this->node(name: 'Tom Verbeek - F-gassen categorie 1.pdf', id: 4711)]);
		$this->fileService->expects(self::never())->method('saveFile');
		$this->objects->expects(self::once())->method('saveObject')->with(
			self::callback(callback: static fn (array $object): bool => $object['pdfDocumentRef'] === '4711')
		);

		self::assertSame(
			expected: ['added' => 0, 'kept' => 2, 'missing' => 0, 'failed' => 0],
			actual: $this->files()->attach(declarations: [$this->certificate(), $this->certificate()])
		);
	}//end testASecondLoadWritesTheIdOnlyWhenTheRowLostIt()

	/**
	 * A declaration without a `fileIdField` never writes onto the row, and a
	 * write that fails counts the file as failed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
	 */
	public function testNoFieldWritesNothingAndAFailedWriteCounts(): void {
		$this->objects->method('find')->willReturn($this->certificateRow(fields: []));
		$this->fileService->method('getFiles')->willReturn([$this->node(name: 'Tom Verbeek - F-gassen categorie 1.pdf', id: 4711)]);
		$this->objects->expects(self::once())->method('saveObject')->willThrowException(new RuntimeException('refused'));
		$this->logger->expects(self::once())->method('warning');

		$plain = $this->certificate();
		unset($plain['fileIdField']);

		self::assertSame(
			expected: ['added' => 0, 'kept' => 1, 'missing' => 0, 'failed' => 1],
			actual: $this->files()->attach(declarations: [$plain, $this->certificate()])
		);
	}//end testNoFieldWritesNothingAndAFailedWriteCounts()
}//end class
