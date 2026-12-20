<?php

/**
 * Learniq ProgrammeRefs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which programme a rolled-up final grade names.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grading/spec.md#requirement-the-final-grade-roll-up-writes-the-programme-it-belongs-to
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

/**
 * Reads programme ids and picks the one a final grade keeps.
 *
 * @spec openspec/specs/grading/spec.md#requirement-the-final-grade-roll-up-writes-the-programme-it-belongs-to
 */
class ProgrammeRefs {

	/**
	 * The programme the plan resolves to, else the one the row already had, else null.
	 *
	 * @param string|null $fromPlan The programme that uses the plan, if any.
	 * @param mixed       $current  The programmeId already on the row, if any.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-the-final-grade-roll-up-writes-the-programme-it-belongs-to
	 */
	public function resolve(?string $fromPlan, mixed $current): ?string {
		if ($fromPlan !== null) {
			return $fromPlan;
		}

		if (is_string($current) === true && $current !== '') {
			return $current;
		}

		return null;
	}//end resolve()

	/**
	 * A programme's id (or uuid) when it is a non-empty string, or null.
	 *
	 * @param mixed $programme The programme row or entity.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/grading/spec.md#requirement-the-final-grade-roll-up-writes-the-programme-it-belongs-to
	 */
	public function idOf(mixed $programme): ?string {
		if (is_array($programme) === false) {
			$programme = $programme->jsonSerialize();
		}

		$id = ($programme['id'] ?? ($programme['uuid'] ?? null));
		if (is_string($id) === true && $id !== '') {
			return $id;
		}

		return null;
	}//end idOf()
}//end class
