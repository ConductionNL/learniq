<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shillinq's settled edge of a booking invoice's payment request reaches
 * BookingInvoiceRequest::markPaid() once; any other update does not.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\BookingInvoiceSettledListener;
use OCA\Learniq\Service\Portal\BookingInvoiceRequest;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Listener\BookingInvoiceSettledListener::class)]
class BookingInvoiceSettledListenerTest extends TestCase {

	/**
	 * An update of shillinq payment request pr-1122 for booking bk-1122.
	 *
	 * @param array<string, mixed> $old Fields before.
	 * @param array<string, mixed> $new Fields after.
	 *
	 * @return ObjectUpdatedEvent
	 */
	private static function update(array $old, array $new): ObjectUpdatedEvent {
		$request = [
			'id' => 'pr-1122',
			'subject' => ['app' => 'learniq', 'type' => 'course-booking', 'register' => 'learniq', 'schema' => 'course-booking', 'id' => 'bk-1122'],
		];

		return new ObjectUpdatedEvent(
			OrEntityFactory::make(data: array_merge($request, $new), schema: 'PaymentRequest', register: 'shillinq'),
			OrEntityFactory::make(data: array_merge($request, $old), schema: 'PaymentRequest', register: 'shillinq')
		);
	}//end update()

	/**
	 * Only the settled edge reaches markPaid, with the request after the update.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-f-2026-1122-is-paid
	 */
	public function testTheSettledEdgeOfABookingInvoiceMarksItPaid(): void {
		$marked = [];
		$bookings = $this->createMock(type: BookingInvoiceRequest::class);
		$bookings->method('markPaid')->willReturnCallback(
			function (array $request) use (&$marked): bool {
				$marked[] = $request['subject']['id'] . '@' . $request['settledAt'];
				return true;
			}
		);
		$listener = new BookingInvoiceSettledListener(bookingInvoices: $bookings);
		$settled = ['settledAt' => '2026-09-24T10:00:00+00:00'];

		$listener->handle(event: self::update(old: [], new: $settled));
		$listener->handle(event: self::update(old: $settled, new: $settled));
		$listener->handle(event: self::update(old: [], new: ['state' => 'captured']));
		$listener->handle(event: new ObjectCreatedEvent(OrEntityFactory::make(data: $settled, schema: 'PaymentRequest', register: 'shillinq')));

		$this->assertSame(expected: ['bk-1122@2026-09-24T10:00:00+00:00'], actual: $marked);
	}//end testTheSettledEdgeOfABookingInvoiceMarksItPaid()

	/**
	 * An update without a stored side counts as settled now, when the request carries settledAt.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutAStoredSideIsTheSettledEdge(): void {
		$marked = [];
		$bookings = $this->createMock(type: BookingInvoiceRequest::class);
		$bookings->method('markPaid')->willReturnCallback(
			function (array $request) use (&$marked): bool {
				$marked[] = $request['settledAt'];
				return true;
			}
		);

		(new BookingInvoiceSettledListener(bookingInvoices: $bookings))->handle(
			event: new ObjectUpdatedEvent(OrEntityFactory::make(data: ['id' => 'pr-1', 'settledAt' => '2026-09-25T09:00:00+00:00'], schema: 'PaymentRequest', register: 'shillinq'))
		);

		$this->assertSame(expected: ['2026-09-25T09:00:00+00:00'], actual: $marked);
	}//end testAnUpdateWithoutAStoredSideIsTheSettledEdge()
}//end class
