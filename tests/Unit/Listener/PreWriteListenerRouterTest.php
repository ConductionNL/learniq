<?php

/**
 * Unit tests for the pre-write listener router.
 *
 * @category Test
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\ElectiveServiceInterface;
use OCA\Learniq\Listener\CompetencyAlignmentListener;
use OCA\Learniq\Listener\ConferenceSlotBookingSync;
use OCA\Learniq\Listener\ElectiveOfferCopiesStamp;
use OCA\Learniq\Listener\ElectiveSignUpRules;
use OCA\Learniq\Listener\EnrolmentPrerequisiteListener;
use OCA\Learniq\Listener\LearnerUserIdStamp;
use OCA\Learniq\Listener\LearningRecordOwnerStamp;
use OCA\Learniq\Listener\PreWriteListenerRouter;
use OCA\Learniq\Listener\ReadableCopyStamp;
use OCA\Learniq\Service\ElectiveService;
use OCA\Learniq\Service\ReadableCopies;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The router calls the listeners the dispatcher called before, in the same
 * order, minus those whose schema guard cannot match.
 */
class PreWriteListenerRouterTest extends TestCase {

	/**
	 * Classes called, in order.
	 *
	 * @var list<string>
	 */
	private array $called = [];

	/**
	 * A router whose listeners record their call and may stop propagation.
	 *
	 * @param string|null $slug     The slug the resolver answers; null throws.
	 * @param string|null $stopper  The listener class that stops propagation.
	 *
	 * @return PreWriteListenerRouter
	 */
	private function router(?string $slug, ?string $stopper=null): PreWriteListenerRouter {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $class) use ($stopper): IEventListener {
				$called = &$this->called;
				return new class ($class, $stopper, $called) implements IEventListener {
					/**
					 * @param string       $class   The class it stands in for.
					 * @param string|null  $stopper The class that stops.
					 * @param list<string> $called  The call log.
					 */
					public function __construct(private string $class, private ?string $stopper, private array &$called) {
					}

					/**
					 * @param Event $event The event.
					 *
					 * @return void
					 */
					public function handle(Event $event): void {
						$this->called[] = $this->class;
						if ($this->class === $this->stopper) {
							$event->stopPropagation();
						}
					}
				};
			}
		);
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		if ($slug === null) {
			$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('down'));
		} else {
			$resolver->method('guardSchemaSlug')->willReturn($slug);
		}

		return new PreWriteListenerRouter(container: $container, schemaResolver: $resolver, logger: new NullLogger());
	}//end router()

	/**
	 * The listeners of an event the router should call for a slug, in table order.
	 *
	 * @param string      $event The event class.
	 * @param string|null $slug  The slug, null for unknown.
	 *
	 * @return list<string>
	 */
	private static function expected(string $event, ?string $slug): array {
		$out = [];
		foreach (PreWriteListenerRouter::LISTENERS as [$eventClass, $listener, $accepts]) {
			if ($eventClass === $event && ($slug === null || $accepts === null || in_array($slug, $accepts, true) === true)) {
				$out[] = $listener;
			}
		}

		return $out;
	}//end expected()

	/**
	 * A create calls only the listeners for its slug and the unmapped ones, in order.
	 *
	 * @return void
	 */
	public function testACreateCallsOnlyTheListenersOfItsSchema(): void {
		$this->router(slug: 'submission')->handle(new ObjectCreatingEvent(OrEntityFactory::make([], 'submission', 'learniq')));

		self::assertSame(self::expected(event: ObjectCreatingEvent::class, slug: 'submission'), $this->called);
		self::assertLessThan(count(self::expected(event: ObjectCreatingEvent::class, slug: null)), count($this->called));
	}//end testACreateCallsOnlyTheListenersOfItsSchema()

	/**
	 * A foreign object (empty slug) reaches only the unmapped listeners.
	 *
	 * @return void
	 */
	public function testAForeignUpdateReachesOnlyTheUnmappedListeners(): void {
		$event = new ObjectUpdatingEvent(OrEntityFactory::make([], 'thing', 'other'), OrEntityFactory::make([], 'thing', 'other'));
		$this->router(slug: '')->handle($event);

		self::assertSame(self::expected(event: ObjectUpdatingEvent::class, slug: ''), $this->called);
	}//end testAForeignUpdateReachesOnlyTheUnmappedListeners()

	/**
	 * When the slug cannot be resolved, every listener of the event is called.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSlugCallsEveryListener(): void {
		$this->router(slug: null)->handle(new ObjectCreatingEvent(OrEntityFactory::make([], 'course', 'learniq')));

		self::assertSame(self::expected(event: ObjectCreatingEvent::class, slug: null), $this->called);
	}//end testAnUnresolvableSlugCallsEveryListener()

	/**
	 * A listener that stops propagation is the last one called.
	 *
	 * @return void
	 */
	public function testStoppingPropagationEndsTheRun(): void {
		$all = self::expected(event: ObjectCreatingEvent::class, slug: null);
		$this->router(slug: null, stopper: $all[2])->handle(new ObjectCreatingEvent(OrEntityFactory::make([], 'course', 'learniq')));

		self::assertSame(array_slice($all, 0, 3), $this->called);
	}//end testStoppingPropagationEndsTheRun()

	/**
	 * Every routed class exists and is a listener; every event is a pre-write one.
	 *
	 * @return void
	 */
	public function testTheTableNamesRealListeners(): void {
		self::assertCount(86, PreWriteListenerRouter::LISTENERS);
		foreach (PreWriteListenerRouter::LISTENERS as [$event, $listener]) {
			self::assertContains($event, [ObjectCreatingEvent::class, ObjectUpdatingEvent::class]);
			self::assertTrue(is_subclass_of($listener, IEventListener::class), $listener);
		}
	}//end testTheTableNamesRealListeners()

	/**
	 * A private constant of a learniq class.
	 *
	 * @param string $class The class.
	 * @param string $name  The constant.
	 *
	 * @return array<mixed>|string
	 */
	private static function constant(string $class, string $name): array|string {
		return (new ReflectionClassConstant(class: $class, constant: $name))->getValue();
	}//end constant()

	/**
	 * The slugs routed to a listener whose guard reads a slug table are that
	 * table's keys: the route can never skip a schema the listener handles.
	 *
	 * @return void
	 */
	public function testRoutedSlugsMatchTheListenersOwnTables(): void {
		$tables = [
			LearnerUserIdStamp::class => array_keys(LearnerUserIdStamp::FIELDS),
			LearningRecordOwnerStamp::class => array_keys(self::constant(class: LearningRecordOwnerStamp::class, name: 'OWNER_FIELDS')),
			ReadableCopyStamp::class => array_keys(self::constant(class: ReadableCopies::class, name: 'EMPTY')),
			CompetencyAlignmentListener::class => self::constant(class: CompetencyAlignmentListener::class, name: 'ALIGNED_SCHEMAS'),
			ElectiveSignUpRules::class => [ElectiveServiceInterface::SIGN_UP_SCHEMA],
			ElectiveOfferCopiesStamp::class => [ElectiveService::OFFER_SCHEMA],
			ConferenceSlotBookingSync::class => [self::constant(class: ConferenceSlotBookingSync::class, name: 'SLOT_SCHEMA')],
		];
		$seen = [];
		foreach (PreWriteListenerRouter::LISTENERS as [, $listener, $accepts]) {
			if (isset($tables[$listener]) === false) {
				continue;
			}

			$expected = $tables[$listener];
			sort($expected);
			$actual = (array) $accepts;
			sort($actual);
			self::assertSame(expected: $expected, actual: $actual, message: $listener);
			$seen[$listener] = true;
		}

		self::assertCount(expectedCount: count($tables), haystack: $seen);
	}//end testRoutedSlugsMatchTheListenersOwnTables()

	/**
	 * Only the enrolment prerequisite check stays unmapped: its guard reads the
	 * contract-gated schemaSlug(), which can answer a raw id while the
	 * contract is off.
	 *
	 * @return void
	 */
	public function testOnlyTheContractGatedGuardIsAlwaysCalled(): void {
		$unmapped = [];
		foreach (PreWriteListenerRouter::LISTENERS as [, $listener, $accepts]) {
			if ($accepts === null) {
				$unmapped[] = $listener;
			}
		}

		self::assertSame(expected: [EnrolmentPrerequisiteListener::class], actual: $unmapped);
	}//end testOnlyTheContractGatedGuardIsAlwaysCalled()

	/**
	 * An event that is neither a create nor an update is ignored: no listener is built or called.
	 *
	 * @return void
	 */
	public function testAForeignEventCallsNoListener(): void {
		$this->router(slug: 'submission')->handle(new Event());

		self::assertSame(expected: [], actual: $this->called);
	}//end testAForeignEventCallsNoListener()

	/**
	 * A listener the container cannot build is logged and skipped; the rest still run.
	 *
	 * @return void
	 */
	public function testAListenerThatCannotBeBuiltIsLoggedAndSkipped(): void {
		$broken    = EnrolmentPrerequisiteListener::class;
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $class) use ($broken): IEventListener {
				if ($class === $broken) {
					throw new RuntimeException('no such service');
				}

				$called = &$this->called;
				return new class ($class, $called) implements IEventListener {
					/**
					 * @param string       $class  The class it stands in for.
					 * @param list<string> $called The call log.
					 */
					public function __construct(private string $class, private array &$called) {
					}

					/**
					 * @param Event $event The event.
					 *
					 * @return void
					 */
					public function handle(Event $event): void {
						$this->called[] = $this->class;
					}
				};
			}
		);
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(originalClassName: \Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[PreWriteListenerRouter] Could not build {listener}: {msg}',
			['listener' => $broken, 'msg' => 'no such service']
		);

		$router = new PreWriteListenerRouter(container: $container, schemaResolver: $resolver, logger: $logger);
		$router->handle(new ObjectCreatingEvent(OrEntityFactory::make([], 'foreign', 'learniq')));

		self::assertNotContains(needle: $broken, haystack: $this->called);
		self::assertNotEmpty(actual: $this->called);
	}//end testAListenerThatCannotBeBuiltIsLoggedAndSkipped()
}//end class
