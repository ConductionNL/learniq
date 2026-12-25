<?php

/**
 * The post-write halves of five more listeners are subscribed through the
 * filtered boot table, for exactly the schemas their own guards test; their
 * transition halves stay plain registrations.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Kernel\Contracts\ElectiveServiceInterface;
use OCA\Learniq\Listener\ConferenceSlotBookingSync;
use OCA\Learniq\Listener\ElectiveOfferCopiesStamp;
use OCA\Learniq\Listener\NonCommercialWithholdingCascade;
use OCA\Learniq\Listener\PlacementQualificationCascade;
use OCA\Learniq\Listener\Registrar\BootListenerRegistrar;
use OCA\Learniq\Listener\Registrar\ConferenceListenerRegistrar;
use OCA\Learniq\Listener\Registrar\ElectiveListenerRegistrar;
use OCA\Learniq\Listener\Registrar\IntegrityListenerRegistrar;
use OCA\Learniq\Listener\Registrar\PortalTaskListenerRegistrar;
use OCA\Learniq\Listener\Registrar\SchedulingListenerRegistrar;
use OCA\Learniq\Listener\SessionMoveNoticeHandler;
use OCA\Learniq\Listener\TimetableDayNoticeHandler;
use OCA\Learniq\Listener\TrainerStepTaskSync;
use OCA\Learniq\Service\ElectiveService;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests the narrowing of the routed post-write listeners.
 */
class RoutedListenerNarrowingTest extends TestCase {

	/**
	 * Per listener: the event short names now filtered.
	 *
	 * @var array<class-string, list<string>>
	 */
	private const EVENTS = [
		TrainerStepTaskSync::class => ['ObjectCreatedEvent', 'ObjectUpdatedEvent'],
		NonCommercialWithholdingCascade::class => ['ObjectCreatedEvent', 'ObjectUpdatedEvent', 'ObjectDeletedEvent'],
		PlacementQualificationCascade::class => ['ObjectCreatedEvent', 'ObjectUpdatedEvent'],
		SessionMoveNoticeHandler::class => ['ObjectUpdatedEvent'],
		TimetableDayNoticeHandler::class => ['ObjectUpdatedEvent'],
		ElectiveOfferCopiesStamp::class => ['ObjectCreatedEvent', 'ObjectUpdatedEvent'],
		ConferenceSlotBookingSync::class => ['ObjectUpdatedEvent'],
	];

	/**
	 * The listeners that keep a plain registration for their transition half.
	 *
	 * @var list<class-string>
	 */
	private const TRANSITION_HALF = [
		TrainerStepTaskSync::class,
		PlacementQualificationCascade::class,
		TimetableDayNoticeHandler::class,
	];

	/**
	 * The schemas each listener's own guard accepts.
	 *
	 * @return array<class-string, list<string>>
	 */
	private static function guardedSchemas(): array {
		$constant = static fn (string $class, string $name): mixed => (new ReflectionClass($class))->getConstant($name);

		return [
			// The cases of TrainerStepTaskSync::route().
			TrainerStepTaskSync::class => ['bpv-placement', 'werkproces-assessment', 'praktijkovereenkomst', 'pok-signature', 'praktijkopleider'],
			NonCommercialWithholdingCascade::class => array_keys($constant(NonCommercialWithholdingCascade::class, 'COURSE_PROPERTY')),
			// PlacementQualificationCascade compares against the literal 'bpv-placement'.
			PlacementQualificationCascade::class => ['bpv-placement'],
			SessionMoveNoticeHandler::class => [$constant(SessionMoveNoticeHandler::class, 'SESSION_SCHEMA')],
			TimetableDayNoticeHandler::class => [$constant(TimetableDayNoticeHandler::class, 'SCHEMA')],
			ElectiveOfferCopiesStamp::class => [ElectiveService::OFFER_SCHEMA, ElectiveServiceInterface::SIGN_UP_SCHEMA],
			ConferenceSlotBookingSync::class => [$constant(ConferenceSlotBookingSync::class, 'SLOT_SCHEMA')],
		];
	}//end guardedSchemas()

	/**
	 * Every entry filters on the learniq register and exactly the schemas the listener's guard accepts.
	 *
	 * @return void
	 */
	public function testEachEntryFiltersOnTheSchemasItsGuardTests(): void {
		$entries = (new ReflectionClass(BootListenerRegistrar::class))->getConstant('ROUTED_LISTENERS');
		$guarded = self::guardedSchemas();

		$seen = [];
		foreach ($entries as [$event, $listener, $registers, $schemas]) {
			self::assertArrayHasKey($listener, self::EVENTS);
			self::assertSame(['learniq'], $registers, $listener);
			self::assertSame($guarded[$listener], $schemas, $listener);
			$seen[$listener][] = substr($event, (int) strrpos($event, '\\') + 1);
		}

		foreach (self::EVENTS as $listener => $events) {
			self::assertSame($events, ($seen[$listener] ?? []), $listener);
		}
	}//end testEachEntryFiltersOnTheSchemasItsGuardTests()

	/**
	 * The register()-time registrars keep only the transition halves.
	 *
	 * @return void
	 */
	public function testTheRegistrarsKeepOnlyTheTransitionHalves(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		ObjectEventSubscription::reset();
		(new IntegrityListenerRegistrar())->register(context: $context);
		(new PortalTaskListenerRegistrar())->register(context: $context);
		(new SchedulingListenerRegistrar())->register(context: $context);
		(new ElectiveListenerRegistrar())->register(context: $context);
		(new ConferenceListenerRegistrar())->register(context: $context);

		self::assertNotSame([], $registered);
		foreach ($registered as [$event, $listener]) {
			if (isset(self::EVENTS[$listener]) === true) {
				self::assertNotContains(substr($event, (int) strrpos($event, '\\') + 1), self::EVENTS[$listener], $listener);
			}
		}

		// A transition half is a plain registration, or a filtered one (learniq#3608).
		foreach (ObjectEventSubscription::subscriptionsFor(ObjectTransitionedEvent::class) as $entry) {
			$registered[] = [ObjectTransitionedEvent::class, $entry['listener']];
		}

		foreach (self::TRANSITION_HALF as $listener) {
			self::assertContains([ObjectTransitionedEvent::class, $listener], $registered);
		}
	}//end testTheRegistrarsKeepOnlyTheTransitionHalves()
}//end class
