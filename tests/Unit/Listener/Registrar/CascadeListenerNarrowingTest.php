<?php

/**
 * The second batch of post-write cascades is subscribed through the filtered
 * boot table, for exactly the schemas their own guards test, and no longer as
 * plain listeners built on every object write instance-wide.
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

use OCA\Learniq\Listener\CohortNameCascade;
use OCA\Learniq\Listener\ConferenceInvitationSync;
use OCA\Learniq\Listener\ConferenceSlotPupilMayBookCascade;
use OCA\Learniq\Listener\ConferenceWaitlistPlacement;
use OCA\Learniq\Listener\CourseDayStatusCascade;
use OCA\Learniq\Listener\EmployerBookingCascade;
use OCA\Learniq\Listener\ExamProgressCascade;
use OCA\Learniq\Listener\LearningRecordCreatedTransition;
use OCA\Learniq\Listener\Registrar\BootListenerRegistrar;
use OCA\Learniq\Listener\Registrar\ConferenceListenerRegistrar;
use OCA\Learniq\Listener\Registrar\GradingListenerRegistrar;
use OCA\Learniq\Listener\Registrar\IntegrityListenerRegistrar;
use OCA\Learniq\Listener\Registrar\TransitionBridgeListenerRegistrar;
use OCA\Learniq\Listener\SchoolAdviesVoorlopigRodHandler;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests the narrowing of the second batch of post-write cascades.
 */
class CascadeListenerNarrowingTest extends TestCase {

	/**
	 * Per listener: the event short names it was registered for before.
	 *
	 * @var array<class-string, list<string>>
	 */
	private const EVENTS = [
		CourseDayStatusCascade::class => ['ObjectCreatedEvent', 'ObjectUpdatedEvent'],
		EmployerBookingCascade::class => ['ObjectCreatedEvent', 'ObjectUpdatedEvent'],
		LearningRecordCreatedTransition::class => ['ObjectCreatedEvent'],
		CohortNameCascade::class => ['ObjectUpdatedEvent'],
		ExamProgressCascade::class => ['ObjectCreatedEvent'],
		SchoolAdviesVoorlopigRodHandler::class => ['ObjectCreatedEvent', 'ObjectUpdatedEvent'],
		ConferenceWaitlistPlacement::class => ['ObjectCreatedEvent'],
		ConferenceInvitationSync::class => ['ObjectCreatedEvent', 'ObjectUpdatedEvent'],
		ConferenceSlotPupilMayBookCascade::class => ['ObjectUpdatedEvent'],
	];

	/**
	 * The schemas each listener's own guard accepts, read from the listener itself where it names them.
	 *
	 * @return array<class-string, list<string>>
	 */
	private static function guardedSchemas(): array {
		$constant = static fn (string $class, string $name): mixed => (new ReflectionClass($class))->getConstant($name);

		return [
			CourseDayStatusCascade::class => array_keys($constant(CourseDayStatusCascade::class, 'WATCHED')),
			EmployerBookingCascade::class => array_keys($constant(EmployerBookingCascade::class, 'WATCHED')),
			LearningRecordCreatedTransition::class => array_keys($constant(LearningRecordCreatedTransition::class, 'MOVES')),
			CohortNameCascade::class => [$constant(CohortNameCascade::class, 'COHORT_SCHEMA')],
			// ExamProgressCascade compares against the literal 'exam-sitting'.
			ExamProgressCascade::class => ['exam-sitting'],
			SchoolAdviesVoorlopigRodHandler::class => [$constant(SchoolAdviesVoorlopigRodHandler::class, 'SCHOOL_ADVIES_SCHEMA')],
			ConferenceWaitlistPlacement::class => [$constant(ConferenceWaitlistPlacement::class, 'SLOT_SCHEMA')],
			ConferenceInvitationSync::class => [
				$constant(ConferenceInvitationSync::class, 'ROUND_SCHEMA'),
				$constant(ConferenceInvitationSync::class, 'SLOT_SCHEMA'),
			],
			ConferenceSlotPupilMayBookCascade::class => [$constant(ConferenceSlotPupilMayBookCascade::class, 'ROUND_SCHEMA')],
		];
	}//end guardedSchemas()

	/**
	 * Every entry filters on the learniq register and exactly the schemas the listener's guard accepts.
	 *
	 * @return void
	 */
	public function testEachEntryFiltersOnTheSchemasItsGuardTests(): void {
		$entries = (new ReflectionClass(BootListenerRegistrar::class))->getConstant('CASCADE_LISTENERS');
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
	 * The register()-time registrars no longer register them for the narrowed events.
	 *
	 * @return void
	 */
	public function testTheRegistrarsNoLongerRegisterThemUnfiltered(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		ObjectEventSubscription::reset();
		(new IntegrityListenerRegistrar())->register(context: $context);
		(new GradingListenerRegistrar())->register(context: $context);
		(new TransitionBridgeListenerRegistrar())->register(context: $context);
		(new ConferenceListenerRegistrar())->register(context: $context);

		self::assertNotSame([], $registered);
		foreach ($registered as [$event, $listener]) {
			if (isset(self::EVENTS[$listener]) === false) {
				continue;
			}

			self::fail($listener . ' is registered unfiltered on ' . $event . '.');
		}

		// ExamProgressCascade's transition half is narrowed to register learniq (learniq#3608).
		self::assertContains(
			['listener' => ExamProgressCascade::class, 'registers' => ['learniq'], 'schemas' => null],
			ObjectEventSubscription::subscriptionsFor(ObjectTransitionedEvent::class)
		);
		self::assertNotContains([ObjectTransitionedEvent::class, ExamProgressCascade::class], $registered);
		self::assertNotContains([ObjectCreatedEvent::class, ExamProgressCascade::class], $registered);
	}//end testTheRegistrarsNoLongerRegisterThemUnfiltered()
}//end class
