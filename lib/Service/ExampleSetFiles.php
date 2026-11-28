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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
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
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */
class ExampleSetFiles {

	/**
	 * The descriptor key that lists a set's files.
	 */
	public const KEY = 'x-example-files';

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
	 * The descriptor without its file list, as the import reads it.
	 *
	 * @param array<string, mixed> $data The descriptor.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public static function withoutFiles(array $data): array {
		unset($data[self::KEY]);
		return $data;
	}//end withoutFiles()

	/**
	 * The file declarations of a descriptor; none when it lists none.
	 *
	 * @param array<string, mixed> $data The descriptor.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public static function declaredIn(array $data): array {
		$declared = ($data[self::KEY] ?? []);
		if (is_array($declared) === false) {
			return [];
		}

		return array_values(array_filter($declared, 'is_array'));
	}//end declaredIn()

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
	 */
	private function attachOne(array $declaration): string {
		$uuid     = (string)($declaration['uuid'] ?? '');
		$schema   = (string)($declaration['schema'] ?? '');
		$fileName = (string)($declaration['fileName'] ?? '');
		if ($uuid === '' || $schema === '' || $fileName === '') {
			return 'missing';
		}

		try {
			$row = $this->objects->find(
				id: $uuid,
				options: new ObjectFindOptions(register: (string)($declaration['register'] ?? self::REGISTER), schema: $schema, render: false, audit: false),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return 'missing';
		}

		if ($row === null) {
			return 'missing';
		}

		try {
			if ($this->holds(uuid: $uuid, fileName: $fileName) === true) {
				return 'kept';
			}

			$lines = array_map('strval', array_values((array)($declaration['lines'] ?? [])));
			$this->fileService->saveFile(
				objectEntity: $row,
				upload: new FileUpload(
					fileName: $fileName,
					content: ExamplePdf::fromLines(title: (string)($declaration['title'] ?? pathinfo($fileName, PATHINFO_FILENAME)), lines: $lines),
					share: false,
					tags: [self::TAG]
				)
			);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[ExampleSetFiles] could not attach {file} to {uuid}: {msg}',
				['file' => $fileName, 'uuid' => $uuid, 'msg' => $exception->getMessage()]
			);
			return 'failed';
		}

		return 'added';
	}//end attachOne()

	/**
	 * Whether the row already holds a file of this name.
	 *
	 * @param string $uuid     The row's uuid.
	 * @param string $fileName The file's name.
	 *
	 * @return bool
	 */
	private function holds(string $uuid, string $fileName): bool {
		foreach ($this->fileService->getFiles(object: $uuid) as $node) {
			if ($node instanceof File && $node->getName() === $fileName) {
				return true;
			}
		}

		return false;
	}//end holds()
}//end class
