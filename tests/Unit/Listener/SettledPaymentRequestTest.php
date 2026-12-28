<?php

/**
 * Tests for SettledPaymentRequest.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\SettledPaymentRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the SettledPaymentRequest trait.
 */
#[CoversTrait(\OCA\Learniq\Listener\SettledPaymentRequest::class)]
class SettledPaymentRequestTest extends TestCase {

	/**
	 * Build an entity holding the given data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		return (new ObjectEntity())->hydrate(['object' => $data]);
	}//end entity()

	/**
	 * Run the trait method on an event.
	 *
	 * @param ObjectUpdatedEvent $event The event.
	 *
	 * @return array<string, mixed>|null
	 */
	private function settle(ObjectUpdatedEvent $event): ?array {
		$host = new class {
			use SettledPaymentRequest;

			/**
			 * Expose the private method.
			 *
			 * @param ObjectUpdatedEvent $event The event.
			 *
			 * @return array<string, mixed>|null
			 */
			public function call(ObjectUpdatedEvent $event): ?array {
				return $this->settledRequest(event: $event);
			}
		};

		return $host->call($event);
	}//end settle()

	/**
	 * A request that just got a settledAt is returned with its data.
	 *
	 * @return void
	 */
	public function testNewlySettledRequestIsReturned(): void {
		$event = new ObjectUpdatedEvent($this->entity(['settledAt' => '2026-12-01', 'id' => 'r1']), $this->entity(['id' => 'r1']));

		$data = $this->settle($event);

		self::assertIsArray($data);
		self::assertSame('2026-12-01', $data['settledAt']);
		self::assertSame('r1', $data['id']);
	}//end testNewlySettledRequestIsReturned()

	/**
	 * A request that was already settled before is not settled again.
	 *
	 * @return void
	 */
	public function testAlreadySettledRequestIsIgnored(): void {
		$event = new ObjectUpdatedEvent($this->entity(['settledAt' => '2026-12-02']), $this->entity(['settledAt' => '2026-12-01']));

		self::assertNull($this->settle($event));
	}//end testAlreadySettledRequestIsIgnored()

	/**
	 * A request without settledAt is ignored.
	 *
	 * @return void
	 */
	public function testUnsettledRequestIsIgnored(): void {
		$event = new ObjectUpdatedEvent($this->entity(['id' => 'r1']), $this->entity(['id' => 'r1']));

		self::assertNull($this->settle($event));
	}//end testUnsettledRequestIsIgnored()

	/**
	 * With no previous version the first settledAt counts.
	 *
	 * @return void
	 */
	public function testNoOldObjectCountsAsNewlySettled(): void {
		$event = new ObjectUpdatedEvent($this->entity(['settledAt' => '2026-12-01']), null);

		$data = $this->settle($event);

		self::assertIsArray($data);
		self::assertSame('2026-12-01', $data['settledAt']);
	}//end testNoOldObjectCountsAsNewlySettled()
}//end class
