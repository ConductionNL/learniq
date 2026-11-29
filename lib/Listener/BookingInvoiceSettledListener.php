<?php

/**
 * Learniq Booking Invoice Settled Listener
 *
 * Marks a company's course booking `paid` when shillinq reports the invoice of
 * that booking settled (academy-invoices-on-the-portal T3). Learniq raised the
 * invoice with the booking as the chargeable (BookingInvoiceRequest), so the
 * PaymentRequest's subject names the booking; the signal is the same settled
 * edge ShillinqContributionSettledListener keys on (SettledPaymentRequest). BootListenerRegistrar
 * narrows the subscription to register `shillinq`, schema `PaymentRequest`.
 *
 * ADR-031 legitimate exception: a cross-app write no schema expression can make.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Service\Portal\BookingInvoiceRequest;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Hands shillinq's settled booking invoices to BookingInvoiceRequest::markPaid().
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
 */
class BookingInvoiceSettledListener implements IEventListener {
	use SettledPaymentRequest;

	/**
	 * Constructor.
	 *
	 * @param BookingInvoiceRequest $bookingInvoices Marks the booking paid; never throws.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly BookingInvoiceRequest $bookingInvoices,
	) {
	}//end __construct()

	/**
	 * Mark the booking paid on the settled edge of its invoice's payment request.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness: the employer pays on the portal
	 * and the booking is read straight back. Bounded: it acts only on the one
	 * save that first stamps settledAt, and reads and saves one booking.
	 *
	 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectUpdatedEvent === false) {
			return;
		}

		$request = $this->settledRequest(event: $event);
		if ($request !== null) {
			$this->bookingInvoices->markPaid(request: $request);
		}
	}//end handle()
}//end class
