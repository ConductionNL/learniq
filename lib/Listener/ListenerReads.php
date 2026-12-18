<?php

/**
 * Learniq listener reads
 *
 * The reads an object listener shares: the schema slug of the entity being
 * written, and one object of the learniq register as a row.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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
 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * For a listener that holds `$this->schemaResolver`, `$this->objectService` and `$this->logger`.
 *
 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
 */
trait ListenerReads {

	/**
	 * The schema slug of the entity being written, or '' when it cannot be known.
	 *
	 * Not knowing the schema is not knowing it is ours: never break another
	 * app's writes.
	 *
	 * @param ObjectEntity $entity The object being written.
	 *
	 * @return string
	 *
	 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
	 */
	private function guardSlugOrEmpty(ObjectEntity $entity): string {
		try {
			return (string)$this->schemaResolver->guardSchemaSlug(entity: $entity);
		} catch (Throwable) {
			return '';
		}
	}//end guardSlugOrEmpty()

	/**
	 * One object of a register as a row, with the caller's rights, or null.
	 *
	 * @param string $register Register slug.
	 * @param string $schema   Schema slug.
	 * @param string $id       Object uuid.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
	 */
	private function findRow(string $register, string $schema, string $id): ?array {
		$object = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		if ($object === null) {
			return null;
		}

		return (array)$object->jsonSerialize();
	}//end findRow()

	/**
	 * One object of a register as a row without the caller's RBAC: the check
	 * itself decides, so an unreadable object is refused, not crashed.
	 *
	 * @param string $register Register slug.
	 * @param string $schema   Schema slug.
	 * @param string $id       Object uuid.
	 * @param string $label    The listener's name for the log line.
	 *
	 * @return array<string,mixed>|null The row, or null when it cannot be read.
	 *
	 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
	 */
	private function findRowUnchecked(string $register, string $schema, string $id, string $label): ?array {
		try {
			$object = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema), _rbac: false);
		} catch (Throwable $exception) {
			$this->logger->debug(
				'[' . $label . '] {schema} {id} not readable: {msg}',
				['schema' => $schema, 'id' => $id, 'msg' => $exception->getMessage()]
			);
			return null;
		}

		if ($object === null) {
			return null;
		}

		return (array)$object->jsonSerialize();
	}//end findRowUnchecked()

	/**
	 * One object of a register as a row, read as the system (no RBAC, no tenant
	 * scope), or null when the id is empty or the object is absent.
	 *
	 * @param string $register Register slug.
	 * @param string $schema   Schema slug.
	 * @param string $id       Object uuid.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
	 */
	private function findRowAsSystem(string $register, string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		$object = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: $register, schema: $schema),
			_rbac: false,
			_multitenancy: false
		);
		if ($object === null) {
			return null;
		}

		return $object->jsonSerialize();
	}//end findRowAsSystem()

	/**
	 * Save one object row into a register schema, with the caller's rights.
	 *
	 * @param array<string,mixed> $object   The row to save.
	 * @param string              $register Register slug.
	 * @param string              $schema   Schema slug.
	 *
	 * @return void
	 *
	 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
	 */
	private function saveRow(array $object, string $register, string $schema): void {
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);
	}//end saveRow()

	/**
	 * Save one object row into a register schema as the system (no RBAC, no tenant scope).
	 *
	 * @param array<string,mixed> $object   The row to save.
	 * @param string              $register Register slug.
	 * @param string              $schema   Schema slug.
	 *
	 * @return void
	 *
	 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
	 */
	private function saveRowAsSystem(array $object, string $register, string $schema): void {
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveRowAsSystem()

	/**
	 * Save one object row under a known uuid without the caller's RBAC.
	 *
	 * @param array<string,mixed> $object   The row to save.
	 * @param string              $register Register slug.
	 * @param string              $schema   Schema slug.
	 * @param string              $uuid     The uuid the object is saved under.
	 *
	 * @return void
	 *
	 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
	 */
	private function saveRowWithUuidUnchecked(array $object, string $register, string $schema, string $uuid): void {
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid),
			_rbac: false
		);
	}//end saveRowWithUuidUnchecked()
}//end trait
