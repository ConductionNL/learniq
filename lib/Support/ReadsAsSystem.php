<?php

/**
 * Learniq read as system
 *
 * Reads one OpenRegister object of a schema without the caller's RBAC and
 * unrendered, so a controller does not need the find options type itself.
 *
 * @category Support
 * @package  OCA\Learniq\Support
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
 * @spec exclude shared lookup helper: it carries the not-found reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * For a class that holds `$this->objectService` and uses {@see FindOrNull}.
 *
 * @spec exclude shared lookup helper: it carries the not-found reading of the callers' own specs and adds no behaviour of its own
 */
trait ReadsAsSystem {

	/**
	 * One object by uuid as an array with its id, or null; read without RBAC and unrendered.
	 *
	 * @param string $register Register slug.
	 * @param string $schema   Schema slug.
	 * @param string $id       The uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException When the id matches more than one object; LookupIntegrityMiddleware answers it.
	 *
	 * @spec exclude shared lookup helper: it carries the not-found reading of the callers' own specs and adds no behaviour of its own
	 */
	private function readRowAsSystem(string $register, string $schema, string $id): ?array {
		$find = fn () => $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: $register, schema: $schema, render: false),
			_rbac: false
		);

		return $this->findRowWithIdOrNull(find: $find, id: $id);
	}//end readRowAsSystem()
}//end trait
