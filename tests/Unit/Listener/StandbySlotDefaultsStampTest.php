<?php

/**
 * A new standby slot gets the school year as its validity and the caller's tenant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-the-school-year-starts-on-the-day-the-school-sets
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Listener;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\CallerTenantResolverInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\SchoolYearClock;
use OCA\Learniq\Listener\StandbySlotDefaultsStamp;
use OCA\Learniq\Service\Calendar\SchoolYear;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Listener\StandbySlotDefaultsStamp::class)]
class StandbySlotDefaultsStampTest extends TestCase {

	/**
	 * A stamp on 2026-12-15 for the given schema and user.
	 *
	 * @param string|null $schema The schema slug the resolver gives; null makes it throw.
	 * @param bool        $signedIn Whether a user is signed in.
	 *
	 * @return StandbySlotDefaultsStamp
	 */
	private function stamp(?string $schema='standby-slot', bool $signedIn=true): StandbySlotDefaultsStamp {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		if ($schema === null) {
			$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('no mapper'));
		} else {
			$resolver->method('guardSchemaSlug')->willReturn($schema);
		}

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn((new DateTimeImmutable('2026-12-15T12:00:00+00:00'))->getTimestamp());

		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$tenants = $this->createMock(originalClassName: CallerTenantResolverInterface::class);
		$tenants->method('resolve')->willReturn('tenant-1');

		return new StandbySlotDefaultsStamp($resolver, new SchoolYearClock(new SchoolYear(), $time), $session, $tenants);
	}//end stamp()

	/**
	 * A standby slot without validity or tenant gets the school year around today and the caller's tenant.
	 *
	 * @return void
	 */
	public function testANewSlotGetsTheSchoolYearAndTheTenant(): void {
		$event = new ObjectCreatingEvent(OrEntityFactory::make(['id' => 's1'], 'standby-slot'));

		$this->stamp()->handle($event);

		$this->assertSame(
			['validFrom' => '2026-08-01', 'validUntil' => '2027-07-31', 'tenant_id' => 'tenant-1'],
			$event->getModifiedData()
		);
	}//end testANewSlotGetsTheSchoolYearAndTheTenant()

	/**
	 * Values the caller already gave, or an earlier listener set, are kept; blank ones are filled.
	 *
	 * @return void
	 */
	public function testGivenValuesAreKept(): void {
		$event = new ObjectCreatingEvent(OrEntityFactory::make(['id' => 's1', 'validFrom' => '2026-09-01', 'validUntil' => '  '], 'standby-slot'));
		$event->setModifiedData(['tenant_id' => 'earlier']);

		$this->stamp()->handle($event);

		$this->assertSame(['tenant_id' => 'earlier', 'validUntil' => '2027-07-31'], $event->getModifiedData());
	}//end testGivenValuesAreKept()

	/**
	 * Without a signed-in user no tenant is stamped.
	 *
	 * @return void
	 */
	public function testNoTenantIsStampedWithoutAUser(): void {
		$event = new ObjectCreatingEvent(OrEntityFactory::make(['id' => 's1'], 'standby-slot'));

		$this->stamp(signedIn: false)->handle($event);

		$this->assertSame(['validFrom' => '2026-08-01', 'validUntil' => '2027-07-31'], $event->getModifiedData());
	}//end testNoTenantIsStampedWithoutAUser()

	/**
	 * Other schemas, a schema that cannot be resolved, a stopped event and other events are left alone.
	 *
	 * @return void
	 */
	public function testOtherWritesAreLeftAlone(): void {
		$other = new ObjectCreatingEvent(OrEntityFactory::make(['id' => 's1'], 'grade-entry'));
		$this->stamp(schema: 'grade-entry')->handle($other);
		$this->assertSame([], $other->getModifiedData());

		$unknown = new ObjectCreatingEvent(OrEntityFactory::make(['id' => 's1'], 'standby-slot'));
		$this->stamp(schema: null)->handle($unknown);
		$this->assertSame([], $unknown->getModifiedData());

		$stopped = new ObjectCreatingEvent(OrEntityFactory::make(['id' => 's1'], 'standby-slot'));
		$stopped->stopPropagation();
		$this->stamp()->handle($stopped);
		$this->assertSame([], $stopped->getModifiedData());

		$update = new ObjectUpdatingEvent(OrEntityFactory::make(['id' => 's1'], 'standby-slot'), null);
		$this->stamp()->handle($update);
		$this->assertSame([], $update->getModifiedData());
	}//end testOtherWritesAreLeftAlone()
}//end class
