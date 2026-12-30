<?php

/**
 * Learniq Employer Booking Clock
 *
 * The moment an employer booking request happens, in the course-day zone,
 * read from Nextcloud's clock when one is given and from the system clock
 * otherwise.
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

use DateTimeImmutable;
use DateTimeZone;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The clock employer bookings are stamped and checked against.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */
final class EmployerBookingClock {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory|null $time Nextcloud's clock; the system clock when absent.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?ITimeFactory $time = null,
	) {
	}//end __construct()

	/**
	 * The current moment in the course-day zone.
	 *
	 * @return DateTimeImmutable
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function now(): DateTimeImmutable {
		$zone = new DateTimeZone(EmployerBookingFacts::ZONE);
		if ($this->time === null) {
			return new DateTimeImmutable('now', $zone);
		}

		return (new DateTimeImmutable('@'.$this->time->getTime()))->setTimezone($zone);
	}//end now()

	/**
	 * The current moment as an ATOM timestamp, the form a request's `requestedAt` is stored in.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function stamp(): string {
		return $this->now()->format(DATE_ATOM);
	}//end stamp()
}//end class
