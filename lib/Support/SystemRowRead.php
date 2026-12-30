<?php

/**
 * Learniq read of one learniq object by uuid, as the system.
 *
 * @category Support
 * @package  OCA\Learniq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Support plumbing, not a behavioural requirement: the services
 *       that use it decide who may see the row before they read it.
 */

declare(strict_types=1);

namespace OCA\Learniq\Support;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads one learniq object by uuid, unrendered and without RBAC or
 * multitenancy, as an array with its `id` set. A blank uuid or a missing
 * object reads as null.
 *
 * @spec exclude Support plumbing, not a behavioural requirement.
 */
final class SystemRowRead {
	use FindOrNull;

	private const REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objects OpenRegister object access.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objects,
	) {
	}//end __construct()

	/**
	 * One learniq object by uuid as an array, or null.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec exclude Support plumbing, not a behavioural requirement.
	 */
	public function byId(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		return $this->findRowWithIdOrNull(find: $this->finder(schema: $schema, id: $id), id: $id);
	}//end byId()

	/**
	 * One learniq object by uuid as the array it serialises to, without its
	 * `id` filled in, or null.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec exclude Support plumbing, not a behavioural requirement.
	 */
	public function rowById(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		return $this->findRowOrNull(find: $this->finder(schema: $schema, id: $id));
	}//end rowById()

	/**
	 * The find of one learniq object by uuid, unrendered and as the system.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 *
	 * @return Closure(): mixed
	 */
	private function finder(string $schema, string $id): Closure {
		return fn () => $this->objects->find(
			id: $id,
			options: new ObjectFindOptions(register: self::REGISTER, schema: $schema, render: false),
			_rbac: false,
			_multitenancy: false
		);
	}//end finder()
}//end class
