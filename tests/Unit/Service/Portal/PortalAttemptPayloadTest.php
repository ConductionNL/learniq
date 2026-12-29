<?php

/**
 * The task lines and the start payload of a portal attempt.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/assessment/spec.md#requirement-a-portal-attempt-follows-every-test-rule-inside-the-endpoints
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Service\AssessmentAccessPolicy;
use OCA\Learniq\Service\Portal\PortalAttemptClock;
use OCA\Learniq\Service\Portal\PortalAttemptCloser;
use OCA\Learniq\Service\Portal\PortalAttemptPayload;
use OCA\Learniq\Service\Portal\PortalAttemptReader;
use OCA\Learniq\Service\Portal\PortalItemPresenter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the task line's fields and state, the frozen item list with its fallback to the test's own list, and the saved answers.
 */
#[CoversClass(PortalAttemptPayload::class)]
class PortalAttemptPayloadTest extends TestCase {

	/**
	 * The reader double.
	 *
	 * @var PortalAttemptReader&MockObject
	 */
	private PortalAttemptReader $reader;

	/**
	 * The presenter double.
	 *
	 * @var PortalItemPresenter&MockObject
	 */
	private PortalItemPresenter $presenter;

	/**
	 * The clock double.
	 *
	 * @var PortalAttemptClock&MockObject
	 */
	private PortalAttemptClock $clock;

	/**
	 * The access policy double.
	 *
	 * @var AssessmentAccessPolicy&MockObject
	 */
	private AssessmentAccessPolicy $policy;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader    = $this->createMock(PortalAttemptReader::class);
		$this->presenter = $this->createMock(PortalItemPresenter::class);
		$this->clock     = $this->createMock(PortalAttemptClock::class);
		$this->policy    = $this->createMock(AssessmentAccessPolicy::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The subject under test.
	 *
	 * @return PortalAttemptPayload
	 */
	private function subject(): PortalAttemptPayload {
		return new PortalAttemptPayload(
			reader: $this->reader,
			presenter: $this->presenter,
			clock: $this->clock,
			policy: $this->policy,
			logger: $this->logger,
		);
	}//end subject()

	/**
	 * A task line carries the test's fields, its extra time and whether it needs a code, and is available without an attempt.
	 *
	 * @return void
	 */
	public function testTaskLineForATestWithoutAnAttemptIsAvailable(): void {
		$exam = [
			'id'               => 7,
			'title'            => 'Fractions',
			'description'      => 'Chapter 3',
			'timeLimitMinutes' => 40,
			'availableUntil'   => '2026-12-31T12:00:00+00:00',
		];
		$this->clock->expects($this->once())->method('extraMinutes')->with($exam, 25.0)->willReturn(10.0);
		$this->policy->expects($this->once())->method('requiresAccessCode')->with($exam)->willReturn(true);

		$this->assertSame(
			expected: [
				'taskId'           => '7',
				'title'            => 'Fractions',
				'description'      => 'Chapter 3',
				'timeLimitMinutes' => 40,
				'extraTimeMinutes' => 10.0,
				'availableUntil'   => '2026-12-31T12:00:00+00:00',
				'needsAccessCode'  => true,
				'state'            => 'available',
				'attemptId'        => null,
			],
			actual: $this->subject()->task(exam: $exam, extra: 25.0, attemptId: null)
		);
	}//end testTaskLineForATestWithoutAnAttemptIsAvailable()

	/**
	 * With an attempt in progress the line names it and takes the in-progress state.
	 *
	 * @return void
	 */
	public function testTaskLineWithAnAttemptIsInProgress(): void {
		$line = $this->subject()->task(exam: ['id' => 'e1'], extra: 0.0, attemptId: 'a-9');

		$this->assertSame(expected: PortalAttemptCloser::IN_PROGRESS, actual: $line['state']);
		$this->assertSame(expected: 'a-9', actual: $line['attemptId']);
		$this->assertSame(expected: 'e1', actual: $line['taskId']);
		$this->assertSame(expected: '', actual: $line['title']);
		$this->assertSame(expected: '', actual: $line['description']);
		$this->assertNull(actual: $line['timeLimitMinutes']);
		$this->assertNull(actual: $line['availableUntil']);
	}//end testTaskLineWithAnAttemptIsInProgress()

	/**
	 * The start payload lists the drawn items the reader finds, skips refs it cannot find, and returns the saved answers by item.
	 *
	 * @return void
	 */
	public function testStartPayloadListsDrawnItemsAndSavedAnswers(): void {
		$deadline = new DateTimeImmutable('2026-12-29T11:00:00+00:00');
		$now      = new DateTimeImmutable('2026-12-29T10:00:00+00:00');
		$attempt  = [
			'id'           => 'a1',
			'drawnItemRefs' => [
				['itemId' => 'i1', 'points' => 2],
				['itemId' => 'gone'],
				['itemId' => ''],
				'not-a-ref',
				['points' => 5],
			],
			'responses'    => [
				['itemId' => 'i1', 'response' => ['value' => 'B']],
				['itemId' => 'i2'],
				'junk',
				['response' => ['value' => 'X']],
			],
		];
		$exam     = ['id' => 'e1', 'title' => 'Fractions', 'itemRefs' => [['itemId' => 'unused']]];

		$this->clock->method('deadline')->with($attempt, $exam, 0.0)->willReturn($deadline);
		$this->reader->method('item')->willReturnCallback(
			static fn (string $id): ?array => ['i1' => ['id' => 'i1']][$id] ?? null
		);
		$this->presenter->expects($this->once())->method('present')
			->with(['id' => 'i1'], ['itemId' => 'i1', 'points' => 2])
			->willReturn(['presented' => 'i1']);
		$this->logger->expects($this->never())->method('warning');

		$payload = $this->subject()->attempt(exam: $exam, attempt: $attempt, extra: 0.0, now: $now);

		$this->assertSame(expected: 'a1', actual: $payload['attemptId']);
		$this->assertSame(expected: 'Fractions', actual: $payload['title']);
		$this->assertSame(expected: '2026-12-29T10:00:00+00:00', actual: $payload['serverNow']);
		$this->assertSame(expected: '2026-12-29T11:00:00+00:00', actual: $payload['deadlineAt']);
		$this->assertSame(expected: [['presented' => 'i1']], actual: $payload['items']);
		$this->assertIsObject(actual: $payload['responses']);
		$this->assertEquals(expected: (object) ['i1' => 'B', 'i2' => null], actual: $payload['responses']);
	}//end testStartPayloadListsDrawnItemsAndSavedAnswers()

	/**
	 * When the draw left no item the test's own list is used, and the empty draw is logged.
	 *
	 * @return void
	 */
	public function testEmptyDrawFallsBackToTheTestsItemListAndLogs(): void {
		$attempt = ['id' => 'a2', 'drawnItemRefs' => []];
		$exam    = ['id' => 'e1', 'itemRefs' => [['itemId' => 'f1'], ['itemId' => 'f2']]];

		$this->clock->method('deadline')->willReturn(null);
		$this->reader->method('item')->willReturnCallback(static fn (string $id): array => ['id' => $id]);
		$this->presenter->method('present')->willReturnCallback(
			static fn (array $item, array $ref): array => ['item' => $item['id'], 'ref' => $ref['itemId']]
		);
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('has no drawn items'),
			['id' => 'a2']
		);

		$payload = $this->subject()->attempt(
			exam: $exam,
			attempt: $attempt,
			extra: 10.0,
			now: new DateTimeImmutable('2026-12-29T10:00:00+00:00')
		);

		$this->assertSame(
			expected: [['item' => 'f1', 'ref' => 'f1'], ['item' => 'f2', 'ref' => 'f2']],
			actual: $payload['items']
		);
		$this->assertNull(actual: $payload['deadlineAt']);
		$this->assertSame(expected: '', actual: $payload['title']);
		$this->assertEquals(expected: (object) [], actual: $payload['responses']);
	}//end testEmptyDrawFallsBackToTheTestsItemListAndLogs()
}//end class
