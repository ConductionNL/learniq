<?php

/**
 * Learniq enrolment forecast part read
 *
 * One part of a scenario to read as a matrix, with the programme names its rows carry.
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
 * One part of a scenario to read as a matrix.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
final class EnrolmentForecastPartRead {

	/**
	 * Constructor.
	 *
	 * @param string                $part           `rates` or `intake`.
	 * @param array<string, string> $programmeNames Programme id => name.
	 */
	public function __construct(
		public readonly string $part,
		public readonly array $programmeNames=[],
	) {
	}//end __construct()
}//end class
