<?php

/**
 * Learniq example set files.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Attaches the files a set declares to the rows it loaded.
 *
 * A descriptor lists its files under `x-example-files`: per file the row's
 * `uuid` and `schema`, the `fileName`, and a `title` and `lines` the PDF is
 * written from. A row that already holds a file of that name keeps it, so a
 * second load adds nothing. A row the import left out is counted as missing,
 * and a file that cannot be kept is logged and counted; the set itself stays
 * loaded either way.
 *
 * A declaration may name a `fileIdField`: the row's property that reads the
 * file by its id (a certificate's `pdfDocumentRef`). The file's id is only
 * known once the file is kept, so it is written onto the row after the file,
 * and again on a later load when the row lost it.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
 */
class ExampleSetFiles {

	/**
	 * The register a declaration names when it names none.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The tag every attached file carries, so it reads as example data.
	 */
	private const TAG = 'example-set';

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objects     Finds the loaded row.
	 * @param FileService     $fileService Lists and keeps the row's files.
	 * @param LoggerInterface $logger      Logs a file that could not be kept.
	 */
	public function __construct(
		private readonly ObjectService $objects,
		private readonly FileService $fileService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Attach every declared file that its row does not hold yet.
	 *
	 * @param array<int, array<string, mixed>> $declarations The set's file declarations.
	 *
	 * @return array{added: int, kept: int, missing: int, failed: int}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public function attach(array $declarations): array {
		$counts = ['added' => 0, 'kept' => 0, 'missing' => 0, 'failed' => 0];
		foreach ($declarations as $declaration) {
			$counts[$this->attachOne(declaration: $declaration)]++;
		}

		return $counts;
	}//end attach()

	/**
	 * Attach one declared file.
	 *
	 * @param array<string, mixed> $declaration The row, the file's name, title and lines.
	 *
	 * @return string `added`, `kept`, `missing` or `failed`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
	 */
	private function attachOne(array $declaration): string {
		$uuid     = (string)($declaration['uuid'] ?? '');
		$schema   = (string)($declaration['schema'] ?? '');
		$fileName = (string)($declaration['fileName'] ?? '');
		if ($uuid === '' || $schema === '' || $fileName === '') {
			return 'missing';
		}

		$register = (string)($declaration['register'] ?? self::REGISTER);
		$row      = $this->rowOf(uuid: $uuid, options: new ObjectFindOptions(register: $register, schema: $schema, render: false, audit: false));
		if ($row === null) {
			return 'missing';
		}

		try {
			$file   = $this->heldFile(uuid: $uuid, fileName: $fileName);
			$status = 'kept';
			if ($file === null) {
				$file   = $this->keep(row: $row, declaration: $declaration, fileName: $fileName);
				$status = 'added';
			}

			$this->writeFileId(row: $row, declaration: $declaration, file: $file);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[ExampleSetFiles] could not attach {file} to {uuid}: {msg}',
				['file' => $fileName, 'uuid' => $uuid, 'msg' => $exception->getMessage()]
			);
			return 'failed';
		}

		return $status;
	}//end attachOne()

	/**
	 * The loaded row, or null when the import left it out.
	 *
	 * @param string            $uuid    The row's uuid.
	 * @param ObjectFindOptions $options Its register and schema.
	 *
	 * @return ObjectEntity|null
	 */
	private function rowOf(string $uuid, ObjectFindOptions $options): ?ObjectEntity {
		try {
			return $this->objects->find(id: $uuid, options: $options, _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return null;
		}
	}//end rowOf()

	/**
	 * Keep the declared file on the row, written from its title and lines.
	 *
	 * @param ObjectEntity         $row         The loaded row.
	 * @param array<string, mixed> $declaration The file's declaration.
	 * @param string               $fileName    The file's name.
	 *
	 * @return File The kept file.
	 *
	 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
	 */
	private function keep(ObjectEntity $row, array $declaration, string $fileName): File {
		$lines = array_map('strval', array_values((array)($declaration['lines'] ?? [])));
		$title = (string)($declaration['title'] ?? pathinfo($fileName, PATHINFO_FILENAME));

		return $this->fileService->saveFile(
			objectEntity: $row,
			upload: new FileUpload(
				fileName: $fileName,
				content: (new ExamplePdf())->fromLines(title: $title, lines: $lines),
				share: false,
				tags: [self::TAG]
			)
		);
	}//end keep()

	/**
	 * Write the file's id onto the row's `fileIdField`, when the declaration
	 * names one and the row does not read that id yet.
	 *
	 * @param ObjectEntity         $row         The loaded row.
	 * @param array<string, mixed> $declaration The file's declaration.
	 * @param File                 $file        The row's file.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
	 */
	private function writeFileId(ObjectEntity $row, array $declaration, File $file): void {
		$field  = trim((string)($declaration['fileIdField'] ?? ''));
		$data   = $row->getObject();
		$fileId = (string)$file->getId();
		if ($field === '' || (string)($data[$field] ?? '') === $fileId) {
			return;
		}

		$data[$field] = $fileId;
		unset($data['@self'], $data['id']);
		$this->objects->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: (string)($declaration['register'] ?? self::REGISTER), schema: (string)$declaration['schema']),
				uuid: (string)$declaration['uuid']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end writeFileId()

	/**
	 * The row's file of this name, or null when it holds none.
	 *
	 * @param string $uuid     The row's uuid.
	 * @param string $fileName The file's name.
	 *
	 * @return File|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-school-documents-on-the-portal/tasks.md#task-T6
	 */
	private function heldFile(string $uuid, string $fileName): ?File {
		foreach ($this->fileService->getFiles(object: $uuid) as $node) {
			if ($node instanceof File && $node->getName() === $fileName) {
				return $node;
			}
		}

		return null;
	}//end heldFile()
}//end class
