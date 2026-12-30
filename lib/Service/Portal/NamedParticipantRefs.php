<?php

/**
 * Learniq Named Participant References
 *
 * The three references that name one of a company's people on a booking:
 * the company, the booking and the participant's learner profile.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

/**
 * An immutable set of references.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */
final class NamedParticipantRefs {

	/**
	 * Constructor.
	 *
	 * @param string $organisationRef The company, from the claim.
	 * @param string $bookingId       The booking.
	 * @param string $learnerRef      The learner profile of the participant.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $organisationRef,
		public readonly string $bookingId,
		public readonly string $learnerRef,
	) {
	}//end __construct()
}//end class
