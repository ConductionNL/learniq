<?php

/**
 * Finding the open attempt, closing the ones out of time, and handing attempts in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/assessment/spec.md#requirement-a-portal-attempt-follows-every-test-rule-inside-the-endpoints
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTime;
use DateTimeImmutable;
use OCA\Learniq\Service\Portal\PortalAttemptClock;
use OCA\Learniq\Service\Portal\PortalAttemptCloser;
use OCA\Learniq\Service\Portal\PortalAttemptReader;
use OCA\Learniq\Service\Portal\PortalAttemptWriter;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins which attempt stays open, when an attempt is handed in, and that a hand-in is stamped once and always submitted.
 */
#[CoversClass(PortalAttemptCloser::class)]
class PortalAttemptCloserTest extends TestCase {

	/**
	 * The reader double.
	 *
	 * @var PortalAttemptReader&MockObject
	 */
	private PortalAttemptReader $reader;

	/**
	 * The writer double.
	 *
	 * @var PortalAttemptWriter&MockObject
	 */
	private PortalAttemptWriter $writer;

	/**
	 * The clock double.
	 *
	 * @var PortalAttemptClock&MockObject
	 */
	private PortalAttemptClock $clock;

	/**
	 * The time factory double.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory $time;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The pupil.
	 *
	 * @var PortalLearner
	 */
	private PortalLearner $learner;

	/**
	 * Build the doubles and a fixed current time.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader = $this->createMock(PortalAttemptReader::class);
		$this->writer = $this->createMock(PortalAttemptWriter::class);
		$this->clock  = $this->createMock(PortalAttemptClock::class);
		$this->time   = $this->createMock(ITimeFactory::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->time->method('getDateTime')->willReturn(new DateTime('2026-12-29T10:00:00.123+00:00'));
		$this->learner = new PortalLearner(
			profileRef: 'p1',
			ncUserId: 'pupil1',
			tenantId: 't1',
			user: $this->createMock(IUser::class)
		);
	}//end setUp()

	/**
	 * The subject under test.
	 *
	 * @return PortalAttemptCloser
	 */
	private function subject(): PortalAttemptCloser {
		return new PortalAttemptCloser(
			reader: $this->reader,
			writer: $this->writer,
			clock: $this->clock,
			time: $this->time,
			logger: $this->logger,
		);
	}//end subject()

	/**
	 * The current time has second precision and carries its offset.
	 *
	 * @return void
	 */
	public function testNowIsTheFactoryTimeAtSecondPrecision(): void {
		$this->assertSame(expected: '2026-12-29T10:00:00+00:00', actual: $this->subject()->now()->format('c'));
	}//end testNowIsTheFactoryTimeAtSecondPrecision()

	/**
	 * The extra time is read for the pupil's own account and the named test.
	 *
	 * @return void
	 */
	public function testExtraForReadsTheAccommodationsOfThePupil(): void {
		$this->reader->expects($this->once())->method('accommodations')->with('pupil1')->willReturn([['id' => 'acc']]);
		$this->clock->expects($this->once())->method('extraTimePercentage')->with([['id' => 'acc']], 'e1')->willReturn(25.0);

		$this->assertSame(expected: 25.0, actual: $this->subject()->extraFor(learner: $this->learner, examId: 'e1'));
	}//end testExtraForReadsTheAccommodationsOfThePupil()

	/**
	 * Attempts that are not in progress are skipped, an expired one is handed in, and the first live one is returned.
	 *
	 * @return void
	 */
	public function testOpenAttemptHandsInExpiredAttemptsAndReturnsTheFirstLiveOne(): void {
		$done    = ['id' => 'a0', 'lifecycle' => 'submitted'];
		$expired = ['id' => 'a1', 'lifecycle' => 'in-progress', 'submittedAt' => 'already'];
		$live    = ['id' => 'a2', 'lifecycle' => 'in-progress'];
		$later   = ['id' => 'a3', 'lifecycle' => 'in-progress'];

		$this->clock->expects($this->exactly(2))->method('deadline')->willReturn(new DateTimeImmutable('2026-12-29T09:00:00+00:00'));
		$answers = [true, false];
		$this->clock->expects($this->exactly(2))->method('isClosed')->willReturnCallback(
			static function () use (&$answers): bool {
				return array_shift($answers);
			}
		);
		$this->writer->expects($this->once())->method('fireSubmit')->with($this->learner, 'a1');

		$found = $this->subject()->openAttempt(learner: $this->learner, exam: ['id' => 'e1'], attempts: [$done, $expired, $live, $later], extra: 0.0);

		$this->assertSame(expected: $live, actual: $found);
	}//end testOpenAttemptHandsInExpiredAttemptsAndReturnsTheFirstLiveOne()

	/**
	 * With nothing left open there is no attempt to return.
	 *
	 * @return void
	 */
	public function testOpenAttemptIsNullWhenNothingIsLeftOpen(): void {
		$this->clock->method('deadline')->willReturn(null);
		$this->clock->method('isClosed')->willReturn(true);
		$this->writer->expects($this->once())->method('fireSubmit');

		$this->assertNull(
			actual: $this->subject()->openAttempt(
				learner: $this->learner,
				exam: [],
				attempts: [['id' => 'a1', 'lifecycle' => 'in-progress', 'submittedAt' => 'x'], ['id' => 'a2', 'lifecycle' => 'submitted']],
				extra: 0.0
			)
		);
		$this->assertNull(actual: $this->subject()->openAttempt(learner: $this->learner, exam: [], attempts: [], extra: 0.0));
	}//end testOpenAttemptIsNullWhenNothingIsLeftOpen()

	/**
	 * An attempt that is not in progress, or whose test cannot be read, counts as closed without a hand-in.
	 *
	 * @return void
	 */
	public function testCloseIfDueIsTrueForAnAttemptThatTakesNoAnswers(): void {
		$this->writer->expects($this->never())->method('fireSubmit');
		$this->reader->method('exam')->willReturn(null);

		$this->assertTrue($this->subject()->closeIfDue(learner: $this->learner, attempt: ['id' => 'a1', 'lifecycle' => 'submitted']));
		$this->assertTrue(
			$this->subject()->closeIfDue(learner: $this->learner, attempt: ['id' => 'a2', 'lifecycle' => 'in-progress', 'assessmentId' => 'gone'])
		);
	}//end testCloseIfDueIsTrueForAnAttemptThatTakesNoAnswers()

	/**
	 * An attempt still inside its deadline stays open and is not handed in.
	 *
	 * @return void
	 */
	public function testCloseIfDueIsFalseWhileTheDeadlineHoldsAndDoesNotHandIn(): void {
		$this->reader->method('exam')->with('e1')->willReturn(['id' => 'e1']);
		$this->reader->method('accommodations')->willReturn([]);
		$this->clock->method('extraTimePercentage')->willReturn(10.0);
		$this->clock->expects($this->once())->method('deadline')->with(['id' => 'a1', 'lifecycle' => 'in-progress', 'assessmentId' => 'e1'], ['id' => 'e1'], 10.0)
			->willReturn(new DateTimeImmutable('2026-12-29T11:00:00+00:00'));
		$this->clock->method('isClosed')->willReturn(false);
		$this->writer->expects($this->never())->method('fireSubmit');

		$this->assertFalse(
			$this->subject()->closeIfDue(learner: $this->learner, attempt: ['id' => 'a1', 'lifecycle' => 'in-progress', 'assessmentId' => 'e1'])
		);
	}//end testCloseIfDueIsFalseWhileTheDeadlineHoldsAndDoesNotHandIn()

	/**
	 * An attempt past its deadline is handed in and reported closed.
	 *
	 * @return void
	 */
	public function testCloseIfDueHandsInAnAttemptPastItsDeadline(): void {
		$this->reader->method('exam')->willReturn(['id' => 'e1']);
		$this->reader->method('accommodations')->willReturn([]);
		$this->clock->method('extraTimePercentage')->willReturn(0.0);
		$this->clock->method('deadline')->willReturn(new DateTimeImmutable('2026-12-29T09:00:00+00:00'));
		$this->clock->method('isClosed')->willReturn(true);
		$this->writer->expects($this->once())->method('fireSubmit')->with($this->learner, 'a1');

		$this->assertTrue(
			$this->subject()->closeIfDue(learner: $this->learner, attempt: ['id' => 'a1', 'lifecycle' => 'in-progress', 'assessmentId' => 'e1', 'submittedAt' => 'x'])
		);
	}//end testCloseIfDueHandsInAnAttemptPastItsDeadline()

	/**
	 * A hand-in without a recorded time stamps the attempt first, saves it, then fires submit and logs it.
	 *
	 * @return void
	 */
	public function testHandInStampsTheTimeThenSubmitsAndLogs(): void {
		$this->writer->expects($this->once())->method('saveAttempt')->with(
			$this->learner,
			'a1',
			['id' => 'a1', 'lifecycle' => 'in-progress', 'submittedAt' => '2026-12-29T10:00:00+00:00']
		);
		$this->writer->expects($this->once())->method('fireSubmit')->with($this->learner, 'a1');
		$this->logger->expects($this->once())->method('info')->with($this->stringContains('Handed in attempt'), ['id' => 'a1']);

		$this->subject()->handIn(learner: $this->learner, attempt: ['id' => 'a1', 'lifecycle' => 'in-progress']);
	}//end testHandInStampsTheTimeThenSubmitsAndLogs()

	/**
	 * A hand-in that already has a time keeps it: the attempt is not saved again, but submit still fires.
	 *
	 * @return void
	 */
	public function testHandInKeepsAnExistingTimeAndStillSubmits(): void {
		$this->writer->expects($this->never())->method('saveAttempt');
		$this->writer->expects($this->once())->method('fireSubmit')->with($this->learner, 'a1');

		$this->subject()->handIn(learner: $this->learner, attempt: ['id' => 'a1', 'submittedAt' => '2026-12-29T09:30:00+00:00']);
	}//end testHandInKeepsAnExistingTimeAndStillSubmits()
}//end class
