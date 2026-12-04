<?php

/**
 * Learniq example set file list.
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

/**
 * A descriptor's file list (`x-example-files`) apart from what the import reads.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */
final class ExampleSetFileList {

	/**
	 * The descriptor key that lists a set's files.
	 */
	public const KEY = 'x-example-files';

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data The descriptor.
	 */
	public function __construct(
		private readonly array $data,
	) {
	}//end __construct()

	/**
	 * The file declarations; none when the descriptor lists none.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public function declared(): array {
		$declared = ($this->data[self::KEY] ?? []);
		if (is_array($declared) === false) {
			return [];
		}

		return array_values(array_filter($declared, 'is_array'));
	}//end declared()

	/**
	 * The descriptor without its file list, as the import reads it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public function descriptor(): array {
		$data = $this->data;
		unset($data[self::KEY]);
		return $data;
	}//end descriptor()
}//end class
