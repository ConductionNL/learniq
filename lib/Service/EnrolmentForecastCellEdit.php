<?php

/**
 * Learniq enrolment forecast cell edit
 *
 * One edited cell of the rates or the intake of a scenario.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * One edited cell of the rates or the intake of a scenario.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
final class EnrolmentForecastCellEdit {

	/**
	 * Constructor.
	 *
	 * @param string $part   `rates` or `intake`.
	 * @param string $row    The entry's index in the part.
	 * @param string $column The column key.
	 * @param mixed  $value  The new value as sent.
	 */
	public function __construct(
		public readonly string $part,
		public readonly string $row,
		public readonly string $column,
		public readonly mixed $value,
	) {
	}//end __construct()
}//end class
