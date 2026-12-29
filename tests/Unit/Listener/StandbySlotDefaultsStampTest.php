<?php

/**
 * Learniq StandbySlotDefaultsStamp unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/timetabling/spec.md#requirement-a-coordinator-plans-standby-hours
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\CallerTenantResolverInterface;
use OCA\Learniq\Listener\SchoolYearClock;
use OCA\Learniq\Listener\StandbySlotDefaultsStamp;
use OCA\Learniq\Service\Calendar\SchoolYear;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A new standby slot is valid for the school year it is made in, and carries the writer's tenant.
 */
class StandbySlotDefaultsStampTest extends TestCase {

	/**
	 * 29 December 2026, noon UTC: inside the school year that starts on 1 August 2026.
	 */
	private const NOW = 1798545600;

	/**
	 * Build the listener for a caller.
	 *
	 * @param string|null $slug     The schema the resolver reports, or null to make it throw.
	 * @param boolean     $signedIn Whether a user is signed in.
	 *
	 * @return StandbySlotDefaultsStamp
	 */
	private function stamp(?string $slug = 'standby-slot', bool $signedIn = true): StandbySlotDefaultsStamp {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolver::class);
		if ($slug === null) {
			$resolver->method('guardSchemaSlug')->willThrowException(exception: new RuntimeException(message: 'no schema'));
		} else {
			$resolver->method('guardSchemaSlug')->willReturn(value: $slug);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn(value: $user);

		$tenants = $this->createMock(originalClassName: CallerTenantResolverInterface::class);
		$tenants->method('resolve')->willReturn(value: 'tenant-a');

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(value: self::NOW);

		return new StandbySlotDefaultsStamp(
			schemaResolver: $resolver,
			calendar: new SchoolYearClock(schoolYear: new SchoolYear(), timeFactory: $time),
			userSession: $session,
			tenants: $tenants,
		);
	}//end stamp()

	/**
	 * A create event for a slot.
	 *
	 * @param array<string,mixed> $slot The slot as written.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function create(array $slot): ObjectCreatingEvent {
		return new ObjectCreatingEvent(object: OrEntityFactory::make(data: $slot, schema: 'standby-slot'));
	}//end create()

	/**
	 * A slot without dates or tenant gets the school year around today and the caller's tenant.
	 *
	 * @return void
	 */
	public function testABareSlotGetsTheSchoolYearAndTheTenant(): void {
		$event = $this->create(slot: ['id' => 'slot-1']);

		$this->stamp()->handle(event: $event);

		$data = $event->getModifiedData();
		self::assertSame(expected: '2026-08-01', actual: $data['validFrom']);
		self::assertSame(expected: '2027-07-31', actual: $data['validUntil']);
		self::assertSame(expected: 'tenant-a', actual: $data['tenant_id']);
	}//end testABareSlotGetsTheSchoolYearAndTheTenant()

	/**
	 * Dates and tenant the writer supplied are kept; blank ones count as missing.
	 *
	 * @return void
	 */
	public function testSuppliedValuesAreKeptAndBlanksAreFilled(): void {
		$event = $this->create(slot: ['id' => 'slot-1', 'validFrom' => '2026-09-14', 'validUntil' => '   ', 'tenant_id' => 'tenant-b']);

		$this->stamp()->handle(event: $event);

		$data = $event->getModifiedData();
		self::assertArrayNotHasKey(key: 'validFrom', array: $data);
		self::assertArrayNotHasKey(key: 'tenant_id', array: $data);
		self::assertSame(expected: '2027-07-31', actual: $data['validUntil']);
	}//end testSuppliedValuesAreKeptAndBlanksAreFilled()

	/**
	 * A system write without a signed-in user gets no tenant, but still gets its dates.
	 *
	 * @return void
	 */
	public function testASystemWriteGetsNoTenant(): void {
		$event = $this->create(slot: ['id' => 'slot-1']);

		$this->stamp(signedIn: false)->handle(event: $event);

		$data = $event->getModifiedData();
		self::assertArrayNotHasKey(key: 'tenant_id', array: $data);
		self::assertSame(expected: '2026-08-01', actual: $data['validFrom']);
	}//end testASystemWriteGetsNoTenant()

	/**
	 * Other schemas, an unresolvable schema and update events are left alone.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndEventsAreLeftAlone(): void {
		$other = $this->create(slot: ['id' => 'x']);
		$this->stamp(slug: 'course')->handle(event: $other);
		self::assertSame(expected: [], actual: $other->getModifiedData());

		$unresolved = $this->create(slot: ['id' => 'y']);
		$this->stamp(slug: null)->handle(event: $unresolved);
		self::assertSame(expected: [], actual: $unresolved->getModifiedData());

		$update = new ObjectUpdatingEvent(
			newObject: OrEntityFactory::make(data: ['id' => 'z'], schema: 'standby-slot'),
			oldObject: OrEntityFactory::make(data: ['id' => 'z'], schema: 'standby-slot')
		);
		$this->stamp()->handle(event: $update);
		self::assertSame(expected: [], actual: $update->getModifiedData());
	}//end testOtherSchemasAndEventsAreLeftAlone()

	/**
	 * A stopped event is not stamped.
	 *
	 * @return void
	 */
	public function testAStoppedEventIsNotStamped(): void {
		$event = $this->create(slot: ['id' => 'slot-1']);
		$event->stopPropagation();

		$this->stamp()->handle(event: $event);

		self::assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAStoppedEventIsNotStamped()
}//end class
