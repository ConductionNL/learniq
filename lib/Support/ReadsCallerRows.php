<?php

/**
 * ReadsCallerRows: the rows of a register schema the caller may read.
 *
 * `ObjectService::findAll()` applies the caller's own rights, so a controller using this trait answers only what the caller could read.
 * The using class declares `REGISTER` and `LIMIT` constants and an `$objectService` property.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\Learniq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared read helper: it carries the row reading of its callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Support;

/**
 * Reads rows as the caller.
 */
trait ReadsCallerRows {

	/**
	 * Every row of a schema the caller may read.
	 *
	 * @param string               $schema  The schema.
	 * @param array<string,string> $filters Extra filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function read(string $schema, array $filters): array {
		$rows = $this->objectService->findAll(
			[
				'filters' => ['register' => self::REGISTER, 'schema' => $schema] + $filters,
				'limit' => self::LIMIT,
			]
		);

		return array_map(static fn (mixed $row): array => (new EntityRow())->asArray(row: $row), $rows);
	}//end read()
}//end trait
