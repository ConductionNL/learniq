<?php

/**
 * Learniq ReadableObject
 *
 * Reads one object of the learniq register as the caller, for a controller
 * that answers not-found when the caller may not read it.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared lookup helper: it carries the not-found reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Throwable;

/**
 * An object the caller may read, as an array, or null. The using class holds
 * `$objectService` (ObjectService).
 *
 * @spec exclude shared lookup helper: it carries the not-found reading of the callers' own specs and adds no behaviour of its own
 */
trait ReadableObject {

	/**
	 * An object the caller may read, as an array, or null: for an empty id,
	 * and for any failure to read it.
	 *
	 * @param string $id     The uuid.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readable(string $id, string $schema): ?array {
		if ($id === '') {
			return null;
		}

		try {
			$object = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: 'learniq', schema: $schema));
		} catch (Throwable $exception) {
			return null;
		}

		return $object?->jsonSerialize();
	}//end readable()
}//end trait
