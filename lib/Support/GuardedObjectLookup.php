<?php

/**
 * Learniq guarded object lookup
 *
 * Reads one OpenRegister object of the learniq register by uuid and answers a
 * read failure as a 502, so a controller needs neither the object finder
 * options nor the catch-all itself.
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
 * @spec exclude shared lookup helper: it carries the not-found and 502 reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * For a class that holds `$this->objectService` and uses {@see FindOrNull}.
 *
 * @spec exclude shared lookup helper: it carries the not-found and 502 reading of the callers' own specs and adds no behaviour of its own
 */
trait GuardedObjectLookup {

	/**
	 * Resolve an object of the learniq register by UUID.
	 *
	 * @param string $id     UUID of the object.
	 * @param string $schema Schema slug.
	 *
	 * @return array<string, mixed>|null Null when no such object exists.
	 *
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException When the id matches more than one object; LookupIntegrityMiddleware answers it.
	 *
	 * @spec exclude shared lookup helper: it carries the not-found and 502 reading of the callers' own specs and adds no behaviour of its own
	 */
	private function resolveObject(string $id, string $schema): ?array {
		$object = $this->findOrNull(
			find: fn () => $this->objectService->find(id: $id, options: new ObjectFindOptions(register: 'learniq', schema: $schema))
		);
		if ($object === null) {
			return null;
		}

		return $this->toArray(object: $object);
	}//end resolveObject()

	/**
	 * Normalise an ObjectService result (array or ObjectEntity) to a plain array, `[]` for anything else.
	 *
	 * @param mixed $object The result row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec exclude shared lookup helper: it carries the not-found and 502 reading of the callers' own specs and adds no behaviour of its own
	 */
	private function toArray($object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$row = $object->jsonSerialize();
			if (is_array($row) === true) {
				return $row;
			}
		}

		return [];
	}//end toArray()

	/**
	 * The object, null when it does not exist, or a 502 when it could not be read.
	 *
	 * @param string $itemId     UUID of the object.
	 * @param string $itemSchema Schema slug.
	 *
	 * @return array<string, mixed>|JSONResponse|null
	 *
	 * @throws MultipleObjectsReturnedException When the id matches more than one object; LookupIntegrityMiddleware answers it.
	 *
	 * @spec exclude shared lookup helper: it carries the not-found and 502 reading of the callers' own specs and adds no behaviour of its own
	 */
	private function itemOrBadGateway(string $itemId, string $itemSchema): array|JSONResponse|null {
		try {
			return $this->resolveObject(id: $itemId, schema: $itemSchema);
		} catch (MultipleObjectsReturnedException $exception) {
			throw $exception;
		} catch (Throwable) {
			return new JSONResponse(
				data: ['error' => 'Failed to resolve the requested item'],
				statusCode: Http::STATUS_BAD_GATEWAY
			);
		}
	}//end itemOrBadGateway()
}//end trait
