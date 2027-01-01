<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A confirmed company booking asks shillinq for one invoice: the places times
 * the course price excluding VAT, with the course's VAT rate, the company's
 * contact as debtor; the answer's invoice id lands on the booking as
 * invoiceRef with invoiceStatus open.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\BookingInvoiceRequest;
use OCA\Learniq\Service\ShillinqContributionClient;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

// The unit bootstrap does not load every support helper.
require_once __DIR__ . '/../../../Support/CapturingLogger.php';

#[CoversClass(\OCA\Learniq\Service\Portal\BookingInvoiceRequest::class)]
class BookingInvoiceRequestTest extends TestCase {

	/**
	 * The course of the board: 450 excluding 21% VAT.
	 *
	 * @var array<string, mixed>
	 */
	private const COURSE = ['id' => 'course-fgas', 'name' => 'F-gassen', 'price' => ['amount' => 450, 'currency' => 'EUR'], 'vatRate' => 21];

	/**
	 * Shillinq's answer for one raised recipient.
	 *
	 * @var array<string, mixed>
	 */
	private const RAISED = [
		'results' => [
			['index' => 0, 'status' => 'raised', 'invoiceId' => 'inv-1184', 'invoiceNumber' => 'CTB-2026-1A2B3C4D-0001', 'paymentRequestId' => 'pr-1'],
		],
	];

	/**
	 * The raise calls shillinq received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $sent = [];

	/**
	 * The saves, schema and object.
	 *
	 * @var array<int, array{schema: string, uuid: ?string, object: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * The company booking of the board: three places on F-gassen.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private static function booking(array $overrides=[]): array {
		return array_merge(
			[
				'id' => 'bk-1',
				'organisationRef' => 'org-jansen',
				'courseId' => 'course-fgas',
				'bookingLabel' => 'F-gassen: herhaling en examen, donderdag 8 oktober',
				'participantCount' => 3,
				'lifecycle' => 'confirmed',
				'invoiceRef' => null,
			],
			$overrides
		);
	}//end booking()

	/**
	 * The service over a store with the course and the company, a shillinq fake and an administration.
	 *
	 * @param array<string, mixed>      $course        The course row.
	 * @param array<string, mixed>|null $answer        Shillinq's answer, or null to throw.
	 * @param string                    $administration The configured administration.
	 * @param bool                      $available     Whether shillinq is installed.
	 * @param CapturingLogger|null      $logger        The logger.
	 *
	 * @return BookingInvoiceRequest
	 */
	private function service(
		array $course=self::COURSE,
		?array $answer=self::RAISED,
		string $administration='adm-academy',
		bool $available=true,
		?CapturingLogger $logger=null,
	): BookingInvoiceRequest {
		$rows = [
			'course' => [$course],
			'client-organisation' => [
				['id' => 'org-jansen', 'name' => 'Jansen Installatietechniek', 'contactName' => 'Linda de Wit', 'contactEmail' => 'linda@jansen.example'],
			],
			'course-booking' => [
				['id' => 'bk-1122', 'courseName' => 'Waterzijdig inregelen', 'invoiceRef' => 'inv-1122', 'invoiceStatus' => 'open', 'lifecycle' => 'confirmed'],
				['id' => 'bk-paid', 'invoiceRef' => 'inv-1100', 'invoiceStatus' => 'paid', 'lifecycle' => 'confirmed'],
			],
		];
		$objectService = $this->createMock(type: ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options=null) use ($rows): ?ObjectEntity {
				foreach (($rows[(string)$options?->schema] ?? []) as $row) {
					if (($row['id'] ?? null) === $id) {
						return OrEntityFactory::make(data: $row, schema: (string)$options?->schema);
					}
				}

				return null;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options=new ObjectSaveOptions()): ObjectEntity {
				$this->saved[] = ['schema' => (string)$options->target?->schema, 'uuid' => $options->uuid, 'object' => (array)$object];
				return OrEntityFactory::make(data: (array)$object, schema: 'course-booking');
			}
		);

		$shillinq = $this->createMock(type: ShillinqContributionClient::class);
		$shillinq->method('isAvailable')->willReturn($available);
		$shillinq->method('raise')->willReturnCallback(
			function (array $payload) use ($answer): array {
				$this->sent[] = $payload;
				if ($answer === null) {
					throw new RuntimeException('403 Forbidden: payment.request');
				}

				return $answer;
			}
		);

		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($administration);

		return new BookingInvoiceRequest(
			objectService: $objectService,
			shillinq: $shillinq,
			appConfig: $appConfig,
			logger: ($logger ?? new CapturingLogger())
		);
	}//end service()

	/**
	 * Three places at 450 excluding 21% VAT: one call, the company as debtor,
	 * and the invoice id stored with status open.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-three-places-on-f-gassen
	 */
	public function testAConfirmedBookingAsksForOneInvoiceAndKeepsItsReference(): void {
		$ref = $this->service()->requestFor(booking: self::booking());

		$this->assertSame(expected: 'inv-1184', actual: $ref);
		$this->assertCount(expectedCount: 1, haystack: $this->sent);
		$call = $this->sent[0];
		$this->assertSame(
			expected: ['app' => 'learniq', 'type' => 'course-booking', 'register' => 'learniq', 'schema' => 'course-booking', 'id' => 'bk-1'],
			actual: $call['chargeable']
		);
		$this->assertSame(expected: 1350.0, actual: $call['amount']);
		$this->assertSame(expected: 21.0, actual: $call['vatRate']);
		$this->assertSame(expected: 'EUR', actual: $call['currency']);
		$this->assertFalse(condition: $call['voluntary']);
		$this->assertSame(expected: 'adm-academy', actual: $call['administrationId']);
		$this->assertSame(expected: '3 x F-gassen: herhaling en examen, donderdag 8 oktober', actual: $call['description']);
		$this->assertSame(
			expected: [['debtor' => ['name' => 'Jansen Installatietechniek', 'email' => 'linda@jansen.example']]],
			actual: $call['recipients']
		);

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'course-booking', actual: $this->saved[0]['schema']);
		$this->assertSame(expected: 'bk-1', actual: $this->saved[0]['uuid']);
		$this->assertSame(expected: 'inv-1184', actual: $this->saved[0]['object']['invoiceRef']);
		$this->assertSame(expected: 'open', actual: $this->saved[0]['object']['invoiceStatus']);
		$this->assertSame(expected: 3, actual: $this->saved[0]['object']['participantCount']);
	}//end testAConfirmedBookingAsksForOneInvoiceAndKeepsItsReference()

	/**
	 * A received booking, or one that already carries an invoice, asks nothing.
	 *
	 * @return void
	 */
	public function testOnlyAConfirmedBookingWithoutAnInvoiceAsks(): void {
		$service = $this->service();

		$this->assertNull(actual: $service->requestFor(booking: self::booking(overrides: ['lifecycle' => 'received'])));
		$this->assertNull(actual: $service->requestFor(booking: self::booking(overrides: ['invoiceRef' => 'inv-old'])));
		$this->assertNull(actual: $service->requestFor(booking: self::booking(overrides: ['id' => ''])));
		$this->assertNull(actual: $this->service(available: false)->requestFor(booking: self::booking()));
		$this->assertSame(expected: [], actual: $this->sent);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testOnlyAConfirmedBookingWithoutAnInvoiceAsks()

	/**
	 * A course without a price, a company without an e-mail address or a
	 * school without an administration asks nothing.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-no-price-no-invoice
	 */
	public function testNothingIsAskedWithoutAPriceADebtorOrAnAdministration(): void {
		$this->assertNull(actual: $this->service(course: ['id' => 'course-fgas', 'name' => 'F-gassen'])->requestFor(booking: self::booking()));
		$this->assertNull(actual: $this->service(administration: '')->requestFor(booking: self::booking()));
		$this->assertNull(actual: $this->service()->requestFor(booking: self::booking(overrides: ['organisationRef' => 'org-unknown'])));
		$this->assertSame(expected: [], actual: $this->sent);

		$this->assertNull(
			actual: BookingInvoiceRequest::payload(
				booking: self::booking(overrides: ['participantCount' => 0]),
				course: ['price' => ['amount' => 450]],
				company: ['contactEmail' => 'a@b.example'],
				administrationId: 'adm'
			)
		);
	}//end testNothingIsAskedWithoutAPriceADebtorOrAnAdministration()

	/**
	 * A course without a VAT rate sends none, so shillinq invoices it exempt.
	 *
	 * @return void
	 */
	public function testACourseWithoutARateSendsNone(): void {
		$payload = BookingInvoiceRequest::payload(
			booking: self::booking(overrides: ['participantCount' => 1, 'bookingLabel' => null, 'courseName' => 'Waterzijdig inregelen']),
			course: ['price' => ['amount' => 295.5]],
			company: ['contactName' => 'Linda de Wit', 'contactEmail' => 'linda@jansen.example'],
			administrationId: 'adm'
		);

		$this->assertIsArray(actual: $payload);
		$this->assertArrayNotHasKey(key: 'vatRate', array: $payload);
		$this->assertSame(expected: 295.5, actual: $payload['amount']);
		$this->assertSame(expected: '1 x Waterzijdig inregelen', actual: $payload['description']);
		$this->assertSame(expected: 'Linda de Wit', actual: $payload['recipients'][0]['debtor']['name']);
	}//end testACourseWithoutARateSendsNone()

	/**
	 * A refused or skipped raise stores nothing and is logged, never thrown.
	 *
	 * @return void
	 */
	public function testARefusedOrSkippedRaiseStoresNothing(): void {
		$logger = new CapturingLogger();
		$this->assertNull(actual: $this->service(answer: null, logger: $logger)->requestFor(booking: self::booking()));
		$this->assertSame(expected: 'warning', actual: $logger->records[0]['level']);
		$this->assertStringContainsString(needle: '403', haystack: (string)$logger->records[0]['context']['msg']);

		$skipped = [
			'results' => [['index' => 0, 'status' => 'skipped', 'reason' => 'already-raised', 'paymentRequestId' => 'pr-1']],
		];
		$this->assertNull(actual: $this->service(answer: $skipped)->requestFor(booking: self::booking()));
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testARefusedOrSkippedRaiseStoresNothing()

	/**
	 * The company's KvK number goes on the debtor, so shillinq registers the
	 * customer under it and the employer portal lists the invoice; a company
	 * without a valid number is invoiced by name and e-mail address only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-reads-the-invoices-of-her-bookings
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-raise-names-the-companys-kvk-number
	 */
	public function testTheDebtorCarriesTheCompanysKvkNumber(): void {
		$company = ['name' => 'Jansen Installatietechniek', 'contactEmail' => 'linda@jansen.example'];
		$payload = BookingInvoiceRequest::payload(
			booking: self::booking(),
			course: self::COURSE,
			company: array_merge($company, ['kvkNumber' => '1234 5678']),
			administrationId: 'adm-academy'
		);
		$this->assertSame(
			expected: ['name' => 'Jansen Installatietechniek', 'email' => 'linda@jansen.example', 'kvkNumber' => '12345678'],
			actual: $payload['recipients'][0]['debtor']
		);

		$withoutNumber = BookingInvoiceRequest::payload(
			booking: self::booking(),
			course: self::COURSE,
			company: array_merge($company, ['kvkNumber' => 'KVK-12']),
			administrationId: 'adm-academy'
		);
		$this->assertArrayNotHasKey(key: 'kvkNumber', array: $withoutNumber['recipients'][0]['debtor']);
	}//end testTheDebtorCarriesTheCompanysKvkNumber()

	/**
	 * A payment request settled for a booking's invoice.
	 *
	 * @param array<string, mixed> $subject Fields of the subject to change.
	 *
	 * @return array<string, mixed>
	 */
	private static function settled(array $subject=[]): array {
		return [
			'id' => 'pr-1122',
			'settledAt' => '2026-09-24T10:00:00+00:00',
			'subject' => array_merge(
				['app' => 'learniq', 'type' => 'course-booking', 'register' => 'learniq', 'schema' => 'course-booking', 'id' => 'bk-1122'],
				$subject
			),
		];
	}//end settled()

	/**
	 * F-2026-1122 is paid: its booking reads paid, every other field kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-f-2026-1122-is-paid
	 */
	public function testASettledInvoiceMarksItsBookingPaid(): void {
		$this->assertTrue(condition: $this->service()->markPaid(request: self::settled()));

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'course-booking', actual: $this->saved[0]['schema']);
		$this->assertSame(expected: 'bk-1122', actual: $this->saved[0]['uuid']);
		$this->assertSame(expected: 'paid', actual: $this->saved[0]['object']['invoiceStatus']);
		$this->assertSame(expected: 'inv-1122', actual: $this->saved[0]['object']['invoiceRef']);
		$this->assertSame(expected: 'confirmed', actual: $this->saved[0]['object']['lifecycle']);
		$this->assertSame(
			expected: 'bk-1122',
			actual: BookingInvoiceRequest::bookingIdOf(request: self::settled(subject: ['schema' => 'CourseBooking']))
		);
	}//end testASettledInvoiceMarksItsBookingPaid()

	/**
	 * A fee item, another app's subject, an unknown booking or one already
	 * paid changes nothing; a failed save is logged, not thrown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-school-contribution-is-not-a-booking
	 */
	public function testOnlyALearniqCourseBookingIsMarkedPaid(): void {
		$service = $this->service();
		$others  = [['schema' => 'fee-item', 'id' => 'fee-1'], ['app' => 'shillinq'], ['id' => 'bk-unknown'], ['id' => 'bk-paid'], ['id' => '']];
		foreach ($others as $subject) {
			$this->assertFalse(condition: $service->markPaid(request: self::settled(subject: $subject)));
		}

		$this->assertSame(expected: [], actual: $this->saved);
	}//end testOnlyALearniqCourseBookingIsMarkedPaid()
	/**
	 * A failing save on the settled edge is logged and answers false, never throws.
	 *
	 * @return void
	 */
	public function testAFailedPaidSaveIsLoggedNotThrown(): void {
		$objectService = $this->createMock(type: ObjectService::class);
		$objectService->method('find')->willReturn(
			OrEntityFactory::make(data: ['id' => 'bk-1122', 'invoiceStatus' => 'open'], schema: 'course-booking')
		);
		$objectService->method('saveObject')->willThrowException(new RuntimeException('database is locked'));
		$logger  = new CapturingLogger();
		$service = new BookingInvoiceRequest(
			objectService: $objectService,
			shillinq: $this->createMock(type: ShillinqContributionClient::class),
			appConfig: $this->createMock(type: IAppConfig::class),
			logger: $logger
		);

		$this->assertFalse(condition: $service->markPaid(request: self::settled()));
		$this->assertCount(expectedCount: 1, haystack: $logger->records);
		$this->assertSame(expected: 'warning', actual: $logger->records[0]['level']);
		$this->assertSame(
			expected: ['booking' => 'bk-1122', 'msg' => 'database is locked'],
			actual: $logger->records[0]['context']
		);
	}//end testAFailedPaidSaveIsLoggedNotThrown()

	/**
	 * A raised answer without an invoice id counts as nothing raised.
	 *
	 * @return void
	 */
	public function testARaisedAnswerWithoutAnInvoiceIdIsNoInvoice(): void {
		$this->assertNull(
			actual: BookingInvoiceRequest::raisedInvoiceId(result: ['results' => [['status' => 'raised', 'invoiceId' => '  ']]])
		);
		$this->assertSame(
			expected: 'inv-9',
			actual: BookingInvoiceRequest::raisedInvoiceId(result: ['results' => [['status' => 'raised', 'invoiceId' => ' inv-9 ']]])
		);
	}//end testARaisedAnswerWithoutAnInvoiceIdIsNoInvoice()

	/**
	 * A booking and course without any name read as a plain course booking.
	 *
	 * @return void
	 */
	public function testAnUnnamedBookingIsDescribedAsACourseBooking(): void {
		$payload = BookingInvoiceRequest::payload(
			booking: ['id' => 'bk-2', 'participantCount' => 2, 'bookingLabel' => ' ', 'courseName' => null],
			course: ['price' => ['amount' => 100]],
			company: ['name' => 'Jansen', 'contactEmail' => 'a@b.example'],
			administrationId: 'adm-1'
		);

		$this->assertSame(expected: '2 x Course booking', actual: $payload['description']);
		$this->assertSame(expected: 200.0, actual: $payload['amount']);
	}//end testAnUnnamedBookingIsDescribedAsACourseBooking()

	/**
	 * A booking without a course reference reads no course and asks nothing.
	 *
	 * @return void
	 */
	public function testABookingWithoutACourseAsksNothing(): void {
		$logger = new CapturingLogger();

		$this->assertNull(actual: $this->service(logger: $logger)->requestFor(booking: self::booking(overrides: ['courseId' => ''])));
		$this->assertSame(expected: [], actual: $this->sent);
		$this->assertSame(expected: 'info', actual: $logger->records[0]['level']);
	}//end testABookingWithoutACourseAsksNothing()
}//end class
