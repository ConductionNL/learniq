<?php

/**
 * Learniq CohortTalkRoomProvisioner unit tests.
 *
 * A Cohort that becomes active with no Talk conversation linked gets one
 * named after it, linked through OpenRegister's TalkLinkService, with its
 * active learners added; a cohort with a room gets no second one, and with
 * Talk off nothing is created.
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
 * @spec openspec/specs/school-structure/spec.md#requirement-a-new-cohort-gets-its-own-talk-room-automatically
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\CohortTalkRoomProvisioner;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\TransitionScope;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\TalkLink\RoomCreation;
use OCA\OpenRegister\Service\TalkLinkService;
use OCA\Talk\Manager as TalkManager;
use OCA\Talk\Room as TalkRoom;
use OCA\Talk\Service\ParticipantService as TalkParticipantService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

require_once __DIR__ . '/../../Support/SlugMapper.php';
require_once __DIR__ . '/../../Support/TransitionScope.php';

#[CoversClass(\OCA\Learniq\Listener\CohortTalkRoomProvisioner::class)]
#[UsesClass(\OCA\Learniq\Support\SerialisedRow::class)]
#[UsesClass(\OCA\Learniq\Service\ListenerSchemaResolver::class)]
#[UsesClass(\OCA\Learniq\Service\ListenerSlugContract::class)]
class CohortTalkRoomProvisionerTest extends TestCase {

	private TalkLinkService&MockObject $talkLinks;
	private ObjectService&MockObject $objects;
	private TalkManager&MockObject $manager;
	private TalkParticipantService&MockObject $participants;

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->talkLinks = $this->createMock(originalClassName: TalkLinkService::class);
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->manager = $this->createMock(originalClassName: TalkManager::class);
		$this->participants = $this->createMock(originalClassName: TalkParticipantService::class);
	}//end setUp()

	/**
	 * The provisioner under test, with a container that resolves Talk.
	 *
	 * @param LoggerInterface|null $logger The logger; a mock when absent.
	 *
	 * @return CohortTalkRoomProvisioner
	 */
	private function provisioner(?LoggerInterface $logger=null): CohortTalkRoomProvisioner {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				'OCA\\Talk\\Manager' => $this->manager,
				'OCA\\Talk\\Service\\ParticipantService' => $this->participants,
				default => throw new RuntimeException('Unexpected container lookup: ' . $id),
			}
		);

		return new CohortTalkRoomProvisioner(
			talkLinkService: $this->talkLinks,
			objectService: $this->objects,
			container: $container,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			schemas: TransitionScope::resolver()
		);
	}//end provisioner()

	/**
	 * A transition event on a learniq object.
	 *
	 * @param string              $schema The schema slug.
	 * @param string              $to     The state moved to.
	 * @param array<string,mixed> $data   The object's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function event(string $schema, string $to, array $data): ObjectTransitionedEvent {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		$entity->method('getUuid')->willReturn($data['id'] ?? null);

		$event = $this->createMock(originalClassName: ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($entity);
		$event->method('getRegister')->willReturn(TransitionScope::LEARNIQ_REGISTER_ID);
		$event->method('getSchema')->willReturn(TransitionScope::schemaId($schema));
		$event->method('getTo')->willReturn($to);

		return $event;
	}//end event()

	/**
	 * A new active cohort gets one room named after it, linked to the
	 * cohort, with its active learners as participants.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-coordinator-activates-a-new-cohort
	 */
	public function testANewActiveCohortGetsOneLinkedRoomWithItsLearners(): void {
		$this->talkLinks->method('isTalkAvailable')->willReturn(true);
		$this->talkLinks->method('getLinkedRooms')->with('cohort-1')->willReturn([]);

		$created = null;
		$this->talkLinks->expects(self::once())->method('createAndLinkRoom')->willReturnCallback(
			function (RoomCreation $creation) use (&$created): TalkLink {
				$created = $creation;
				return self::link('tok-1');
			}
		);

		$this->objects->expects(self::once())->method('findAll')->with(
			[
				'filters' => [
					'register' => 'learniq',
					'schema' => 'enrolment',
					'cohortId' => 'cohort-1',
					'lifecycle' => 'active',
				],
			]
		)->willReturn([['learnerId' => 'fenna'], ['learnerId' => 'daan'], ['learnerId' => ''], ['learnerId' => 'fenna']]);

		$room = $this->createMock(originalClassName: TalkRoom::class);
		$this->manager->method('getRoomByToken')->with('tok-1')->willReturn($room);
		$this->participants->expects(self::once())->method('addUsers')->with(
			$room,
			[['actorType' => 'users', 'actorId' => 'fenna'], ['actorType' => 'users', 'actorId' => 'daan']]
		);

		$this->provisioner()->handle($this->event(schema: 'cohort', to: 'active', data: ['id' => 'cohort-1', 'name' => ' Verpleegkunde 2027 ']));

		self::assertInstanceOf(expected: RoomCreation::class, actual: $created);
		self::assertSame(expected: 'Verpleegkunde 2027', actual: $created->roomName);
		self::assertSame(expected: 2, actual: $created->roomType);
		self::assertSame(expected: 'cohort-1', actual: $created->object->objectUuid);
		self::assertSame(expected: (int)TransitionScope::LEARNIQ_REGISTER_ID, actual: $created->object->registerId);
		self::assertSame(expected: (int)TransitionScope::schemaId('cohort'), actual: $created->object->schemaId);
	}//end testANewActiveCohortGetsOneLinkedRoomWithItsLearners()

	/**
	 * A cohort with no active learners yet gets its room and no participant call.
	 *
	 * @return void
	 */
	public function testACohortWithoutActiveLearnersGetsAnEmptyRoom(): void {
		$this->talkLinks->method('isTalkAvailable')->willReturn(true);
		$this->talkLinks->method('getLinkedRooms')->willReturn([]);
		$this->talkLinks->expects(self::once())->method('createAndLinkRoom')->willReturn(self::link('tok-1'));
		$this->objects->method('findAll')->willReturn([]);
		$this->participants->expects(self::never())->method('addUsers');

		$this->provisioner()->handle($this->event(schema: 'cohort', to: 'active', data: ['id' => 'cohort-1', 'name' => 'Klas 1A']));
	}//end testACohortWithoutActiveLearnersGetsAnEmptyRoom()

	/**
	 * A room linked without a token is no room: no learners are read or added.
	 *
	 * @return void
	 */
	public function testARoomWithoutATokenAddsNobody(): void {
		$this->talkLinks->method('isTalkAvailable')->willReturn(true);
		$this->talkLinks->method('getLinkedRooms')->willReturn([]);
		$this->talkLinks->expects(self::once())->method('createAndLinkRoom')->willReturn(self::link(''));
		$this->objects->expects(self::never())->method('findAll');
		$this->participants->expects(self::never())->method('addUsers');

		$this->provisioner()->handle($this->event(schema: 'cohort', to: 'active', data: ['id' => 'cohort-1', 'name' => 'Klas 1A']));
	}//end testARoomWithoutATokenAddsNobody()

	/**
	 * Adding the learners fails soft: logged, and the room stays.
	 *
	 * @return void
	 */
	public function testAddingTheLearnersFailsSoft(): void {
		$this->talkLinks->method('isTalkAvailable')->willReturn(true);
		$this->talkLinks->method('getLinkedRooms')->willReturn([]);
		$this->talkLinks->expects(self::once())->method('createAndLinkRoom')->willReturn(self::link('tok-1'));
		$this->objects->method('findAll')->willReturn([['learnerId' => 'fenna']]);
		$this->manager->method('getRoomByToken')->willThrowException(new RuntimeException('room gone'));
		$this->participants->expects(self::never())->method('addUsers');
		$logger = new CapturingLogger();

		$this->provisioner(logger: $logger)->handle($this->event(schema: 'cohort', to: 'active', data: ['id' => 'cohort-1', 'name' => 'Klas 1A']));

		self::assertCount(1, $logger->records);
		self::assertSame('warning', $logger->records[0]['level']);
		self::assertSame(['cohort' => 'cohort-1', 'msg' => 'room gone'], $logger->records[0]['context']);
	}//end testAddingTheLearnersFailsSoft()

	/**
	 * A cohort that already has a room gets no second one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-cohort-that-already-has-a-room
	 */
	public function testACohortWithARoomGetsNoSecondOne(): void {
		$this->talkLinks->method('isTalkAvailable')->willReturn(true);
		$this->talkLinks->method('getLinkedRooms')->with('cohort-1')->willReturn([['roomToken' => 'existing']]);
		$this->talkLinks->expects(self::never())->method('createAndLinkRoom');
		$this->participants->expects(self::never())->method('addUsers');

		$this->provisioner()->handle($this->event(schema: 'cohort', to: 'active', data: ['id' => 'cohort-1', 'name' => 'Klas 1A']));
	}//end testACohortWithARoomGetsNoSecondOne()

	/**
	 * With Talk off nothing is created and nothing is looked up.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-talk-is-not-available
	 */
	public function testTalkOffCreatesNothing(): void {
		$this->talkLinks->method('isTalkAvailable')->willReturn(false);
		$this->talkLinks->expects(self::never())->method('getLinkedRooms');
		$this->talkLinks->expects(self::never())->method('createAndLinkRoom');

		$this->provisioner()->handle($this->event(schema: 'cohort', to: 'active', data: ['id' => 'cohort-1', 'name' => 'Klas 1A']));
	}//end testTalkOffCreatesNothing()

	/**
	 * A refused room (no user session, Talk error) is logged, not thrown,
	 * and no learner is looked up.
	 *
	 * @return void
	 */
	public function testARefusedRoomFailsSoft(): void {
		$this->talkLinks->method('isTalkAvailable')->willReturn(true);
		$this->talkLinks->method('getLinkedRooms')->willReturn([]);
		$this->talkLinks->method('createAndLinkRoom')->willThrowException(new \Exception('No user logged in'));
		$this->objects->expects(self::never())->method('findAll');

		$this->provisioner()->handle($this->event(schema: 'cohort', to: 'active', data: ['id' => 'cohort-1', 'name' => 'Klas 1A']));
		$this->addToAssertionCount(1);
	}//end testARefusedRoomFailsSoft()

	/**
	 * Other transitions, other schemas, other events and a nameless cohort
	 * create nothing.
	 *
	 * @return void
	 */
	public function testOnlyANamedCohortBecomingActiveCounts(): void {
		$this->talkLinks->method('isTalkAvailable')->willReturn(true);
		$this->talkLinks->method('getLinkedRooms')->willReturn([]);
		$this->talkLinks->expects(self::never())->method('createAndLinkRoom');

		$provisioner = $this->provisioner();
		$provisioner->handle($this->event(schema: 'cohort', to: 'completed', data: ['id' => 'cohort-1', 'name' => 'Klas 1A']));
		$provisioner->handle($this->event(schema: 'enrolment', to: 'active', data: ['id' => 'enr-1', 'name' => 'Klas 1A']));
		$provisioner->handle($this->event(schema: 'cohort', to: 'active', data: ['id' => 'cohort-1', 'name' => '  ']));
		$provisioner->handle($this->createMock(originalClassName: Event::class));
	}//end testOnlyANamedCohortBecomingActiveCounts()

	/**
	 * A link to a room, built the way OpenRegister's TalkLink entity is: no
	 * constructor arguments, the token through its setter.
	 *
	 * @param string $roomToken The room's token.
	 *
	 * @return TalkLink
	 */
	private static function link(string $roomToken): TalkLink {
		$link = new TalkLink();
		$link->setRoomToken($roomToken);
		return $link;
	}//end link()
}//end class
