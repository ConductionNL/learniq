<?php

/**
 * Learniq Plain Rows
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One way to turn an object OpenRegister found into a plain array, shared by the First today readers.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

trait PlainRows {

	/**
	 * A found object as a plain array, or null when it is neither an array nor serialisable to one.
	 *
	 * @param mixed $object An entity or an array, as findAll returns them.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
	 */
	private function plainRow(mixed $object): ?array {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$object = $object->jsonSerialize();
		}

		if (is_array($object) === true) {
			return $object;
		}

		return null;
	}//end plainRow()
}//end trait
