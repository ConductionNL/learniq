<?php

/**
 * Learniq EmployerBookingRestampJob
 *
 * Re-derives the bookings EmployerBookingCascade buffered during a request:
 * by booking, or every booking a person is on (employer-portal-audience).
 *
 * @category BackgroundJob
 * @package  OCA\Learniq\BackgroundJob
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
 */

declare(strict_types=1);

namespace OCA\Learniq\BackgroundJob;

use OCA\Learniq\Kernel\Contracts\EmployerBookingProjectionInterface;
use OCA\Learniq\Service\Portal\BookingInvoiceRequest;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Re-derives the buffered bookings once each.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
 */
class EmployerBookingRestampJob extends ForwardedJob {

	/**
	 * Constructor.
	 *
	 * @param ActorForwarding $forwarding Clock, session, user manager and tenant context.
	 * @param LoggerInterface           $log          Logger.
	 * @param EmployerBookingProjectionInterface $projection   Re-derives one booking.
	 * @param BookingInvoiceRequest|null $invoices Asks shillinq for a confirmed booking's invoice.
	 *
	 * @return void
	 */
	public function __construct(
		ActorForwarding $forwarding,
		private readonly LoggerInterface $log,
		private readonly EmployerBookingProjectionInterface $projection,
		private readonly ?BookingInvoiceRequest $invoices=null,
	) {
		parent::__construct(forwarding: $forwarding, logger: $log);
	}//end __construct()

	/**
	 * Re-derive each buffered booking once.
	 *
	 * @param DeferredListenerContext $context The buffered entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-booking-tells-the-employer-what-still-waits-for-her
	 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
	 */
	protected function runDeferred(DeferredListenerContext $context): void {
		try {
			foreach (array_keys($this->bookings(entries: $context->getEntries())) as $bookingId) {
				$stored = $this->projection->project(bookingId: (string)$bookingId);
				// A booking that is now confirmed asks shillinq for its invoice once;
				// one that asked before carries the reference and asks nothing.
				if ($stored !== null && $this->invoices !== null) {
					$this->invoices->requestFor(booking: $stored);
				}
			}
		} catch (Throwable $exception) {
			$this->log->warning('[EmployerBookingRestampJob] A booking could not be re-derived: {msg}', ['msg' => $exception->getMessage()]);
		}
	}//end runDeferred()

	/**
	 * The booking ids the entries name, directly or through a person's enrolments.
	 *
	 * @param array<int, array<string, mixed>> $entries The buffered entries.
	 *
	 * @return array<string, true>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function bookings(array $entries): array {
		$ids = [];
		foreach ($entries as $entry) {
			$booking = (string)($entry['bookingRef'] ?? '');
			if ($booking !== '') {
				$ids[$booking] = true;
				continue;
			}

			$learner = (string)($entry['learnerRef'] ?? '');
			if ($learner === '') {
				continue;
			}

			foreach ($this->projection->many(schema: 'enrolment', filters: ['learnerRef' => $learner]) as $enrolment) {
				$ref = (string)($enrolment['bookingRef'] ?? '');
				if ($ref !== '') {
					$ids[$ref] = true;
				}
			}
		}

		return $ids;
	}//end bookings()
}//end class
