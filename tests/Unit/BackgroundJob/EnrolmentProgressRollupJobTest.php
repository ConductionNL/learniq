<?php

/**
 * Tests for the deferred Enrolment progress roll-up.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\BackgroundJob;

use OCA\Learniq\BackgroundJob\ActorForwarding;
use OCA\Learniq\BackgroundJob\EnrolmentProgressRollupJob;
use OCA\Learniq\Service\EnrolmentProgressEvaluator;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The work `EnrolmentProgressRollupHandler` used to do inside the
 * LessonCompletion write now happens here.
 *
 * These arms are the ones that moved out of the listener's test when the work
 * did — a roll-up whose Enrolment has vanished, and the write itself. Leaving
 * them behind on the listener would have meant asserting behaviour at a layer
 * that no longer has it.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-enrolment-carries-a-declared-lesson-progress-roll-up
 */
class EnrolmentProgressRollupJobTest extends TestCase {

	/**
	 * Objects the mocked ObjectService was asked to save.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Build the job with a mocked OR surface.
	 *
	 * @param array<int, array<string, mixed>> $enrolments Rows the enrolment lookup returns.
	 *
	 * @return EnrolmentProgressRollupJob The job under test.
	 */
	private function makeJob(array $enrolments): EnrolmentProgressRollupJob {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn($enrolments);
		$objectService->method('saveObject')->willReturnCallback(
			function (mixed $object = null, ObjectSaveOptions $options = new ObjectSaveOptions()): mixed {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->saved[] = ['schema' => (string)$schema, 'object' => $object];
				return $object;
			}
		);

		$evaluator = $this->createMock(EnrolmentProgressEvaluator::class);
		$evaluator->method('evaluate')->willReturn(
			['progressPercent' => 40, 'completedLessonCount' => 4, 'totalPublishedLessonCount' => 10]
		);

		return new EnrolmentProgressRollupJob(
			new ActorForwarding(
				time: $this->createMock(ITimeFactory::class),
				userSession: $this->createMock(IUserSession::class),
				userManager: $this->createMock(IUserManager::class),
				organisation: $this->createMock(OrganisationService::class)
			),
			new NullLogger(),
			$objectService,
			$evaluator
		);
	}//end makeJob()

	/**
	 * Invoke the protected `runDeferred()` with a context.
	 *
	 * @param EnrolmentProgressRollupJob      $job     The job.
	 * @param array<int, array<string, mixed>> $entries The buffered entries.
	 *
	 * @return void
	 */
	private function runJob(EnrolmentProgressRollupJob $job, array $entries): void {
		$method = new \ReflectionMethod($job, 'runDeferred');
		$method->setAccessible(true);
		$method->invoke($job, new DeferredListenerContext(userId: 'learner-1', orgUuid: null, entries: $entries));
	}//end runJob()

	/**
	 * The roll-up writes as the system, so a learner's completion still lands.
	 *
	 * The job runs as the learner who completed the lesson, and a learner has
	 * no update right on Enrolment; the save must skip RBAC and multitenancy.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-enrolment-carries-a-declared-lesson-progress-roll-up
	 */
	public function testTheRollUpWritesAsTheSystem(): void {
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willReturn([['id' => 'enrolment-1', 'learnerId' => 'learner-1', 'courseId' => 'course-1']]);
		$elevation = [];
		$objectService->expects(self::once())->method('saveObject')->willReturnCallback(
			function (mixed ...$arguments) use (&$elevation): mixed {
				$elevation = [
					'rbac' => $arguments['_rbac'] ?? ($arguments[2] ?? null),
					'multitenancy' => $arguments['_multitenancy'] ?? ($arguments[3] ?? null),
					'progress' => $arguments['object']['progressPercent'] ?? ($arguments[0]['progressPercent'] ?? null),
				];
				return $arguments['object'] ?? $arguments[0];
			}
		);
		$evaluator = $this->createMock(originalClassName: EnrolmentProgressEvaluator::class);
		$evaluator->method('evaluate')->willReturn(
			['progressPercent' => 100, 'completedLessonCount' => 1, 'totalPublishedLessonCount' => 1]
		);
		$job = new EnrolmentProgressRollupJob(
			forwarding: new ActorForwarding(
				time: $this->createMock(originalClassName: ITimeFactory::class),
				userSession: $this->createMock(originalClassName: IUserSession::class),
				userManager: $this->createMock(originalClassName: IUserManager::class),
				organisation: $this->createMock(originalClassName: OrganisationService::class)
			),
			logger: new NullLogger(),
			objectService: $objectService,
			evaluator: $evaluator
		);

		$this->runJob(job: $job, entries: [['learnerId' => 'learner-1', 'courseId' => 'course-1']]);

		self::assertSame(expected: ['rbac' => false, 'multitenancy' => false, 'progress' => 100], actual: $elevation);
	}//end testTheRollUpWritesAsTheSystem()

	/**
	 * A deferred entry writes progressPercent onto the active Enrolment.
	 *
	 * @return void
	 */
	public function testAnEntryWritesTheRecomputedProgress(): void {
		$job = $this->makeJob([['id' => 'enrolment-1', 'learnerId' => 'learner-1', 'courseId' => 'course-1']]);

		$this->runJob($job, [['learnerId' => 'learner-1', 'courseId' => 'course-1']]);

		self::assertCount(1, $this->saved);
		self::assertSame('enrolment', $this->saved[0]['schema']);
		self::assertSame(40, $this->saved[0]['object']['progressPercent']);
		self::assertSame('enrolment-1', $this->saved[0]['object']['id'], 'it must write onto the existing row, not a new one');
	}//end testAnEntryWritesTheRecomputedProgress()

	/**
	 * No active Enrolment means nothing to recompute onto.
	 *
	 * This is the arm that moved here from the listener's test.
	 *
	 * @return void
	 */
	public function testAnEntryWithNoActiveEnrolmentWritesNothing(): void {
		$job = $this->makeJob([]);

		$this->runJob($job, [['learnerId' => 'learner-1', 'courseId' => 'course-1']]);

		self::assertSame([], $this->saved);
	}//end testAnEntryWithNoActiveEnrolmentWritesNothing()

	/**
	 * An incomplete entry is skipped rather than written with empty ids.
	 *
	 * @return void
	 */
	public function testAnIncompleteEntryIsSkipped(): void {
		$job = $this->makeJob([['id' => 'enrolment-1']]);

		$this->runJob($job, [['learnerId' => '', 'courseId' => 'course-1'], ['courseId' => 'course-2']]);

		self::assertSame([], $this->saved);
	}//end testAnIncompleteEntryIsSkipped()

	/**
	 * One failing entry must not discard the rest of the chunk.
	 *
	 * Entries are batched, so an exception that escaped the loop would drop
	 * every roll-up buffered after the one that failed — silently, because the
	 * job already succeeded from the queue's point of view.
	 *
	 * @return void
	 */
	public function testOneFailingEntryDoesNotLoseTheChunk(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([['id' => 'enrolment-1']]);
		$calls = 0;
		$objectService->method('saveObject')->willReturnCallback(
			function (mixed $object = null, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$calls): mixed {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$calls++;
				if ($calls === 1) {
					throw new \RuntimeException('write failed');
				}

				$this->saved[] = ['schema' => (string)$schema, 'object' => $object];
				return $object;
			}
		);

		$evaluator = $this->createMock(EnrolmentProgressEvaluator::class);
		$evaluator->method('evaluate')->willReturn(
			['progressPercent' => 40, 'completedLessonCount' => 4, 'totalPublishedLessonCount' => 10]
		);

		$job = new EnrolmentProgressRollupJob(
			new ActorForwarding(
				time: $this->createMock(ITimeFactory::class),
				userSession: $this->createMock(IUserSession::class),
				userManager: $this->createMock(IUserManager::class),
				organisation: $this->createMock(OrganisationService::class)
			),
			new NullLogger(),
			$objectService,
			$evaluator
		);

		$this->runJob($job, [
			['learnerId' => 'learner-1', 'courseId' => 'course-1'],
			['learnerId' => 'learner-2', 'courseId' => 'course-2'],
		]);

		self::assertCount(1, $this->saved, 'the second entry must still be written');
	}//end testOneFailingEntryDoesNotLoseTheChunk()

	/**
	 * An entry naming its enrolment rolls up onto that enrolment, and the
	 * evaluator is handed the enrolment so only its completions count
	 * (learniq#945).
	 *
	 * @return void
	 */
	public function testAnEntryWithAnEnrolmentIdRollsUpOntoThatEnrolment(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			static fn (int|string $id) => \OCA\Learniq\Tests\Support\OrEntityFactory::make(['id' => (string)$id, 'learnerId' => 'learner-1', 'courseId' => 'course-1', 'lifecycle' => 'completed'], 'enrolment')
		);
		$objectService->method('findAll')->willReturn([['id' => 'enrol-active']]);
		$objectService->method('saveObject')->willReturnCallback(
			function (mixed $object = null, ObjectSaveOptions $options = new ObjectSaveOptions()): mixed {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->saved[] = ['schema' => (string)$schema, 'object' => $object];
				return $object;
			}
		);

		$handed = [];
		$evaluator = $this->createMock(EnrolmentProgressEvaluator::class);
		$evaluator->method('evaluate')->willReturnCallback(
			static function (string $learnerId, string $courseId, array $enrolment = []) use (&$handed): array {
				$handed[] = $enrolment['id'] ?? null;
				return ['progressPercent' => 25, 'completedLessonCount' => 1, 'totalPublishedLessonCount' => 4];
			}
		);

		$job = new EnrolmentProgressRollupJob(
			new ActorForwarding(
				time: $this->createMock(ITimeFactory::class),
				userSession: $this->createMock(IUserSession::class),
				userManager: $this->createMock(IUserManager::class),
				organisation: $this->createMock(OrganisationService::class)
			),
			new NullLogger(),
			$objectService,
			$evaluator
		);

		$this->runJob($job, [['learnerId' => 'learner-1', 'courseId' => 'course-1', 'enrolmentId' => 'enrol-1']]);

		self::assertSame(['enrol-1'], $handed);
		self::assertSame('enrol-1', $this->saved[0]['object']['id']);

	}//end testAnEntryWithAnEnrolmentIdRollsUpOntoThatEnrolment()

	/**
	 * A named enrolment that cannot be read falls back to the active one, read from its entity.
	 *
	 * @return void
	 */
	public function testAnUnreadableNamedEnrolmentFallsBackToTheActiveEntity(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects(self::once())->method('find')->willThrowException(new \RuntimeException('gone'));
		$objectService->method('findAll')->willReturn(
			[\OCA\Learniq\Tests\Support\OrEntityFactory::make(['id' => 'enrol-active', 'learnerId' => 'learner-1', 'courseId' => 'course-1'], 'enrolment')]
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (mixed $object = null): mixed {
				$this->saved[] = ['schema' => 'enrolment', 'object' => $object];
				return $object;
			}
		);
		$evaluator = $this->createMock(EnrolmentProgressEvaluator::class);
		$evaluator->method('evaluate')->willReturn(['progressPercent' => 60, 'completedLessonCount' => 3, 'totalPublishedLessonCount' => 5]);

		$job = new EnrolmentProgressRollupJob(
			new ActorForwarding(
				time: $this->createMock(ITimeFactory::class),
				userSession: $this->createMock(IUserSession::class),
				userManager: $this->createMock(IUserManager::class),
				organisation: $this->createMock(OrganisationService::class)
			),
			new NullLogger(),
			$objectService,
			$evaluator
		);

		$this->runJob($job, [['learnerId' => 'learner-1', 'courseId' => 'course-1', 'enrolmentId' => 'enrol-gone']]);

		self::assertCount(1, $this->saved);
		self::assertSame(['enrol-active', 60], [$this->saved[0]['object']['id'], $this->saved[0]['object']['progressPercent']]);
	}//end testAnUnreadableNamedEnrolmentFallsBackToTheActiveEntity()
}//end class
