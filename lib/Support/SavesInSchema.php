<?php

/**
 * Learniq save in schema
 *
 * Saves one OpenRegister object into a register and schema, so a controller
 * does not need the object save options and find target types itself.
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
 * @spec exclude shared save helper: it carries the write of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;

/**
 * For a class that holds `$this->objectService`.
 *
 * @spec exclude shared save helper: it carries the write of the callers' own specs and adds no behaviour of its own
 */
trait SavesInSchema {

	/**
	 * Save an object into a register and schema, keeping the caller's RBAC.
	 *
	 * @param array<string, mixed> $object   The object data.
	 * @param string               $register Register slug.
	 * @param string               $schema   Schema slug.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec exclude shared save helper: it carries the write of the callers' own specs and adds no behaviour of its own
	 */
	private function saveInSchema(array $object, string $register, string $schema): ObjectEntity {
		return $this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);
	}//end saveInSchema()

	/**
	 * Save an object into a register and schema without the caller's RBAC.
	 *
	 * @param array<string, mixed> $object   The object data.
	 * @param string               $register Register slug.
	 * @param string               $schema   Schema slug.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec exclude shared save helper: it carries the write of the callers' own specs and adds no behaviour of its own
	 */
	private function saveInSchemaUnchecked(array $object, string $register, string $schema): ObjectEntity {
		return $this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			_rbac: false
		);
	}//end saveInSchemaUnchecked()

	/**
	 * Save an object into a register and schema as the system: no RBAC and no multitenancy.
	 *
	 * @param array<string, mixed> $object   The object data.
	 * @param string               $register Register slug.
	 * @param string               $schema   Schema slug.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec exclude shared save helper: it carries the write of the callers' own specs and adds no behaviour of its own
	 */
	private function saveInSchemaAsSystem(array $object, string $register, string $schema): ObjectEntity {
		return $this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveInSchemaAsSystem()

	/**
	 * Store an object into a register and schema as the system, for a caller that does not need it back.
	 *
	 * @param array<string, mixed> $object   The object data.
	 * @param string               $register Register slug.
	 * @param string               $schema   Schema slug.
	 *
	 * @return void
	 *
	 * @spec exclude shared save helper: it carries the write of the callers' own specs and adds no behaviour of its own
	 */
	private function storeInSchemaAsSystem(array $object, string $register, string $schema): void {
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			_rbac: false,
			_multitenancy: false
		);
	}//end storeInSchemaAsSystem()

	/**
	 * Save an object under a given uuid into a register and schema without the caller's RBAC.
	 *
	 * @param array<string, mixed> $object   The object data.
	 * @param string               $register Register slug.
	 * @param string               $schema   Schema slug.
	 * @param string               $uuid     The object's uuid.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec exclude shared save helper: it carries the write of the callers' own specs and adds no behaviour of its own
	 */
	private function saveInSchemaWithUuidUnchecked(array $object, string $register, string $schema, string $uuid): ObjectEntity {
		return $this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid),
			_rbac: false
		);
	}//end saveInSchemaWithUuidUnchecked()

	/**
	 * Store an object under a given uuid into a register and schema as the system, with no owner.
	 *
	 * @param array<string, mixed> $object   The object data.
	 * @param string               $register Register slug.
	 * @param string               $schema   Schema slug.
	 * @param string               $uuid     The object's uuid.
	 *
	 * @return void
	 *
	 * @spec exclude shared save helper: it carries the write of the callers' own specs and adds no behaviour of its own
	 */
	private function storeUnownedWithUuidAsSystem(array $object, string $register, string $schema, string $uuid): void {
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: $schema),
				uuid: $uuid,
				actor: new SaveActor(unowned: true)
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end storeUnownedWithUuidAsSystem()
}//end trait
