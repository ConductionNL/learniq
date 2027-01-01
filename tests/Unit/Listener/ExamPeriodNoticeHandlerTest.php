<?php

/**
 * Learniq ExamPeriodNoticeHandler unit tests.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-that-her-test-week-schedule-is-ready
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\ExamPeriodNoticeHandler;
use OCA\Learniq\Tests\Support\TransitionScope;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for ExamPeriodNoticeHandler: publishing a test week writes its pupils' message.
 */
#[CoversClass(\OCA\Learniq\Listener\ExamPeriodNoticeHandler::class)]
#[UsesClass(\OCA\Learniq\Service\ListenerSchemaResolver::class)]
#[UsesClass(\OCA\Learniq\Service\TestWeekNotice::class)]
class ExamPeriodNoticeHandlerTest extends TestCase {

	/**
	 * OpenRegister object access.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objectService;

	/**
	 * Wire the object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(type: ObjectService::class);
	}//end setUp()

	/**
	 * Toetsweek 1 of 3HV-B.
	 *
	 * @return array<string, mixed>
	 */
	private function period(): array {
		return [
			'id' => 'period-1',
			'name' => 'Toetsweek 1',
			'startsOn' => '2026-11-09',
			'endsOn' => '2026-11-13',
			'cohortIds' => ['cohort-3hv-b'],
			'pupilNote' => 'Kijk goed welke toetsen meetellen voor je schoolexamen.',
			'senderLine' => 'Meneer Smit, teamleider bovenbouw',
			'lifecycle' => 'published',
		];
	}//end period()

	/**
	 * A transition event on a Learniq schema.
	 *
	 * @param string               $action The transition.
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $data   The object.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function event(string $action, string $schema, array $data): ObjectTransitionedEvent {
		$object = $this->createMock(ObjectEntity::class);
		$object->method('jsonSerialize')->willReturn($data);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($object);
		$event->method('getRegister')->willReturn(TransitionScope::LEARNIQ_REGISTER_ID);
		$event->method('getSchema')->willReturn(TransitionScope::schemaId($schema));
		$event->method('getAction')->willReturn($action);

		return $event;
	}//end event()

	/**
	 * The handler.
	 *
	 * @return ExamPeriodNoticeHandler
	 */
	private function handler(): ExamPeriodNoticeHandler {
		return new ExamPeriodNoticeHandler(
			objectService: $this->objectService,
			schemas: TransitionScope::resolver(),
			logger: new NullLogger()
		);
	}//end handler()

	/**
	 * Publishing writes the line, the text, the moment and the flag, and keeps the week.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-fenna-reads-that-toetsweek-1-is-ready
	 */
	public function testPublishingWritesThePupilsMessage(): void {
		$saved = [];
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntity {
				$saved = $object;
				return $this->createMock(ObjectEntity::class);
			}
		);

		$this->handler()->handle($this->event(action: 'publish', schema: 'exam-period', data: $this->period()));

		self::assertSame('Toetsweek 1: je rooster staat klaar', $saved['noticeSubject']);
		self::assertSame('De toetsweek is van 9 tot en met 13 november. Kijk goed welke toetsen meetellen voor je schoolexamen.', $saved['noticeText']);
		self::assertTrue($saved['pupilNotice']);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $saved['noticeAt']);
		self::assertSame('Meneer Smit, teamleider bovenbouw', $saved['senderLine']);
		self::assertSame('published', $saved['lifecycle']);
		self::assertSame(['cohort-3hv-b'], $saved['cohortIds']);
	}//end testPublishingWritesThePupilsMessage()

	/**
	 * Closing a test week, or publishing another schema, writes nothing.
	 *
	 * @return void
	 */
	public function testOtherTransitionsWriteNothing(): void {
		$this->objectService->expects($this->never())->method('saveObject');

		$this->handler()->handle($this->event(action: 'close', schema: 'exam-period', data: $this->period()));
		$this->handler()->handle($this->event(action: 'publish', schema: 'assignment', data: $this->period()));
	}//end testOtherTransitionsWriteNothing()

	/**
	 * A test week without an id writes nothing.
	 *
	 * @return void
	 */
	public function testATestWeekWithoutAnIdWritesNothing(): void {
		$this->objectService->expects($this->never())->method('saveObject');
		$logger = new \OCA\Learniq\Tests\Support\CapturingLogger();
		$period = $this->period();
		unset($period['id']);

		(new ExamPeriodNoticeHandler(objectService: $this->objectService, schemas: TransitionScope::resolver(), logger: $logger))
			->handle($this->event(action: 'publish', schema: 'exam-period', data: $period));

		self::assertStringContainsString('Test week has no id; no message written.', $logger->dump());
	}//end testATestWeekWithoutAnIdWritesNothing()
}//end class
