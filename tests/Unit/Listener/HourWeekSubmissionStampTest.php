<?php

/**
 * Learniq HourWeekSubmissionStamp tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\HourWeekSubmissionStamp;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A week of hours is stamped from its placement, or refused with a reason.
 */
#[CoversClass(\OCA\Learniq\Listener\HourWeekSubmissionStamp::class)]
class HourWeekSubmissionStampTest extends TestCase {

	private const PLACEMENT_ID = 'placement-1';

	private const PLACEMENT = [
		'id'         => self::PLACEMENT_ID,
		'learnerRef' => 'learner-9',
		'tenant_id'  => 'tenant-3',
	];

	private const DAY = [
		'date'         => '2026-03-03',
		'startTime'    => '08:00',
		'endTime'      => '12:30',
		'breakMinutes' => 30,
	];

	/**
	 * A week with a valid day is stamped and its hours are totalled from the day.
	 *
	 * @return void
	 */
	public function testCreateStampsLearnerTenantSubmitterAndHours(): void {
		$event = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'isoWeek' => '2026-W10', 'days' => [self::DAY]]);
		$this->listener([self::PLACEMENT])->handle($event);

		$data = $event->getModifiedData();
		self::assertFalse($event->isPropagationStopped());
		self::assertSame('learner-9', $data['learnerRef']);
		self::assertSame('tenant-3', $data['tenant_id']);
		self::assertSame('learner-9', $data['submittedBy']);
		self::assertNotSame('', $data['submittedAt']);
		self::assertSame(4.0, (float)$data['hoursSubmitted']);
		self::assertSame('2026-03-03', $data['days'][0]['date']);
	}//end testCreateStampsLearnerTenantSubmitterAndHours()

	/**
	 * A submittedAt the caller sent is kept.
	 *
	 * @return void
	 */
	public function testGivenSubmittedAtIsKept(): void {
		$event = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'hoursSubmitted' => 8, 'submittedAt' => '2026-03-09T10:00:00+00:00']);
		$this->listener([self::PLACEMENT])->handle($event);

		self::assertSame('2026-03-09T10:00:00+00:00', $event->getModifiedData()['submittedAt']);
	}//end testGivenSubmittedAtIsKept()

	/**
	 * A week without days but with a numeric total is accepted as it is.
	 *
	 * @return void
	 */
	public function testTotalWithoutDaysIsAccepted(): void {
		$event = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'hoursSubmitted' => 32]);
		$this->listener([self::PLACEMENT])->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertArrayNotHasKey('days', $event->getModifiedData());
	}//end testTotalWithoutDaysIsAccepted()

	/**
	 * A week with neither days nor a numeric total is refused.
	 *
	 * @return void
	 */
	public function testNoHoursIsRefused(): void {
		$event = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'hoursSubmitted' => 'lots']);
		$this->listener([self::PLACEMENT])->handle($event);

		self::assertRefused($event, 'hour-week-hours-missing');
	}//end testNoHoursIsRefused()

	/**
	 * A day outside the week and a duplicate day are refused with their own reason.
	 *
	 * @return void
	 */
	public function testBadDaysAreRefused(): void {
		$outside = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'isoWeek' => '2026-W10', 'days' => [array_merge(self::DAY, ['date' => '2026-04-20'])]]);
		$this->listener([self::PLACEMENT])->handle($outside);
		self::assertRefused($outside, 'hour-day-outside-week');

		$duplicate = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'isoWeek' => '2026-W10', 'days' => [self::DAY, self::DAY]]);
		$this->listener([self::PLACEMENT])->handle($duplicate);
		self::assertRefused($duplicate, 'hour-day-duplicate');
	}//end testBadDaysAreRefused()

	/**
	 * A missing placement id and an unknown placement are both refused as unknown.
	 *
	 * @return void
	 */
	public function testUnknownPlacementIsRefused(): void {
		$none = $this->creating(['hoursSubmitted' => 8]);
		$this->listener([self::PLACEMENT])->handle($none);
		self::assertRefused($none, 'hour-week-placement-unknown');

		$other = $this->creating(['bpvPlacementId' => 'other', 'hoursSubmitted' => 8]);
		$this->listener([])->handle($other);
		self::assertRefused($other, 'hour-week-placement-unknown');
	}//end testUnknownPlacementIsRefused()

	/**
	 * A placement without learner or tenant leaves the week without an owner and refuses it.
	 *
	 * @return void
	 */
	public function testPlacementWithoutOwnerIsRefused(): void {
		$event = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'hoursSubmitted' => 8]);
		$this->listener([['id' => self::PLACEMENT_ID, 'learnerRef' => 'learner-9']])->handle($event);

		self::assertRefused($event, 'hour-week-owner-missing');
	}//end testPlacementWithoutOwnerIsRefused()

	/**
	 * A failing placement read is refused as a failed lookup.
	 *
	 * @return void
	 */
	public function testFailingLookupIsRefused(): void {
		$objects = $this->createStub(ObjectService::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$event = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'hoursSubmitted' => 8]);
		$this->listener([], $objects)->handle($event);

		self::assertRefused($event, 'hour-week-lookup-failed');
	}//end testFailingLookupIsRefused()

	/**
	 * An update re-stamps the owner but never sets the submitter.
	 *
	 * @return void
	 */
	public function testUpdateStampsOwnerWithoutSubmitter(): void {
		$old   = OrEntityFactory::make(['id' => 'w-1'], 'bpv-hour-week');
		$new   = OrEntityFactory::make(['id' => 'w-1', 'bpvPlacementId' => self::PLACEMENT_ID, 'hoursSubmitted' => 8], 'bpv-hour-week');
		$event = new ObjectUpdatingEvent($new, $old);
		$this->listener([self::PLACEMENT])->handle($event);

		$data = $event->getModifiedData();
		self::assertSame('learner-9', $data['learnerRef']);
		self::assertSame('tenant-3', $data['tenant_id']);
		self::assertArrayNotHasKey('submittedBy', $data);
	}//end testUpdateStampsOwnerWithoutSubmitter()

	/**
	 * Other schemas, a schema that cannot be resolved and other events are left alone.
	 *
	 * @return void
	 */
	public function testOtherSchemasAndEventsAreIgnored(): void {
		$other = $this->creating(['bpvPlacementId' => self::PLACEMENT_ID, 'hoursSubmitted' => 8], 'something-else');
		$this->listener([self::PLACEMENT], null, 'something-else')->handle($other);
		self::assertSame([], $other->getModifiedData());

		$resolver = $this->createStub(ListenerSchemaResolverInterface::class);
		$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('no schema'));
		$unknown = $this->creating(['hoursSubmitted' => 8]);
		(new HourWeekSubmissionStamp($resolver, $this->createStub(ObjectService::class), $this->createStub(LoggerInterface::class)))->handle($unknown);
		self::assertSame([], $unknown->getModifiedData());
		self::assertFalse($unknown->isPropagationStopped());

		$created = new ObjectCreatedEvent(OrEntityFactory::make(['hoursSubmitted' => 8], 'bpv-hour-week'));
		$this->listener([self::PLACEMENT])->handle($created);
		self::assertFalse($created->isPropagationStopped());
	}//end testOtherSchemasAndEventsAreIgnored()

	/**
	 * Assert the event was refused with the reason and a readable message.
	 *
	 * @param ObjectCreatingEvent $event  The event.
	 * @param string              $reason The expected reason.
	 *
	 * @return void
	 */
	private static function assertRefused(ObjectCreatingEvent $event, string $reason): void {
		self::assertTrue($event->isPropagationStopped());
		self::assertSame($reason, $event->getErrors()['reason']);
		self::assertNotSame('', $event->getErrors()['message']);
	}//end assertRefused()

	/**
	 * A creating event for a week row.
	 *
	 * @param array<string, mixed> $row    The row data.
	 * @param string               $schema The schema slug.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function creating(array $row, string $schema = 'bpv-hour-week'): ObjectCreatingEvent {
		return new ObjectCreatingEvent(OrEntityFactory::make($row, $schema));
	}//end creating()

	/**
	 * The listener over a placement read that returns the given rows.
	 *
	 * @param array<int, array<string, mixed>> $placements The placements the register holds.
	 * @param ObjectService|null               $objects    A custom object service, replacing the placements.
	 * @param string                           $slug       What the schema resolver answers.
	 *
	 * @return HourWeekSubmissionStamp
	 */
	private function listener(array $placements, ?ObjectService $objects = null, string $slug = 'bpv-hour-week'): HourWeekSubmissionStamp {
		if ($objects === null) {
			$objects = $this->createStub(ObjectService::class);
			$objects->method('findAll')->willReturn(OrEntityFactory::makeMany($placements, 'bpv-placement'));
		}

		$resolver = $this->createStub(ListenerSchemaResolverInterface::class);
		$resolver->method('guardSchemaSlug')->willReturn($slug);

		return new HourWeekSubmissionStamp($resolver, $objects, $this->createStub(LoggerInterface::class));
	}//end listener()
}//end class
