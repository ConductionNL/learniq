<?php

/**
 * Tests for StandbySlotDefaultsStamp.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/school-structure/spec.md#requirement-the-school-year-starts-on-the-day-the-school-sets
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\CallerTenantResolverInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\SchoolYearClock;
use OCA\Learniq\Listener\StandbySlotDefaultsStamp;
use OCA\Learniq\Service\Calendar\SchoolYear;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A new standby slot without validity or tenant gets the school year and the planner's tenant.
 *
 * @covers \OCA\Learniq\Listener\StandbySlotDefaultsStamp
 */
class StandbySlotDefaultsStampTest extends TestCase {

	/**
	 * The listener over fixed doubles; "now" is 29 Dec 2026, in school year 2026-2027.
	 *
	 * @param string|RuntimeException $slug The schema slug the resolver answers, or an exception it throws.
	 * @param boolean                 $user Whether a planner is signed in.
	 *
	 * @return StandbySlotDefaultsStamp
	 */
	private function stamp(string|RuntimeException $slug='standby-slot', bool $user=true): StandbySlotDefaultsStamp {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		if ($slug instanceof RuntimeException) {
			$resolver->method('guardSchemaSlug')->willThrowException(exception: $slug);
		} else {
			$resolver->method('guardSchemaSlug')->willReturn(value: $slug);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$planner = null;
		if ($user === true) {
			$planner = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn(value: $planner);

		$tenants = $this->createMock(originalClassName: CallerTenantResolverInterface::class);
		$tenants->method('resolve')->willReturn(value: 'tenant-a');

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(value: (int)strtotime('2026-12-29T10:00:00+00:00'));

		return new StandbySlotDefaultsStamp(
			schemaResolver: $resolver,
			calendar: new SchoolYearClock(schoolYear: new SchoolYear(), timeFactory: $time),
			userSession: $session,
			tenants: $tenants,
		);
	}//end stamp()

	/**
	 * A creating event for a slot with these fields.
	 *
	 * @param array<string, mixed> $slot The slot.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function creating(array $slot): ObjectCreatingEvent {
		return new ObjectCreatingEvent(object: OrEntityFactory::make(data: $slot, schema: 'standby-slot'));
	}//end creating()

	/**
	 * A slot without validity and tenant gets the current school year and the planner's tenant.
	 *
	 * @return void
	 */
	public function testAnEmptySlotGetsTheSchoolYearAndTheTenant(): void {
		$event = $this->creating(slot: ['id' => 's-1']);

		$this->stamp()->handle(event: $event);

		$this->assertSame(
			expected: ['validFrom' => '2026-08-01', 'validUntil' => '2027-07-31', 'tenant_id' => 'tenant-a'],
			actual: $event->getModifiedData()
		);
	}//end testAnEmptySlotGetsTheSchoolYearAndTheTenant()

	/**
	 * Values the slot already carries are never overwritten; a blank string counts as missing.
	 *
	 * @return void
	 */
	public function testFilledFieldsAreKeptAndBlankOnesAreFilled(): void {
		$event = $this->creating(slot: ['id' => 's-1', 'validFrom' => '2026-10-01', 'validUntil' => '  ', 'tenant_id' => 'tenant-z']);

		$this->stamp()->handle(event: $event);

		$this->assertSame(expected: ['validUntil' => '2027-07-31'], actual: $event->getModifiedData());
	}//end testFilledFieldsAreKeptAndBlankOnesAreFilled()

	/**
	 * Without a signed-in planner only the validity is filled.
	 *
	 * @return void
	 */
	public function testWithoutAPlannerNoTenantIsStamped(): void {
		$event = $this->creating(slot: ['id' => 's-1']);

		$this->stamp(user: false)->handle(event: $event);

		$this->assertSame(expected: ['validFrom' => '2026-08-01', 'validUntil' => '2027-07-31'], actual: $event->getModifiedData());
	}//end testWithoutAPlannerNoTenantIsStamped()

	/**
	 * Another schema, a failing resolver, a stopped event and a foreign event type are all left alone.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndEventsAreLeftAlone(): void {
		$other = $this->creating(slot: ['id' => 's-1']);
		$this->stamp(slug: 'room')->handle(event: $other);
		$this->assertSame(expected: [], actual: $other->getModifiedData());

		$failing = $this->creating(slot: ['id' => 's-1']);
		$this->stamp(slug: new RuntimeException(message: 'no schema'))->handle(event: $failing);
		$this->assertSame(expected: [], actual: $failing->getModifiedData());

		$stopped = $this->creating(slot: ['id' => 's-1']);
		$stopped->stopPropagation();
		$this->stamp()->handle(event: $stopped);
		$this->assertSame(expected: [], actual: $stopped->getModifiedData());

		$this->stamp()->handle(event: new Event());
		$this->addToAssertionCount(count: 1);
	}//end testOtherSchemasAndEventsAreLeftAlone()
}//end class
