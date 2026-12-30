<?php

/**
 * Learniq filtered register rows
 *
 * Reads the rows of one schema of the learniq register without the caller's rights, as arrays, keeping
 * those whose fields hold exactly the filtered values. The using class has an `$objectService` and a
 * `REGISTER` constant.
 *
 * @category Support
 * @package  OCA\Learniq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Support;

trait FilteredRegisterRows {
	/**
	 * The rows of a schema matching the filters, as arrays.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 * @param list<string>         $ids     Restrict to these ids.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, array $filters, array $ids = []): array {
		$config = ['filters' => ['register' => self::REGISTER, 'schema' => $schema] + $filters, 'limit' => 5000];
		if ($ids !== []) {
			$config['ids'] = $ids;
		}

		$rows = [];
		foreach ($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false) as $row) {
			$data = self::rowData(row: $row);
			if (self::matches(data: $data, filters: $filters) === true) {
				$rows[] = $data;
			}
		}

		return $rows;
	}//end rows()

	/**
	 * A found row as an array.
	 *
	 * @param mixed $row An array or a serialisable object.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowData(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		return (array) $row->jsonSerialize();
	}//end rowData()

	/**
	 * Whether a row holds exactly the filtered value in every filtered field.
	 *
	 * @param array<string, mixed> $data    The row.
	 * @param array<string, mixed> $filters The field filters.
	 *
	 * @return bool
	 */
	private static function matches(array $data, array $filters): bool {
		foreach ($filters as $field => $value) {
			if (($data[$field] ?? null) !== $value) {
				return false;
			}
		}

		return true;
	}//end matches()

	/**
	 * The non-empty string values one key holds across rows, in row order.
	 *
	 * @param array<array<string, mixed>> $rows The rows.
	 * @param string                      $key  The key to read.
	 *
	 * @return list<string>
	 */
	private static function filledValues(array $rows, string $key): array {
		$values = [];
		foreach ($rows as $row) {
			$value = $row[$key] ?? null;
			if (is_string($value) === true && $value !== '') {
				$values[] = $value;
			}
		}

		return $values;
	}//end filledValues()
}//end trait
