<?php

/**
 * ConferenceSignupPortalStamp test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-parent-conference-booking/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\Registrar\IntegrityListenerRegistrar;
use OCA\Learniq\Listener\ConferenceSignupPortalStamp;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A guardian's portal booking is checked against the child and the round,
 * and stamped so the scheduling generator considers it.
 */
#[CoversClass(\OCA\Learniq\Listener\ConferenceSignupPortalStamp::class)]
#[UsesClass(\OCA\Learniq\Listener\Registrar\IntegrityListenerRegistrar::class)]
#[UsesClass(\OCA\Learniq\Listener\Registrar\EvidenceFreezeListenerRegistrar::class)]
#[UsesClass(\OCA\Learniq\Service\ConferenceBookingMode::class)]
#[UsesClass(\OCA\Learniq\Support\TextValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Listener\ListenerReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Listener\ListenerObjectAccess::class)]
class ConferenceSignupPortalStampTest extends TestCase {

	private const TENANT = '00000000-0000-4000-8000-000000000000';

	/** @var array<string, array<string, mixed>> */
	private array $profiles = [];

	/** @var array<string, array<string, mixed>> */
	private array $objects = [];

	/**
	 * When set, every profile lookup throws this.
	 *
	 * @var RuntimeException|null
	 */
	private ?RuntimeException $profileFailure = null;

	/**
	 * A family, a group and a round open for booking.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->profiles = [
			'child-1' => ['id' => 'child-1', 'ncUserId' => 'po-leerling-147', 'guardianRefs' => ['guardian-1']],
			'guardian-1' => ['id' => 'guardian-1', 'ncUserId' => 'po-ouder-009'],
		];
		$this->objects = [
			'round-1' => [
				'id' => 'round-1',
				'lifecycle' => 'booking-open',
				'invitedLearnerRefs' => ['child-1'],
				'teacherIds' => ['po-leerkracht-09', 'po-vakleerkracht-01'],
				'cohortIds' => ['cohort-7'],
				'tenant_id' => self::TENANT,
			],
			'cohort-7' => ['id' => 'cohort-7', 'learnerIds' => ['po-leerling-147'], 'teacherIds' => ['po-leerkracht-09']],
		];
	}//end setUp()

	/**
	 * A guardian's booking for their own child in an open round is stamped
	 * with the child, the guardian, the tenant and `submitted`, and asks for
	 * the child's own group teacher when the guardian names nobody.
	 *
	 * @return void
	 */
	public function testAGuardiansBookingIsStampedForTheScheduler(): void {
		$event = $this->portalCreate(['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);

		$this->stamp()->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$data = $event->getModifiedData();
		$this->assertSame('po-leerling-147', $data['learnerId']);
		$this->assertSame('po-ouder-009', $data['guardianId']);
		$this->assertSame(self::TENANT, $data['tenant_id']);
		$this->assertSame('submitted', $data['lifecycle']);
		$this->assertSame(['po-leerkracht-09'], $data['requestedTeacherIds']);
	}//end testAGuardiansBookingIsStampedForTheScheduler()

	/**
	 * A requested teacher the round does not offer is dropped.
	 *
	 * @return void
	 */
	public function testOnlyTeachersTheRoundOffersAreRequested(): void {
		$event = $this->portalCreate(['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1', 'requestedTeacherIds' => ['po-vakleerkracht-01', 'someone-else']]);

		$this->stamp()->handle($event);

		$this->assertSame(['po-vakleerkracht-01'], $event->getModifiedData()['requestedTeacherIds']);
	}//end testOnlyTeachersTheRoundOffersAreRequested()

	/**
	 * Someone else's child, a closed round, or a round the child is not
	 * invited to is refused.
	 *
	 * @return void
	 */
	public function testABookingOutsideTheGuardiansChildrenOrOpenRoundsIsRefused(): void {
		$this->profiles['child-2'] = ['id' => 'child-2', 'ncUserId' => 'po-leerling-143', 'guardianRefs' => ['guardian-2']];
		$foreign = $this->portalCreate(['learnerRef' => 'child-2', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);
		$this->stamp()->handle($foreign);
		$this->assertTrue($foreign->isPropagationStopped());
		$this->assertSame('signup-guardian-unknown', $foreign->getErrors()['reason']);

		$this->objects['round-1']['lifecycle'] = 'booking-closed';
		$closed = $this->portalCreate(['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);
		$this->stamp()->handle($closed);
		$this->assertSame('signup-round-closed', $closed->getErrors()['reason']);

		$this->objects['round-1']['lifecycle'] = 'booking-open';
		$this->objects['round-1']['invitedLearnerRefs'] = ['someone'];
		$uninvited = $this->portalCreate(['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);
		$this->stamp()->handle($uninvited);
		$this->assertSame('signup-round-closed', $uninvited->getErrors()['reason']);
	}//end testABookingOutsideTheGuardiansChildrenOrOpenRoundsIsRefused()

	/**
	 * A signed-in write (the Nextcloud booking view) is left to the guard.
	 *
	 * @return void
	 */
	public function testASignedInWriteIsNotTouched(): void {
		$event = $this->portalCreate(['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);

		$this->stamp(signedIn: true)->handle($event);

		$this->assertSame([], $event->getModifiedData());
		$this->assertFalse($event->isPropagationStopped());
	}//end testASignedInWriteIsNotTouched()

	/**
	 * In a round with direct booking the parent picks a free time instead,
	 * so a preference request is refused; a booking that names a time is
	 * left to ConferenceSlotBookingStamp.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
	 */
	public function testADirectRoundRefusesAPreferenceRequestAndLeavesATimeBookingAlone(): void {
		$this->objects['round-1']['bookingMode'] = 'direct';
		$request = $this->portalCreate(['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);
		$this->stamp()->handle($request);
		$this->assertSame('signup-round-direct', $request->getErrors()['reason']);

		$booking = $this->portalCreate(['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'slotId' => 'slot-1']);
		$this->stamp()->handle($booking);
		$this->assertFalse($booking->isPropagationStopped());
		$this->assertSame([], $booking->getModifiedData());
	}//end testADirectRoundRefusesAPreferenceRequestAndLeavesATimeBookingAlone()

	/**
	 * The listener is wired for creates, asserted from the registrar.
	 *
	 * @return void
	 */
	public function testTheRegistrarWiresTheListener(): void {
		$wired = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$wired): void {
				$wired[] = [$event, $listener];
			}
		);

		(new IntegrityListenerRegistrar())->register($context);
		foreach (\OCA\Learniq\Listener\PreWriteListenerRouter::LISTENERS as [$routedEvent, $routedListener]) {
			$context->registerEventListener($routedEvent, $routedListener);
		}

		$this->assertContains([ObjectCreatingEvent::class, ConferenceSignupPortalStamp::class], $wired);
	}//end testTheRegistrarWiresTheListener()

	/**
	 * Another event, or a create another listener already stopped, is not touched.
	 *
	 * @return void
	 */
	public function testAnotherEventOrAStoppedCreateIsNotTouched(): void {
		$this->stamp()->handle(new Event());

		$stopped = $this->portalCreate(data: ['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);
		$stopped->stopPropagation();
		$this->stamp()->handle($stopped);

		$this->assertSame(expected: [], actual: $stopped->getModifiedData());
		$this->assertSame(expected: [], actual: $stopped->getErrors());
	}//end testAnotherEventOrAStoppedCreateIsNotTouched()

	/**
	 * Another schema's create, or one whose schema cannot be resolved, is not touched.
	 *
	 * @return void
	 */
	public function testANonSignupOrUnresolvableSchemaIsNotTouched(): void {
		foreach (['conference-round', null] as $slug) {
			$event = $this->portalCreate(data: ['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);
			$this->stamp(slug: $slug)->handle($event);

			$this->assertSame(expected: [], actual: $event->getModifiedData());
			$this->assertFalse(condition: $event->isPropagationStopped());
		}
	}//end testANonSignupOrUnresolvableSchemaIsNotTouched()

	/**
	 * A lookup that fails refuses the booking with a retry message and logs a warning.
	 *
	 * @return void
	 */
	public function testAFailingLookupRefusesTheBookingAndLogs(): void {
		$this->profileFailure = new RuntimeException('register offline');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'Could not check a portal signup'),
			['msg' => 'register offline']
		);
		$event = $this->portalCreate(data: ['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);

		$this->stamp(logger: $logger)->handle($event);

		$this->assertTrue(condition: $event->isPropagationStopped());
		$this->assertSame(expected: 'signup-lookup-failed', actual: $event->getErrors()['reason']);
		$this->assertSame(expected: 'The booking could not be checked. Try again later.', actual: $event->getErrors()['message']);
	}//end testAFailingLookupRefusesTheBookingAndLogs()

	/**
	 * A booking that names no round is refused as closed.
	 *
	 * @return void
	 */
	public function testABookingWithoutARoundIsRefused(): void {
		$event = $this->portalCreate(data: ['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1']);

		$this->stamp()->handle($event);

		$this->assertSame(expected: 'signup-round-closed', actual: $event->getErrors()['reason']);
	}//end testABookingWithoutARoundIsRefused()

	/**
	 * With no group of the child among the round's groups, all the round's teachers are asked for.
	 *
	 * @return void
	 */
	public function testWithoutTheChildsGroupAllTheRoundsTeachersAreRequested(): void {
		$this->objects['round-1']['cohortIds'] = ['cohort-gone', 'cohort-8'];
		$this->objects['cohort-8'] = ['id' => 'cohort-8', 'learnerIds' => ['someone-else'], 'teacherIds' => ['po-leerkracht-09']];
		$event = $this->portalCreate(data: ['learnerRef' => 'child-1', 'guardianRef' => 'guardian-1', 'conferenceRoundId' => 'round-1']);

		$this->stamp()->handle($event);

		$this->assertSame(expected: ['po-leerkracht-09', 'po-vakleerkracht-01'], actual: $event->getModifiedData()['requestedTeacherIds']);
	}//end testWithoutTheChildsGroupAllTheRoundsTeachersAreRequested()

	/**
	 * A portal create event for a signup.
	 *
	 * @param array<string, mixed> $data The signup body.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function portalCreate(array $data): ObjectCreatingEvent {
		return new ObjectCreatingEvent(OrEntityFactory::make($data, 'conference-signup'));
	}//end portalCreate()

	/**
	 * The listener wired to fakes.
	 *
	 * @param bool                 $signedIn Whether a Nextcloud user is signed in.
	 * @param string|null          $slug     The schema slug the resolver reports; null makes it throw.
	 * @param LoggerInterface|null $logger   The logger (default: a NullLogger).
	 *
	 * @return ConferenceSignupPortalStamp
	 */
	private function stamp(bool $signedIn=false, ?string $slug='conference-signup', ?LoggerInterface $logger=null): ConferenceSignupPortalStamp {
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		if ($slug === null) {
			$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('unknown schema'));
		} else {
			$resolver->method('guardSchemaSlug')->willReturn($slug);
		}

		$profiles = $this->createMock(LearnerRefResolver::class);
		$profiles->method('byRef')->willReturnCallback(
			function (string $ref): ?array {
				if ($this->profileFailure !== null) {
					throw $this->profileFailure;
				}

				return ($this->profiles[$ref] ?? null);
			}
		);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			fn (string $id) => isset($this->objects[$id]) === true ? OrEntityFactory::make($this->objects[$id], 'conference-round') : null
		);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);

		return new ConferenceSignupPortalStamp(
			schemaResolver: $resolver,
			profiles: $profiles,
			objectService: $objectService,
			userSession: $session,
			logger: ($logger ?? new NullLogger())
		);
	}//end stamp()
}//end class
