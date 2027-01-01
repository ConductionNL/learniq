<?php

/**
 * Minimal OrganisationDriftLog stub for Learniq unit tests (canonical: openregister lib/BackgroundJob/Support).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\OrganisationServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * Holds what the canonical drift log logs the active-organisation drift with.
 */
final class OrganisationDriftLog {

	/**
	 * @param OrganisationServiceInterface $organisation Active-organisation resolver.
	 * @param LoggerInterface              $logger       PSR logger.
	 */
	public function __construct(
		private readonly OrganisationServiceInterface $organisation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
