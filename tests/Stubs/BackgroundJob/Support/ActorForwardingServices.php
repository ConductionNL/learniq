<?php

/**
 * Minimal ActorForwardingServices stub for Learniq unit tests (canonical: openregister lib/BackgroundJob/Support).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\Deferral\DeferredEntryStore;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The services an ActorForwardedJob runs with; parameter names match canonical.
 */
final class ActorForwardingServices {

	/**
	 * @param IUserSession                 $userSession  Session to impersonate on / restore.
	 * @param IUserManager                 $userManager  Resolver for the captured user id.
	 * @param OrganisationServiceInterface $organisation Active-organisation resolver.
	 * @param LoggerInterface              $logger       PSR logger.
	 * @param DeferredEntryStore|null      $entryStore   Store of oversized entries.
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IUserManager $userManager,
		public readonly OrganisationServiceInterface $organisation,
		public readonly LoggerInterface $logger,
		public readonly ?DeferredEntryStore $entryStore = null,
	) {
	}//end __construct()
}//end class
