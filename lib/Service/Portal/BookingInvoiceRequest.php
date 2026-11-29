<?php

/**
 * Learniq Booking Invoice Request
 *
 * Asks shillinq for the invoice of a company's confirmed course booking. Shillinq
 * owns the invoice (academy-invoices-on-the-portal, design.md); learniq hands it
 * the booking and the price through shillinq's contribution raise
 * (extracurricular-fee-to-shillinq v1 with the optional vatRate of
 * shillinq's contribution-vat-rate) and keeps only the answer: the invoice's
 * reference and its status on the booking.
 *
 * The amount is the course price excluding VAT times the places booked, with the
 * course's VAT rate. The company is the debtor, through its contact person's
 * e-mail address. A booking without a price, a company without an e-mail
 * address or a school without a shillinq administration asks for nothing; the
 * booking then stays without an invoice, so the administration's list of
 * invoices needing attention can show it (T3).
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\ContributionRaiser;
use OCA\Learniq\Service\ShillinqContributionClient;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Raises one shillinq invoice per confirmed booking and stores its reference.
 *
 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
 */
class BookingInvoiceRequest {

	private const REGISTER = 'learniq';
	private const BOOKING_SCHEMA = 'course-booking';

	/**
	 * Constructor.
	 *
	 * @param ObjectService              $objectService Reads the course and the company, stores the answer.
	 * @param ShillinqContributionClient $shillinq      Shillinq's raise service, duck-typed.
	 * @param IAppConfig                 $appConfig     The school's shillinq administration.
	 * @param LoggerInterface            $logger        Says why a booking asked for nothing.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly ShillinqContributionClient $shillinq,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Ask shillinq for the invoice of a confirmed booking that has none yet.
	 *
	 * Never throws: a booking whose invoice cannot be asked for is logged and
	 * left without one, and the next re-derivation of the booking asks again.
	 *
	 * @param array<string, mixed> $booking The stored booking, with its id.
	 *
	 * @return string|null The invoice reference stored on the booking, or null when nothing was raised.
	 *
	 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
	 */
	public function requestFor(array $booking): ?string {
		$bookingId = (string)($booking['id'] ?? '');
		if ($bookingId === '' || self::wantsInvoice(booking: $booking) === false || $this->shillinq->isAvailable() === false) {
			return null;
		}

		try {
			$payload = self::payload(
				booking: $booking,
				course: ($this->row(schema: 'course', id: (string)($booking['courseId'] ?? '')) ?? []),
				company: ($this->row(schema: 'client-organisation', id: (string)($booking['organisationRef'] ?? '')) ?? []),
				administrationId: $this->appConfig->getValueString(AppIdentity::APP_ID, ContributionRaiser::ADMINISTRATION_KEY, '')
			);
			if ($payload === null) {
				$this->logger->info(
					'[BookingInvoiceRequest] Booking {booking} has no price, no company e-mail address or no shillinq administration; no invoice asked.',
					['booking' => $bookingId]
				);
				return null;
			}

			$invoiceId = self::raisedInvoiceId(result: $this->shillinq->raise(payload: $payload));
			if ($invoiceId === null) {
				$this->logger->warning('[BookingInvoiceRequest] Shillinq raised no invoice for booking {booking}.', ['booking' => $bookingId]);
				return null;
			}

			$this->store(booking: $booking, invoiceId: $invoiceId);

			return $invoiceId;
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[BookingInvoiceRequest] The invoice of booking {booking} could not be asked: {msg}',
				['booking' => $bookingId, 'msg' => $exception->getMessage()]
			);
			return null;
		}//end try
	}//end requestFor()

	/**
	 * Whether a booking is confirmed and has no invoice yet.
	 *
	 * @param array<string, mixed> $booking The booking.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
	 */
	public static function wantsInvoice(array $booking): bool {
		return ($booking['lifecycle'] ?? '') === 'confirmed' && trim((string)($booking['invoiceRef'] ?? '')) === '';
	}//end wantsInvoice()

	/**
	 * The raise call for one booking, or null when it cannot be invoiced.
	 *
	 * @param array<string, mixed> $booking          The booking, with its id.
	 * @param array<string, mixed> $course           The booked course.
	 * @param array<string, mixed> $company          The company that booked.
	 * @param string               $administrationId The school's shillinq administration.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
	 */
	public static function payload(array $booking, array $course, array $company, string $administrationId): ?array {
		$places = (int)($booking['participantCount'] ?? 0);
		$price  = (float)($course['price']['amount'] ?? 0);
		$email  = trim((string)($company['contactEmail'] ?? ''));
		if ($places < 1 || $price <= 0.0 || $email === '' || trim($administrationId) === '') {
			return null;
		}

		$payload = [
			'chargeable' => [
				'app' => AppIdentity::APP_ID,
				'type' => self::BOOKING_SCHEMA,
				'register' => self::REGISTER,
				'schema' => self::BOOKING_SCHEMA,
				'id' => (string)$booking['id'],
			],
			'kind' => 'other',
			'description' => sprintf('%d x %s', $places, self::label(booking: $booking, course: $course)),
			'amount' => round(($price * $places), 2),
			'currency' => (string)($course['price']['currency'] ?? 'EUR'),
			'voluntary' => false,
			'administrationId' => trim($administrationId),
			'language' => 'nl',
			'recipients' => [
				['debtor' => ['name' => self::debtorName(company: $company), 'email' => $email]],
			],
		];

		$vatRate = ($course['vatRate'] ?? null);
		if (is_numeric($vatRate) === true && (float)$vatRate > 0.0) {
			$payload['vatRate'] = (float)$vatRate;
		}

		return $payload;
	}//end payload()

	/**
	 * The invoice id shillinq answered for the one recipient, or null.
	 *
	 * @param array<string, mixed> $result The raise answer.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
	 */
	public static function raisedInvoiceId(array $result): ?string {
		$first = ($result['results'][0] ?? []);
		if (is_array($first) === false || ($first['status'] ?? '') !== 'raised') {
			return null;
		}

		$invoiceId = trim((string)($first['invoiceId'] ?? ''));
		if ($invoiceId === '') {
			return null;
		}

		return $invoiceId;
	}//end raisedInvoiceId()

	/**
	 * The line text: the booking's course and days, else the course's name.
	 *
	 * @param array<string, mixed> $booking The booking.
	 * @param array<string, mixed> $course  The course.
	 *
	 * @return string
	 */
	private static function label(array $booking, array $course): string {
		foreach ([($booking['bookingLabel'] ?? null), ($booking['courseName'] ?? null), ($course['name'] ?? null)] as $candidate) {
			$text = trim((string)$candidate);
			if ($text !== '') {
				return $text;
			}
		}

		return 'Course booking';
	}//end label()

	/**
	 * Who the invoice is addressed to: the company, for its contact person.
	 *
	 * @param array<string, mixed> $company The company.
	 *
	 * @return string
	 */
	private static function debtorName(array $company): string {
		$name = trim((string)($company['name'] ?? ''));
		if ($name !== '') {
			return $name;
		}

		return trim((string)($company['contactName'] ?? ''));
	}//end debtorName()

	/**
	 * One row by id, read as the system, or null.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws Throwable When OpenRegister cannot be read.
	 */
	private function row(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		$found = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: self::REGISTER, schema: $schema),
			_rbac: false,
			_multitenancy: false
		);
		$row = $found?->jsonSerialize();
		if (is_array($row) === false) {
			return null;
		}

		return $row;
	}//end row()

	/**
	 * Store the invoice reference and its first status on the booking.
	 *
	 * @param array<string, mixed> $booking   The booking, with its id.
	 * @param string               $invoiceId The invoice shillinq raised.
	 *
	 * @return void
	 *
	 * @throws Throwable When OpenRegister cannot be written.
	 */
	private function store(array $booking, string $invoiceId): void {
		$this->objectService->saveObject(
			object: array_merge($booking, ['invoiceRef' => $invoiceId, 'invoiceStatus' => 'open']),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::BOOKING_SCHEMA),
				uuid: (string)$booking['id']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end store()
}//end class
