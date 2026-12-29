<?php

/**
 * Learniq SessionMoveNoticeHandler unit tests.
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
 * @spec openspec/specs/timetabling/spec.md#requirement-a-lesson-moved-to-another-room-or-time-notifies-the-affected-learners-and-parents
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\SessionChangeNoticeHandlerInterface;
use OCA\Learniq\Listener\SessionMoveNoticeHandler;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\TransitionScope;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCP\EventDispatcher\Event;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for SessionMoveNoticeHandler: one lesson moved to another room or time.
 */
#[CoversClass(\OCA\Learniq\Listener\SessionMoveNoticeHandler::class)]
#[UsesClass(\OCA\Learniq\Service\ListenerSchemaResolver::class)]
class SessionMoveNoticeHandlerTest extends TestCase {

	private const ROOM_214 = 'room-2-14';
	private const ROOM_108 = 'room-1-08';

	/**
	 * OpenRegister object access.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objectService;

	/**
	 * The rows saveObject received.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * Wire the object service: two rooms, and saves recorded.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->saved = [];
		$this->objectService = $this->createMock(originalClassName: ObjectService::class);
		$this->objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$schema = $options?->schema;
				$rooms = [
					self::ROOM_214 => ['id' => self::ROOM_214, 'name' => '2.14'],
					self::ROOM_108 => ['id' => self::ROOM_108, 'name' => '1.08'],
				];
				if ($schema === 'room' && isset($rooms[$id]) === true) {
					return OrEntityFactory::make($rooms[$id], 'room');
				}

				return null;
			}
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$this->saved[] = $object;
				return OrEntityFactory::make($object, (string)$options->target->schema, (string)$options->target->register);
			}
		);
	}//end setUp()

	/**
	 * The handler, with the group's learners and their listed parents.
	 *
	 * @param LoggerInterface|null $logger Logger to use (default: a NullLogger).
	 *
	 * @return SessionMoveNoticeHandler
	 */
	private function handler(?LoggerInterface $logger=null): SessionMoveNoticeHandler {
		$notices = $this->createMock(originalClassName: SessionChangeNoticeHandlerInterface::class);
		$notices->method('affectedPeople')->willReturn(['learnerIds' => ['fenna', 'daan'], 'parentIds' => ['parent-fenna']]);

		return new SessionMoveNoticeHandler(
			objectService: $this->objectService,
			notices: $notices,
			schemas: TransitionScope::resolver(),
			logger: ($logger ?? new NullLogger())
		);
	}//end handler()

	/**
	 * Next Tuesday's "Wiskunde B, 4 havo" lesson in room 2.14 at 10:15.
	 *
	 * @param array<string,mixed> $changes Fields to override.
	 *
	 * @return array<string,mixed>
	 */
	private function lesson(array $changes=[]): array {
		return array_merge(
			[
				'id' => 'session-1',
				'title' => 'Wiskunde B, 4 havo',
				'cohortId' => 'cohort-4h',
				'roomId' => self::ROOM_214,
				'location' => null,
				'startsAt' => '2026-11-17T10:15:00+01:00',
				'endsAt' => '2026-11-17T11:05:00+01:00',
				'lifecycle' => 'scheduled',
				'changeBatchId' => null,
				'tenant_id' => 'tenant-a',
			],
			$changes
		);
	}//end lesson()

	/**
	 * Dispatch an update from one lesson state to another.
	 *
	 * @param array<string,mixed> $old The lesson before.
	 * @param array<string,mixed> $new The lesson after.
	 *
	 * @return void
	 */
	private function update(array $old, array $new): void {
		$this->handler()->handle(
			new ObjectUpdatedEvent(OrEntityFactory::make($new, 'session'), OrEntityFactory::make($old, 'session'))
		);
	}//end update()

	/**
	 * Scenario: a single lesson moves to another room.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#scenario-a-single-lesson-moves-to-another-room
	 */
	public function testASingleLessonMovedToAnotherRoomNotifiesTheGroupAndParents(): void {
		$this->update(old: $this->lesson(), new: $this->lesson(changes: ['roomId' => self::ROOM_108]));

		self::assertCount(expectedCount: 1, haystack: $this->saved);
		$row = $this->saved[0];
		self::assertSame(expected: ['fenna', 'daan'], actual: $row['affectedLearnerIds']);
		self::assertSame(expected: ['parent-fenna'], actual: $row['affectedParentIds']);
		self::assertSame(expected: 'Wiskunde B, 4 havo, 17-11-2026 10:15, 1.08', actual: $row['moveNotice']);
		self::assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', string: $row['movedAt']);
		self::assertSame(expected: self::ROOM_108, actual: $row['roomId']);
	}//end testASingleLessonMovedToAnotherRoomNotifiesTheGroupAndParents()

	/**
	 * Scenario: a lesson moves to another time — the notice names the new time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#scenario-a-lesson-moves-to-another-time
	 */
	public function testALessonMovedToAnotherTimeNamesTheNewTime(): void {
		$this->update(
			old: $this->lesson(),
			new: $this->lesson(changes: ['startsAt' => '2026-11-17T13:00:00+01:00', 'endsAt' => '2026-11-17T13:50:00+01:00'])
		);

		self::assertCount(expectedCount: 1, haystack: $this->saved);
		self::assertSame(expected: 'Wiskunde B, 4 havo, 17-11-2026 13:00', actual: $this->saved[0]['moveNotice']);
		self::assertSame(expected: ['fenna', 'daan'], actual: $this->saved[0]['affectedLearnerIds']);
	}//end testALessonMovedToAnotherTimeNamesTheNewTime()

	/**
	 * A lesson moved to another room records the room it left, for the week grid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#scenario-a-change-from-the-roosterkamer
	 */
	public function testARoomMoveRecordsTheRoomItLeft(): void {
		$this->update(old: $this->lesson(), new: $this->lesson(changes: ['roomId' => self::ROOM_108]));

		self::assertSame(expected: '2.14', actual: $this->saved[0]['movedFromRoom']);
	}//end testARoomMoveRecordsTheRoomItLeft()

	/**
	 * A lesson moved in time only records no room it left.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#scenario-a-change-from-the-roosterkamer
	 */
	public function testATimeMoveRecordsNoRoomItLeft(): void {
		$this->update(
			old: $this->lesson(),
			new: $this->lesson(changes: ['startsAt' => '2026-11-17T13:00:00+01:00', 'endsAt' => '2026-11-17T13:50:00+01:00'])
		);

		self::assertSame(expected: '', actual: $this->saved[0]['movedFromRoom']);
	}//end testATimeMoveRecordsNoRoomItLeft()

	/**
	 * A location move records the location it left.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/personal-timetable/spec.md#scenario-a-change-from-the-roosterkamer
	 */
	public function testALocationMoveRecordsTheLocationItLeft(): void {
		$this->update(
			old: $this->lesson(changes: ['roomId' => null, 'location' => 'Gym']),
			new: $this->lesson(changes: ['roomId' => null, 'location' => 'Aula'])
		);

		self::assertSame(expected: 'Gym', actual: $this->saved[0]['movedFromRoom']);
	}//end testALocationMoveRecordsTheLocationItLeft()

	/**
	 * A lesson without a room row names its location label.
	 *
	 * @return void
	 */
	public function testALocationChangeNamesTheNewLocation(): void {
		$this->update(
			old: $this->lesson(changes: ['roomId' => null, 'location' => '2.14']),
			new: $this->lesson(changes: ['roomId' => null, 'location' => 'Aula'])
		);

		self::assertSame(expected: 'Wiskunde B, 4 havo, 17-11-2026 10:15, Aula', actual: $this->saved[0]['moveNotice']);
	}//end testALocationChangeNamesTheNewLocation()

	/**
	 * The same moment written in another offset is not a move.
	 *
	 * @return void
	 */
	public function testTheSameStartInAnotherOffsetIsNoMove(): void {
		$this->update(old: $this->lesson(), new: $this->lesson(changes: ['startsAt' => '2026-11-17T09:15:00+00:00']));

		self::assertSame(expected: [], actual: $this->saved);
	}//end testTheSameStartInAnotherOffsetIsNoMove()

	/**
	 * Scenario context: a batch change sends its own one message, so the lesson sends none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#scenario-a-coordinator-moves-three-weeks-of-a-lesson-to-another-room
	 */
	public function testALessonChangedByABatchSendsNoMessageOfItsOwn(): void {
		$this->update(old: $this->lesson(), new: $this->lesson(changes: ['roomId' => self::ROOM_108, 'changeBatchId' => 'batch-1']));
		$this->update(
			old: $this->lesson(changes: ['roomId' => self::ROOM_108, 'changeBatchId' => 'batch-1']),
			new: $this->lesson(changes: ['changeBatchId' => null])
		);

		self::assertSame(expected: [], actual: $this->saved);
	}//end testALessonChangedByABatchSendsNoMessageOfItsOwn()

	/**
	 * A lesson once in a batch that later moves on its own is notified.
	 *
	 * @return void
	 */
	public function testALaterSingleMoveOfALessonOnceInABatchIsNotified(): void {
		$this->update(
			old: $this->lesson(changes: ['changeBatchId' => 'batch-1']),
			new: $this->lesson(changes: ['changeBatchId' => 'batch-1', 'roomId' => self::ROOM_108])
		);

		self::assertCount(expectedCount: 1, haystack: $this->saved);
	}//end testALaterSingleMoveOfALessonOnceInABatchIsNotified()

	/**
	 * The handler's own write (room and time unchanged) does not trigger it again; nor does an edit of other fields.
	 *
	 * @return void
	 */
	public function testAnUpdateThatMovesNothingWritesNothing(): void {
		$moved = $this->lesson(changes: ['roomId' => self::ROOM_108]);
		$this->update(old: $moved, new: array_merge($moved, ['moveNotice' => 'x', 'movedAt' => '2026-11-15T10:00:00+00:00']));
		$this->update(old: $this->lesson(), new: $this->lesson(changes: ['title' => 'Wiskunde B']));

		self::assertSame(expected: [], actual: $this->saved);
	}//end testAnUpdateThatMovesNothingWritesNothing()

	/**
	 * A cancelled lesson is told by its cancel notice, not a move notice.
	 *
	 * @return void
	 */
	public function testACancelledLessonGetsNoMoveNotice(): void {
		$this->update(old: $this->lesson(), new: $this->lesson(changes: ['lifecycle' => 'cancelled', 'roomId' => self::ROOM_108]));

		self::assertSame(expected: [], actual: $this->saved);
	}//end testACancelledLessonGetsNoMoveNotice()

	/**
	 * Another schema's update is ignored.
	 *
	 * @return void
	 */
	public function testAnotherSchemasUpdateIsIgnored(): void {
		$this->handler()->handle(
			new ObjectUpdatedEvent(
				OrEntityFactory::make($this->lesson(changes: ['roomId' => self::ROOM_108]), 'room'),
				OrEntityFactory::make($this->lesson(), 'room')
			)
		);

		self::assertSame(expected: [], actual: $this->saved);
	}//end testAnotherSchemasUpdateIsIgnored()

	/**
	 * An event that is not an update, or an update without an old object, writes nothing.
	 *
	 * @return void
	 */
	public function testANonUpdateEventOrAnUpdateWithoutOldObjectIsIgnored(): void {
		$this->handler()->handle(new Event());
		$this->handler()->handle(
			new ObjectUpdatedEvent(OrEntityFactory::make($this->lesson(changes: ['roomId' => self::ROOM_108]), 'session'), null)
		);

		self::assertSame(expected: [], actual: $this->saved);
	}//end testANonUpdateEventOrAnUpdateWithoutOldObjectIsIgnored()

	/**
	 * A failing save is logged as a warning naming the session, not rethrown.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndSwallowed(): void {
		$this->objectService = $this->createMock(originalClassName: ObjectService::class);
		$this->objectService->method('saveObject')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'Could not write the move notice'),
			['id' => 'session-1', 'msg' => 'db down']
		);

		$this->handler(logger: $logger)->handle(
			new ObjectUpdatedEvent(
				OrEntityFactory::make($this->lesson(changes: ['roomId' => null, 'location' => 'Aula']), 'session'),
				OrEntityFactory::make($this->lesson(changes: ['roomId' => null, 'location' => 'Gym']), 'session')
			)
		);
	}//end testAFailingSaveIsLoggedAndSwallowed()

	/**
	 * A lesson moved to another room and another time reports both.
	 *
	 * @return void
	 */
	public function testARoomAndTimeMoveIsReportedAsBoth(): void {
		$move = $this->handler()->moveOf(
			old: $this->lesson(),
			new: $this->lesson(changes: ['roomId' => self::ROOM_108, 'startsAt' => '2026-11-17T13:00:00+01:00'])
		);

		self::assertSame(expected: 'room-and-time', actual: $move);
	}//end testARoomAndTimeMoveIsReportedAsBoth()

	/**
	 * A start time appearing where none was readable counts as a time move; two unreadable times do not.
	 *
	 * @return void
	 */
	public function testAnUnreadableStartTimeComparesOnlyEqualToAnotherUnreadableOne(): void {
		$handler = $this->handler();

		self::assertSame(
			expected: 'time',
			actual: $handler->moveOf(old: $this->lesson(changes: ['startsAt' => null]), new: $this->lesson())
		);
		self::assertNull(
			actual: $handler->moveOf(old: $this->lesson(changes: ['startsAt' => 'garbage']), new: $this->lesson(changes: ['startsAt' => '  ']))
		);
	}//end testAnUnreadableStartTimeComparesOnlyEqualToAnotherUnreadableOne()

	/**
	 * A notice for a lesson with no title, an unreadable time and no room or location is empty.
	 *
	 * @return void
	 */
	public function testANoticeWithNothingReadableIsEmpty(): void {
		$text = $this->handler()->noticeText(
			session: ['title' => '  ', 'startsAt' => 'not a date', 'roomId' => null, 'location' => null],
			move: 'room'
		);

		self::assertSame(expected: '', actual: $text);
	}//end testANoticeWithNothingReadableIsEmpty()

	/**
	 * An unknown room falls back to the location label; a time move never names the room.
	 *
	 * @return void
	 */
	public function testAnUnknownRoomFallsBackToTheLocationAndATimeMoveOmitsTheRoom(): void {
		$handler = $this->handler();
		$session = ['title' => 'Biologie', 'startsAt' => '2026-11-17T08:30:00+01:00', 'roomId' => 'room-gone', 'location' => ' Aula '];

		self::assertSame(expected: 'Biologie, 17-11-2026 08:30, Aula', actual: $handler->noticeText(session: $session, move: 'room'));
		self::assertSame(expected: 'Biologie, 17-11-2026 08:30', actual: $handler->noticeText(session: $session, move: 'time'));
	}//end testAnUnknownRoomFallsBackToTheLocationAndATimeMoveOmitsTheRoom()
}//end class
