<?php

/**
 * ConferenceFreeSlotGenerator test.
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
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use DateTimeZone;
use OCA\Learniq\Listener\Registrar\CollaborationListenerRegistrar;
use OCA\Learniq\Listener\ConferenceFreeSlotGenerator;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IDateTimeZone;
use OCP\IUserManager;
use OCA\Learniq\Tests\Support\RegisterSchemaPayloads;
use PHPUnit\Framework\TestCase;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * A teacher's availability becomes free times parents can book, once.
 */
class ConferenceFreeSlotGeneratorTest extends TestCase {

	use RegisterSchemaPayloads;

	/**
	 * The logger the generator writes to.
	 */
	private CapturingLogger $logger;

	private const TENANT = '00000000-0000-4000-8000-000000000000';

	private const ROUND_1 = 'aa000001-0000-4000-8000-000000000001';
	private const VERA = 'aa000004-0000-4000-8000-000000000001';
	private const DAAN = 'aa000004-0000-4000-8000-000000000002';
	private const SEM = 'aa000004-0000-4000-8000-000000000003';
	private const GROEP_7 = 'aa000006-0000-4000-8000-000000000007';
	private const GROEP_8 = 'aa000006-0000-4000-8000-000000000008';
	private const HELD = 'aa000002-0000-4000-8000-000000000009';
	private const GONE = 'aa000002-0000-4000-8000-000000000010';

	private RegisterFaithfulStore $store;

	/**
	 * Group 7 (Vera, Daan) with its teacher, group 8 (Sem) with another, a
	 * direct round for both, and one hour of availability for group 7's teacher.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = new CapturingLogger();
		$this->store = new RegisterFaithfulStore();
		$this->store->rows['learner-profile'] = [
			['id' => self::VERA, 'ncUserId' => 'po-leerling-147', 'tenant_id' => self::TENANT],
			['id' => self::DAAN, 'ncUserId' => 'po-leerling-143', 'tenant_id' => self::TENANT],
			['id' => self::SEM, 'ncUserId' => 'po-leerling-180', 'tenant_id' => self::TENANT],
		];
		$this->store->rows['cohort'] = [
			['id' => self::GROEP_7, 'teacherIds' => ['po-leerkracht-09'], 'learnerIds' => ['po-leerling-147', 'po-leerling-143']],
			['id' => self::GROEP_8, 'teacherIds' => ['po-leerkracht-10'], 'learnerIds' => ['po-leerling-180']],
		];
		$this->store->rows['teacher-availability'] = [
			[
				'id' => 'avail-1',
				'conferenceRoundId' => self::ROUND_1,
				'teacherId' => 'po-leerkracht-09',
				'blocks' => [['startsAt' => '2026-10-08T18:00:00+02:00', 'endsAt' => '2026-10-08T18:36:00+02:00']],
				'lifecycle' => 'submitted',
				'tenant_id' => self::TENANT,
			],
			[
				'id' => 'avail-draft',
				'conferenceRoundId' => self::ROUND_1,
				'teacherId' => 'po-leerkracht-10',
				'blocks' => [['startsAt' => '2026-10-08T18:00:00+02:00', 'endsAt' => '2026-10-08T19:00:00+02:00']],
				'lifecycle' => 'draft',
				'tenant_id' => self::TENANT,
			],
		];
		$this->store->rows['conference-slot'] = [];
	}//end setUp()

	/**
	 * Two hours of availability with 10-minute times and 5 minutes between them give eight free times.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-the-teacher-creates-free-times
	 */
	public function testEveningAvailabilityIsCutIntoTenMinuteTimesWithFiveMinutesBetween(): void {
		$this->store->rows['teacher-availability'][0]['blocks'] = [['startsAt' => '2026-10-08T18:00:00+02:00', 'endsAt' => '2026-10-08T20:00:00+02:00']];
		$round = array_merge($this->round(), ['slotDurationMinutes' => 10, 'bufferMinutes' => 5]);

		$this->generator()->handle($this->opened(round: $round));

		$slots = $this->store->rows['conference-slot'];
		$this->assertSame(
			expected: [
				'2026-10-08T18:00:00+02:00',
				'2026-10-08T18:15:00+02:00',
				'2026-10-08T18:30:00+02:00',
				'2026-10-08T18:45:00+02:00',
				'2026-10-08T19:00:00+02:00',
				'2026-10-08T19:15:00+02:00',
				'2026-10-08T19:30:00+02:00',
				'2026-10-08T19:45:00+02:00',
			],
			actual: array_column($slots, 'startsAt')
		);
		$this->assertSame(expected: '2026-10-08T18:10:00+02:00', actual: $slots[0]['endsAt']);
		$this->assertSame(expected: '2026-10-08T19:55:00+02:00', actual: $slots[7]['endsAt']);
		$this->assertSame(expected: [self::VERA, self::DAAN], actual: $slots[0]['eligibleLearnerRefs']);

	}//end testEveningAvailabilityIsCutIntoTenMinuteTimesWithFiveMinutesBetween()

	/**
	 * Opening booking in a direct round cuts the submitted availability into
	 * free slots of the round's length and buffer, bookable by the invited
	 * pupils of the teacher's own group, with the teacher's name and a label
	 * in the school's time zone. A draft availability gives nothing.
	 *
	 * @return void
	 */
	public function testOpeningBookingWritesTheFreeTimesOfTheTeachersGroup(): void {
		$this->generator()->handle($this->opened(round: $this->round()));

		$slots = $this->store->rows['conference-slot'];
		$this->assertSame(expected: ['2026-10-08T18:00:00+02:00', '2026-10-08T18:12:00+02:00', '2026-10-08T18:24:00+02:00'], actual: array_column($slots, 'startsAt'));
		$this->assertSame(expected: '2026-10-08T18:10:00+02:00', actual: $slots[0]['endsAt']);
		foreach ($slots as $slot) {
			$this->assertSame(expected: 'free', actual: $slot['lifecycle']);
			$this->assertSame(expected: 'po-leerkracht-09', actual: $slot['teacherId']);
			$this->assertSame(expected: 'Anna de Vries', actual: $slot['teacherName']);
			$this->assertSame(expected: [self::VERA, self::DAAN], actual: $slot['eligibleLearnerRefs']);
			$this->assertSame(expected: self::ROUND_1, actual: $slot['conferenceRoundId']);
			$this->assertSame(expected: self::TENANT, actual: $slot['tenant_id']);
			$this->assertArrayNotHasKey(key: 'learnerId', array: $slot);
		}

		$this->assertSame(expected: '08-10-2026 18:00-18:10, Anna de Vries', actual: $slots[0]['slotLabel']);

		// A block given in UTC is labelled in the school's time zone.
		$this->store->rows['conference-slot'] = [];
		$this->store->rows['teacher-availability'][0]['blocks'] = [['startsAt' => '2026-10-09T16:00:00+00:00', 'endsAt' => '2026-10-09T16:10:00+00:00']];
		$this->generator()->handle($this->opened(round: $this->round()));
		$this->assertSame(expected: '09-10-2026 18:00-18:10, Anna de Vries', actual: $this->store->rows['conference-slot'][0]['slotLabel']);

		foreach ($this->store->saves as $save) {
			$this->assertNull(actual: self::schemaError(slug: $save['schema'], payload: $save['object']), message: 'the real conference-slot fragment accepts a free slot');
		}
	}//end testOpeningBookingWritesTheFreeTimesOfTheTeachersGroup()

	/**
	 * In a round that lets pupils book, every free time says so, for the
	 * pupil's portal; in any other round the key is not written at all.
	 *
	 * @return void
	 */
	public function testAFreeTimeCopiesWhetherThePupilMayBook(): void {
		$this->generator()->handle($this->opened(round: array_merge($this->round(), ['pupilMayBook' => true])));
		$slots = $this->store->rows['conference-slot'];
		self::assertNotEmpty(actual: $slots);
		self::assertSame(expected: array_fill(0, count($slots), true), actual: array_column($slots, 'pupilMayBook'));
		foreach ($this->store->saves as $save) {
			$this->assertNull(actual: self::schemaError(slug: $save['schema'], payload: $save['object']), message: 'the real fragment accepts the copy');
		}

		$this->store->rows['conference-slot'] = [];
		$this->generator()->handle($this->opened(round: $this->round()));
		self::assertSame(expected: [], actual: array_column($this->store->rows['conference-slot'], 'pupilMayBook'));
	}//end testAFreeTimeCopiesWhetherThePupilMayBook()

	/**
	 * Running it again (`create-free-slots`) adds nothing that exists, and a
	 * time a booked slot already holds is skipped. A declined time does not
	 * hold the teacher.
	 *
	 * @return void
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-running-it-again-adds-only-what-is-missing
	 */
	public function testRunningAgainAddsOnlyWhatIsMissing(): void {
		$this->store->rows['conference-slot'] = [
			['id' => self::HELD, 'conferenceRoundId' => self::ROUND_1, 'teacherId' => 'po-leerkracht-09', 'startsAt' => '2026-10-08T18:12:00+02:00', 'endsAt' => '2026-10-08T18:22:00+02:00', 'lifecycle' => 'booked'],
			['id' => self::GONE, 'conferenceRoundId' => self::ROUND_1, 'teacherId' => 'po-leerkracht-09', 'startsAt' => '2026-10-08T18:24:00+02:00', 'endsAt' => '2026-10-08T18:34:00+02:00', 'lifecycle' => 'declined'],
		];

		$generator = $this->generator();
		$generator->handle($this->opened(round: $this->round(), action: 'create-free-slots', from: 'booking-open'));
		$this->assertCount(expectedCount: 2, haystack: $this->store->saves, message: 'the 18:00 and the 18:24 time, not the booked 18:12');

		$generator->handle($this->opened(round: $this->round(), action: 'create-free-slots', from: 'booking-open'));
		$this->assertCount(expectedCount: 2, haystack: $this->store->saves, message: 'a second run writes nothing');
	}//end testRunningAgainAddsOnlyWhatIsMissing()

	/**
	 * A teacher who teaches none of the round's groups offers times to every
	 * invited pupil.
	 *
	 * @return void
	 */
	public function testATeacherWithoutAGroupInTheRoundOffersEveryInvitedPupil(): void {
		$this->store->rows['cohort'][0]['teacherIds'] = ['someone-else'];

		$this->generator()->handle($this->opened(round: $this->round()));

		$this->assertSame(expected: [self::VERA, self::DAAN, self::SEM], actual: $this->store->rows['conference-slot'][0]['eligibleLearnerRefs']);
	}//end testATeacherWithoutAGroupInTheRoundOffersEveryInvitedPupil()

	/**
	 * A group that cannot be read might be the teacher's own: nothing is
	 * written, instead of opening the times to every invited pupil.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-a-group-that-cannot-be-read-opens-nothing
	 */
	public function testAnUnreadableGroupRefusesInsteadOfOpeningToEveryInvitedPupil(): void {
		$this->store->rows['cohort'] = [$this->store->rows['cohort'][1]];

		$this->assertSame(expected: 0, actual: $this->generator()->generateForRound(round: $this->round()));

		$this->assertSame(expected: [], actual: $this->store->rows['conference-slot']);
		$errors = array_filter($this->logger->records, static fn (array $r): bool => $r['level'] === 'error');
		$this->assertCount(expectedCount: 1, haystack: $errors, message: 'the failed read is logged');
	}//end testAnUnreadableGroupRefusesInsteadOfOpeningToEveryInvitedPupil()

	/**
	 * A teacher whose own group can be read keeps that group's pupils when another group cannot be read.
	 *
	 * @return void
	 */
	public function testAnUnreadableGroupLeavesTheTeachersOwnGroup(): void {
		$this->store->rows['cohort'] = [$this->store->rows['cohort'][0]];

		$this->generator()->handle($this->opened(round: $this->round()));

		$this->assertSame(expected: [self::VERA, self::DAAN], actual: $this->store->rows['conference-slot'][0]['eligibleLearnerRefs']);
	}//end testAnUnreadableGroupLeavesTheTeachersOwnGroup()

	/**
	 * Refusing one teacher does not stop the next teacher's times.
	 *
	 * @return void
	 */
	public function testARefusedTeacherDoesNotStopTheNextOne(): void {
		$this->store->rows['cohort'] = [$this->store->rows['cohort'][0]];
		array_unshift($this->store->rows['teacher-availability'], ['teacherId' => 'po-leerkracht-99'] + $this->store->rows['teacher-availability'][0]);

		$this->generator()->handle($this->opened(round: $this->round()));

		$teachers = array_unique(array_column($this->store->rows['conference-slot'], 'teacherId'));
		$this->assertSame(expected: ['po-leerkracht-09'], actual: array_values($teachers));
	}//end testARefusedTeacherDoesNotStopTheNextOne()

	/**
	 * A blank group id names no group, so it refuses nothing.
	 *
	 * @return void
	 */
	public function testABlankGroupIdIsNoFailedRead(): void {
		$this->store->rows['cohort'][0]['teacherIds'] = ['someone-else'];
		$round = ['cohortIds' => ['', self::GROEP_7, self::GROEP_8]] + $this->round();

		$this->generator()->handle($this->opened(round: $round));

		$this->assertSame(expected: [self::VERA, self::DAAN, self::SEM], actual: $this->store->rows['conference-slot'][0]['eligibleLearnerRefs']);
	}//end testABlankGroupIdIsNoFailedRead()

	/**
	 * A teacher of a group without invited pupils offers nobody a time: the
	 * other groups' pupils do not get it instead.
	 *
	 * @return void
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-a-teacher-of-a-group-without-invited-pupils-offers-nobody-a-time
	 */
	public function testATaughtGroupWithoutInvitedPupilsOffersNobody(): void {
		$round = ['invitedLearnerRefs' => [self::SEM]] + $this->round();

		$this->generator()->handle($this->opened(round: $round));

		$this->assertSame(expected: [], actual: $this->store->rows['conference-slot'][0]['eligibleLearnerRefs']);
	}//end testATaughtGroupWithoutInvitedPupilsOffersNobody()

	/**
	 * A round where the school plans the times gets no free slots.
	 *
	 * @return void
	 */
	public function testAPreferenceRoundGetsNoFreeTimes(): void {
		$round = $this->round();
		$round['bookingMode'] = 'preference';
		$this->generator()->handle($this->opened(round: $round));

		$withoutMode = $this->round();
		unset($withoutMode['bookingMode']);
		$this->generator()->handle($this->opened(round: $withoutMode));

		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testAPreferenceRoundGetsNoFreeTimes()

	/**
	 * The listener is wired on transitions, from the registrar the app runs.
	 *
	 * @return void
	 */
	public function testTheRegistrarWiresTheListener(): void {
		$wired = [];
		$context = $this->createMock(type: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$wired): void {
				$wired[] = [$event, $listener];
			}
		);

		ObjectEventSubscription::reset();
		(new CollaborationListenerRegistrar())->register($context);

		// Narrowed to register learniq, so wired through the filtered subscription (learniq#3608).
		foreach (ObjectEventSubscription::subscriptionsFor(ObjectTransitionedEvent::class) as $entry) {
			$wired[] = [ObjectTransitionedEvent::class, $entry['listener']];
		}

		$this->assertContains(needle: [ObjectTransitionedEvent::class, ConferenceFreeSlotGenerator::class], haystack: $wired);
	}//end testTheRegistrarWiresTheListener()

	/**
	 * The direct round for groups 7 and 8.
	 *
	 * @return array<string, mixed>
	 */
	private function round(): array {
		return [
			'id' => self::ROUND_1,
			'bookingMode' => 'direct',
			'lifecycle' => 'booking-open',
			'cohortIds' => [self::GROEP_7, self::GROEP_8],
			'invitedLearnerRefs' => [self::VERA, self::DAAN, self::SEM],
			'slotDurationMinutes' => 10,
			'bufferMinutes' => 2,
			'tenant_id' => self::TENANT,
		];
	}//end round()

	/**
	 * The round's transition event into `booking-open`.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param string $action The transition.
	 * @param string $from The state before.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function opened(array $round, string $action='open-booking', string $from='invitations-sent'): ObjectTransitionedEvent {
		return new ObjectTransitionedEvent(
			object: OrEntityFactory::make($round, 'conference-round'),
			move: new TransitionMove(action: $action, from: $from, to: 'booking-open'),
			scope: new RegisterSchemaRef(register: 'learniq', schema: 'conference-round'),
			actor: new TransitionActor(userId: 'po-leerkracht-09'),
		);
	}//end opened()

	/**
	 * The generator over the in-memory register.
	 *
	 * @return ConferenceFreeSlotGenerator
	 */
	private function generator(): ConferenceFreeSlotGenerator {
		$objectService = $this->createMock(type: ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, $_rbac, $_multitenancy)
		);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				foreach (($this->store->rows[(string)$schema] ?? []) as $row) {
					if ($row['id'] === $id) {
						return OrEntityFactory::make($row, (string)$schema);
					}
				}

				return null;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			fn (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) => $this->store->save((string)($options->target->schema), $object, ($options->uuid))
		);

		$schemas = $this->createMock(type: ListenerSchemaResolver::class);
		$schemas->method('eventRegister')->willReturnCallback(static fn (ObjectTransitionedEvent $event): string => $event->getRegister());
		$schemas->method('eventSchema')->willReturnCallback(static fn (ObjectTransitionedEvent $event): string => $event->getSchema());

		$users = $this->createMock(type: IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => ($uid === 'po-leerkracht-09' ? 'Anna de Vries' : null));

		$timeZone = $this->createMock(type: IDateTimeZone::class);
		$timeZone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Amsterdam'));

		return new ConferenceFreeSlotGenerator(
			objectService: $objectService,
			schemas: $schemas,
			profiles: new LearnerRefResolver(objectService: $objectService),
			users: $users,
			timeZone: $timeZone,
			logger: $this->logger
		);
	}//end generator()
}//end class
