<?php

/**
 * Learniq PortalFill
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Fills the empty fields of a stored example portal from its declaration.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * Merges a declared portal into a stored one without replacing anything set.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class PortalFill {

	/**
	 * The stored portal with the declared value in every empty fillable field.
	 *
	 * A field is only set when its value changes, so a portal with nothing to
	 * fill comes back identical.
	 *
	 * @param array<string, mixed> $existing The portal as stored.
	 * @param array<string, mixed> $portal   The declared portal, theme resolved.
	 * @param array<int, string>   $fillable The field names that may be filled.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function filledFields(array $existing, array $portal, array $fillable): array {
		$merged = $existing;
		foreach ($fillable as $key) {
			if (array_key_exists($key, $portal) === false) {
				continue;
			}

			$next = $this->fillValue(current: ($existing[$key] ?? null), declared: $portal[$key]);
			if ($next !== ($existing[$key] ?? null)) {
				$merged[$key] = $next;
			}
		}

		return $merged;
	}//end filledFields()

	/**
	 * The value a field gets: the declared one when the stored one is empty,
	 * key by key for a settings object.
	 *
	 * @param mixed $current  The stored value.
	 * @param mixed $declared The declared value.
	 *
	 * @return mixed
	 */
	private function fillValue(mixed $current, mixed $declared): mixed {
		if ($this->isEmpty(value: $current) === true) {
			return $declared;
		}

		if ($this->areSettingsObjects(current: $current, declared: $declared) === true) {
			foreach ($declared as $key => $value) {
				$current[$key] = $this->fillValue(current: ($current[$key] ?? null), declared: $value);
			}
		}

		return $current;
	}//end fillValue()

	/**
	 * Whether both values are settings objects (keyed arrays), which are
	 * filled key by key; a list is kept whole.
	 *
	 * @param mixed $current  The stored value.
	 * @param mixed $declared The declared value.
	 *
	 * @return bool
	 */
	private function areSettingsObjects(mixed $current, mixed $declared): bool {
		return is_array($current) === true && is_array($declared) === true
			&& array_is_list($current) === false && array_is_list($declared) === false;
	}//end areSettingsObjects()

	/**
	 * Whether a stored value counts as not set.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isEmpty(mixed $value): bool {
		return ($value === null || $value === '' || $value === []);
	}//end isEmpty()
}//end class
