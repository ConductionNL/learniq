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
 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-confirmed-booking-asks-shillinq-for-its-invoice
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
use PHPUnit\Framework\TestCase;
use RuntimeException;

// The unit bootstrap does not load every support helper.
require_once __DIR__ . '/../../../Support/CapturingLogger.php';

/**
 * @covers \OCA\Learniq\Service\Portal\BookingInvoiceRequest
 */
class BookingInvoiceRequestTest extends TestCase {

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
		array $course=['id' => 'course-fgas', 'name' => 'F-gassen', 'price' => ['amount' => 450, 'currency' => 'EUR'], 'vatRate' => 21],
		?array $answer=['results' => [['index' => 0, 'status' => 'raised', 'invoiceId' => 'inv-1184', 'invoiceNumber' => 'CTB-2026-1A2B3C4D-0001', 'paymentRequestId' => 'pr-1']]],
		string $administration='adm-academy',
		bool $available=true,
		?CapturingLogger $logger=null,
	): BookingInvoiceRequest {
		$rows = [
			'course' => [$course],
			'client-organisation' => [['id' => 'org-jansen', 'name' => 'Jansen Installatietechniek', 'contactName' => 'Linda de Wit', 'contactEmail' => 'linda@jansen.example']],
		];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options=null) use ($rows): ?ObjectEntity {
				foreach (($rows[(string)$options?->schema] ?? []) as $row) {
					if (($row['id'] ?? null) === $id) {
						return OrEntityFactory::make($row, (string)$options?->schema);
					}
				}

				return null;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options=new ObjectSaveOptions()): ObjectEntity {
				$this->saved[] = ['schema' => (string)$options->target?->schema, 'uuid' => $options->uuid, 'object' => (array)$object];
				return OrEntityFactory::make((array)$object, 'course-booking');
			}
		);

		$shillinq = $this->createMock(ShillinqContributionClient::class);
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

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($administration);

		return new BookingInvoiceRequest($objectService, $shillinq, $appConfig, ($logger ?? new CapturingLogger()));
	}//end service()

	/**
	 * Three places at 450 excluding 21% VAT: one call, the company as debtor,
	 * and the invoice id stored with status open.
	 *
	 * @return void
	 */
	public function testAConfirmedBookingAsksForOneInvoiceAndKeepsItsReference(): void {
		$ref = $this->service()->requestFor(self::booking());

		$this->assertSame('inv-1184', $ref);
		$this->assertCount(1, $this->sent);
		$call = $this->sent[0];
		$this->assertSame(['app' => 'learniq', 'type' => 'course-booking', 'register' => 'learniq', 'schema' => 'course-booking', 'id' => 'bk-1'], $call['chargeable']);
		$this->assertSame(1350.0, $call['amount']);
		$this->assertSame(21.0, $call['vatRate']);
		$this->assertSame('EUR', $call['currency']);
		$this->assertFalse($call['voluntary']);
		$this->assertSame('adm-academy', $call['administrationId']);
		$this->assertSame('3 x F-gassen: herhaling en examen, donderdag 8 oktober', $call['description']);
		$this->assertSame([['debtor' => ['name' => 'Jansen Installatietechniek', 'email' => 'linda@jansen.example']]], $call['recipients']);

		$this->assertCount(1, $this->saved);
		$this->assertSame('course-booking', $this->saved[0]['schema']);
		$this->assertSame('bk-1', $this->saved[0]['uuid']);
		$this->assertSame('inv-1184', $this->saved[0]['object']['invoiceRef']);
		$this->assertSame('open', $this->saved[0]['object']['invoiceStatus']);
		$this->assertSame(3, $this->saved[0]['object']['participantCount']);
	}//end testAConfirmedBookingAsksForOneInvoiceAndKeepsItsReference()

	/**
	 * A received booking, or one that already carries an invoice, asks nothing.
	 *
	 * @return void
	 */
	public function testOnlyAConfirmedBookingWithoutAnInvoiceAsks(): void {
		$service = $this->service();

		$this->assertNull($service->requestFor(self::booking(['lifecycle' => 'received'])));
		$this->assertNull($service->requestFor(self::booking(['invoiceRef' => 'inv-old'])));
		$this->assertNull($service->requestFor(self::booking(['id' => ''])));
		$this->assertNull($this->service(available: false)->requestFor(self::booking()));
		$this->assertSame([], $this->sent);
		$this->assertSame([], $this->saved);
	}//end testOnlyAConfirmedBookingWithoutAnInvoiceAsks()

	/**
	 * A course without a price, a company without an e-mail address or a
	 * school without an administration asks nothing.
	 *
	 * @return void
	 */
	public function testNothingIsAskedWithoutAPriceADebtorOrAnAdministration(): void {
		$this->assertNull($this->service(course: ['id' => 'course-fgas', 'name' => 'F-gassen'])->requestFor(self::booking()));
		$this->assertNull($this->service(administration: '')->requestFor(self::booking()));
		$this->assertNull($this->service()->requestFor(self::booking(['organisationRef' => 'org-unknown'])));
		$this->assertSame([], $this->sent);

		$this->assertNull(BookingInvoiceRequest::payload(self::booking(['participantCount' => 0]), ['price' => ['amount' => 450]], ['contactEmail' => 'a@b.example'], 'adm'));
	}//end testNothingIsAskedWithoutAPriceADebtorOrAnAdministration()

	/**
	 * A course without a VAT rate sends none, so shillinq invoices it exempt.
	 *
	 * @return void
	 */
	public function testACourseWithoutARateSendsNone(): void {
		$payload = BookingInvoiceRequest::payload(
			self::booking(['participantCount' => 1, 'bookingLabel' => null, 'courseName' => 'Waterzijdig inregelen']),
			['price' => ['amount' => 295.5]],
			['contactName' => 'Linda de Wit', 'contactEmail' => 'linda@jansen.example'],
			'adm'
		);

		$this->assertIsArray($payload);
		$this->assertArrayNotHasKey('vatRate', $payload);
		$this->assertSame(295.5, $payload['amount']);
		$this->assertSame('1 x Waterzijdig inregelen', $payload['description']);
		$this->assertSame('Linda de Wit', $payload['recipients'][0]['debtor']['name']);
	}//end testACourseWithoutARateSendsNone()

	/**
	 * A refused or skipped raise stores nothing and is logged, never thrown.
	 *
	 * @return void
	 */
	public function testARefusedOrSkippedRaiseStoresNothing(): void {
		$logger = new CapturingLogger();
		$this->assertNull($this->service(answer: null, logger: $logger)->requestFor(self::booking()));
		$this->assertSame('warning', $logger->records[0]['level']);
		$this->assertStringContainsString('403', (string)$logger->records[0]['context']['msg']);

		$skipped = ['results' => [['index' => 0, 'status' => 'skipped', 'reason' => 'already-raised', 'paymentRequestId' => 'pr-1']]];
		$this->assertNull($this->service(answer: $skipped)->requestFor(self::booking()));
		$this->assertSame([], $this->saved);
	}//end testARefusedOrSkippedRaiseStoresNothing()
}//end class
