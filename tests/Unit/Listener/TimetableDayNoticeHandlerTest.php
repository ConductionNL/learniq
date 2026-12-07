<?php

/**
 * Learniq TimetableDayNoticeHandler unit tests.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-the-changes-to-her-timetable-of-a-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\TimetableDayNoticeHandler;
use OCA\Learniq\Tests\Support\TransitionScope;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for TimetableDayNoticeHandler: one message per group per day, on the first changed lesson.
 *
 * @covers \OCA\Learniq\Listener\TimetableDayNoticeHandler
 * @uses   \OCA\Learniq\Service\ListenerSchemaResolver
 * @uses   \OCA\Learniq\Service\TimetableDayNotice
 */
class TimetableDayNoticeHandlerTest extends TestCase {

	/**
	 * OpenRegister object access.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objectService;

	/**
	 * The rows saveObject received.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The group's stored lessons.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $stored = [];

	/**
	 * Wire the object service over $stored and record saves.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->saved = [];
		$this->stored = [
			['id' => 'les-1', 'cohortId' => '3hv-b', 'title' => 'Nederlands', 'lessonHour' => 1, 'startsAt' => '2026-10-05T08:30:00+02:00', 'lifecycle' => 'scheduled'],
			['id' => 'les-3', 'cohortId' => '3hv-b', 'title' => 'Economie', 'lessonHour' => 3, 'startsAt' => '2026-10-05T10:30:00+02:00', 'location' => 'Lokaal 0.21', 'lifecycle' => 'scheduled', 'changeReasonKind' => 'room-unavailable'],
			['id' => 'les-7', 'cohortId' => '3hv-b', 'title' => 'Lichamelijke opvoeding', 'lessonHour' => 7, 'startsAt' => '2026-10-05T14:30:00+02:00', 'lifecycle' => 'cancelled', 'changeReasonKind' => 'teacher-absence'],
			['id' => 'les-dinsdag', 'cohortId' => '3hv-b', 'title' => 'Economie', 'lessonHour' => 1, 'startsAt' => '2026-10-06T08:30:00+02:00', 'lifecycle' => 'cancelled'],
		];
		$this->objectService = $this->createMock(originalClassName: ObjectService::class);
		$this->objectService->method('findAll')->willReturnCallback(fn (): array => $this->stored);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				$this->saved[] = $object;
				return $this->createMock(ObjectEntity::class);
			}
		);
	}//end setUp()

	/**
	 * The handler.
	 *
	 * @return TimetableDayNoticeHandler
	 */
	private function handler(): TimetableDayNoticeHandler {
		return new TimetableDayNoticeHandler(objectService: $this->objectService, schemas: TransitionScope::resolver(), logger: new NullLogger());
	}//end handler()

	/**
	 * A cancel transition of one lesson.
	 *
	 * @param array<string, mixed> $lesson The lesson.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function cancelled(array $lesson): ObjectTransitionedEvent {
		$object = $this->createMock(ObjectEntity::class);
		$object->method('jsonSerialize')->willReturn($lesson);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($object);
		$event->method('getRegister')->willReturn(TransitionScope::LEARNIQ_REGISTER_ID);
		$event->method('getSchema')->willReturn(TransitionScope::schemaId('session'));
		$event->method('getAction')->willReturn('cancel');

		return $event;
	}//end cancelled()

	/**
	 * The day's message lands on its first changed lesson only, with both changes.
	 *
	 * @return void
	 */
	public function testTheDaysMessageLandsOnTheFirstChangedLesson(): void {
		$this->handler()->handle($this->cancelled(lesson: $this->stored[2]));

		self::assertCount(1, $this->saved);
		self::assertSame('les-3', $this->saved[0]['id']);
		self::assertSame('Roosterwijziging voor maandag 5 oktober', $this->saved[0]['noticeSubject']);
		self::assertSame('Economie zit het 3e uur in lokaal 0.21. Het 7e uur lichamelijke opvoeding vervalt.', $this->saved[0]['noticeText']);
		self::assertSame('Roosterkamer', $this->saved[0]['senderLine']);
		self::assertTrue($this->saved[0]['pupilNotice']);
		self::assertArrayHasKey('noticeAt', $this->saved[0]);
		self::assertSame('room-unavailable', $this->saved[0]['changeReasonKind']);
	}//end testTheDaysMessageLandsOnTheFirstChangedLesson()

	/**
	 * A message already right is not saved again, so the handler's own save ends there.
	 *
	 * @return void
	 */
	public function testAnUnchangedMessageIsNotSavedAgain(): void {
		$this->handler()->handle($this->cancelled(lesson: $this->stored[2]));
		$this->stored[1] = $this->saved[0];
		$this->saved = [];

		$this->handler()->handle($this->cancelled(lesson: $this->stored[2]));

		self::assertSame([], $this->saved);
	}//end testAnUnchangedMessageIsNotSavedAgain()

	/**
	 * When the earlier change is undone, the message moves to the next changed lesson.
	 *
	 * @return void
	 */
	public function testTheMessageMovesWhenTheFirstChangeIsUndone(): void {
		$this->handler()->handle($this->cancelled(lesson: $this->stored[2]));
		$this->stored[1] = $this->saved[0];
		unset($this->stored[1]['changeReasonKind']);
		$this->saved = [];

		$this->handler()->handle($this->cancelled(lesson: $this->stored[2]));

		self::assertSame(['les-3', 'les-7'], array_column($this->saved, 'id'));
		self::assertFalse($this->saved[0]['pupilNotice']);
		self::assertNull($this->saved[0]['noticeText']);
		self::assertSame('Het 7e uur lichamelijke opvoeding vervalt.', $this->saved[1]['noticeText']);
	}//end testTheMessageMovesWhenTheFirstChangeIsUndone()
}//end class
