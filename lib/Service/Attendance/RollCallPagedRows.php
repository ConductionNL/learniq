<?php

/**
 * Learniq Roll Call Paged Rows
 *
 * One OpenRegister read of the rows whose field is one of many values, read
 * whole: an IN filter per chunk of values, each chunk paged until a short
 * page, so a read over a whole school's groups or pupils is never cut at the
 * row cap.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads every row of a schema whose field is one of the given values, chunked and paged.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
 */
final class RollCallPagedRows {

	/**
	 * Values per IN filter.
	 */
	private const MAX_IN_VALUES = 200;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 * @param int           $cap           Rows per page; a chunk's first page is asked as one read with this cap.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly int $cap,
	) {
	}//end __construct()

	/**
	 * The rows of a schema whose field is one of the values, as OpenRegister returns them.
	 *
	 * Every read passes `_rbac: false`, as every roll-call read does.
	 *
	 * @param array<string, mixed> $scope   The register and schema filters.
	 * @param string               $field   The field the values are matched on.
	 * @param list<string>         $values  The wanted values.
	 * @param array<string, mixed> $filters Further filters.
	 *
	 * @return list<mixed>
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 */
	public function read(array $scope, string $field, array $values, array $filters): array {
		$rows = [];
		foreach (array_chunk($values, self::MAX_IN_VALUES) as $chunk) {
			$offset = 0;
			do {
				$config = ['filters' => array_merge($scope, [$field => $chunk], $filters), 'limit' => $this->cap];
				if ($offset > 0) {
					$config['offset'] = $offset;
				}

				$page   = array_values($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false));
				$rows   = array_merge($rows, $page);
				$full   = count($page) >= $this->cap;
				$offset += $this->cap;
			} while ($full === true);
		}

		return $rows;
	}//end read()
}//end class
