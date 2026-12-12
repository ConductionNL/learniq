<?php

/**
 * Learniq BsaProgressFlagHandler unit tests.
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
 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\BsaProgressFlagHandler;
use OCA\Learniq\Service\BsaProgressEvaluator;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for BsaProgressFlagHandler::handle() on GradeEntry → published.
 */
class BsaProgressFlagHandlerTest extends TestCase {

	/**
	 * Recorded saveObject() calls, captured by the ObjectService stub used per test.
	 *
	 * @var array<int, array{register: string, schema: string, object: array<string, mixed>}>
	 */
	private array $savedObjects = [];

	/**
	 * BsaProgressFlag rows to return from findAll() for idempotency checks,
	 * keyed by lifecycle state.
	 *
	 * @var array<string, array<int, array>>
	 */
	private array $existingFlagsByState = [];

	/**
	 * Reset the capture buffers before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->savedObjects = [];
		$this->existingFlagsByState = [];

	}//end setUp()

	/**
	 * Build a handler with mocked collaborators.
	 *
	 * @param mixed $programmeIds Programme IDs the fixture Course belongs to; null when the Course is not found.
	 * @param array<string, array> $trajectories BsaTrajectory rows returned for the trajectory query.
	 * @param float $ectsEarned Value returned by the mocked evaluator.
	 * @param DateTime $now The "now" the injected ITimeFactory reports.
	 *
	 * @return BsaProgressFlagHandler
	 */
	private function makeHandler(mixed $programmeIds, array $trajectories, float $ectsEarned, DateTime $now): BsaProgressFlagHandler {
		$objectService = $this->createMock(ObjectService::class);

		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($programmeIds) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'course' && $programmeIds !== null) {
					return OrEntityFactory::make(['id' => (string)$id, 'programmeIds' => $programmeIds], 'course');
				}

				return null;
			}
		);

		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($trajectories) {
				if ($config['filters']['schema'] === 'bsa-trajectory') {
					return $trajectories;
				}

				if ($config['filters']['schema'] === 'bsa-progress-flag') {
					$state = $config['filters']['lifecycle'] ?? '';
					return $this->existingFlagsByState[$state] ?? [];
				}

				return [];
			}
		);

		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $object,
				];
				return OrEntityFactory::make($object, (string)$schema, (string)$register);
			}
		);

		$evaluator = $this->createMock(BsaProgressEvaluator::class);
		$evaluator->method('evaluate')->willReturn(['ectsEarned' => $ectsEarned]);

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturn($now);
		$timeFactory->method('now')->willReturn(DateTimeImmutable::createFromMutable($now));

		return new BsaProgressFlagHandler($objectService, $evaluator, $timeFactory, \OCA\Learniq\Tests\Support\TransitionScope::resolver());
	}//end makeHandler()

	/**
	 * Build a mocked ObjectTransitionedEvent for a GradeEntry → published transition.
	 *
	 * @param array<string, mixed> $entryData The GradeEntry's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $entryData): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($entryData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('grade-entry');
		$event->method('getTo')->willReturn('published');
		$event->method('getFrom')->willReturn('concept');

		return $event;
	}//end makeEvent()

	/**
	 * A learner whose recomputed ectsEarned falls below interimNormEcts once
	 * the interim-check window has opened gets a BsaProgressFlag (open).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/study-progress/spec.md#scenario-falling-behind-pace-ahead-of-the-interim-check-raises-a-flag
	 */
	public function testFlagCreatedOnFirstAtRiskCrossing(): void {
		$now = new DateTime('2026-02-05 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		$trajectory = [
			'id' => 'trajectory-1',
			'programmeId' => 'programme-1',
			'academicYear' => '2026-2027',
			'interimNormEcts' => 15,
			'windowOpensAt' => '2026-02-01',
		];

		$handler = $this->makeHandler(
			programmeIds: ['programme-1'],
			trajectories: [$trajectory],
			ectsEarned: 10.0,
			now: $now
		);

		$entry = [
			'id' => 'entry-1',
			'learnerId' => 'learner-1',
			'courseId' => 'course-1',
			'tenant_id' => 'tenant-a',
			'lifecycle' => 'published',
		];

		$handler->handle($this->makeEvent($entry));

		$flagSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'bsa-progress-flag'));
		self::assertCount(1, $flagSaves);
		self::assertSame('learner-1', $flagSaves[0]['object']['learnerId']);
		self::assertSame('programme-1', $flagSaves[0]['object']['programmeId']);
		self::assertSame('trajectory-1', $flagSaves[0]['object']['bsaTrajectoryId']);
		self::assertSame('2026-2027', $flagSaves[0]['object']['academicYear']);
		self::assertSame(10.0, $flagSaves[0]['object']['ectsEarned']);
		self::assertSame(15.0, $flagSaves[0]['object']['ectsRequiredAtCheck']);
		self::assertSame('open', $flagSaves[0]['object']['lifecycle']);

	}//end testFlagCreatedOnFirstAtRiskCrossing()

	/**
	 * No duplicate flag is created when an open flag already exists for the
	 * same learner + trajectory (idempotency within the same window).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/study-progress/spec.md#requirement-credit-earned-and-at-risk-detection-are-declared-calculations-not-a-timedjob
	 */
	public function testNoDuplicateFlagWhenOneAlreadyOpen(): void {
		$now = new DateTime('2026-02-05 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		$trajectory = [
			'id' => 'trajectory-1',
			'programmeId' => 'programme-1',
			'academicYear' => '2026-2027',
			'interimNormEcts' => 15,
			'windowOpensAt' => '2026-02-01',
		];

		$handler = $this->makeHandler(
			programmeIds: ['programme-1'],
			trajectories: [$trajectory],
			ectsEarned: 10.0,
			now: $now
		);

		$this->existingFlagsByState['open'] = [['id' => 'existing-flag-1', 'lifecycle' => 'open']];

		$entry = [
			'id' => 'entry-1',
			'learnerId' => 'learner-1',
			'courseId' => 'course-1',
			'tenant_id' => 'tenant-a',
			'lifecycle' => 'published',
		];

		$handler->handle($this->makeEvent($entry));

		$flagSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'bsa-progress-flag'));
		self::assertCount(0, $flagSaves);

	}//end testNoDuplicateFlagWhenOneAlreadyOpen()

	/**
	 * No flag is created when the interim-check window has not yet opened.
	 *
	 * @return void
	 */
	public function testNoFlagBeforeWindowOpens(): void {
		$now = new DateTime('2026-01-15 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		$trajectory = [
			'id' => 'trajectory-1',
			'programmeId' => 'programme-1',
			'academicYear' => '2026-2027',
			'interimNormEcts' => 15,
			'windowOpensAt' => '2026-02-01',
		];

		$handler = $this->makeHandler(
			programmeIds: ['programme-1'],
			trajectories: [$trajectory],
			ectsEarned: 10.0,
			now: $now
		);

		$entry = ['id' => 'entry-1', 'learnerId' => 'learner-1', 'courseId' => 'course-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		$handler->handle($this->makeEvent($entry));

		self::assertCount(0, array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'bsa-progress-flag'));

	}//end testNoFlagBeforeWindowOpens()

	/**
	 * No flag is created when ectsEarned already meets or exceeds interimNormEcts.
	 *
	 * @return void
	 */
	public function testNoFlagWhenNotAtRisk(): void {
		$now = new DateTime('2026-02-05 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		$trajectory = [
			'id' => 'trajectory-1',
			'programmeId' => 'programme-1',
			'academicYear' => '2026-2027',
			'interimNormEcts' => 15,
			'windowOpensAt' => '2026-02-01',
		];

		$handler = $this->makeHandler(
			programmeIds: ['programme-1'],
			trajectories: [$trajectory],
			ectsEarned: 20.0,
			now: $now
		);

		$entry = ['id' => 'entry-1', 'learnerId' => 'learner-1', 'courseId' => 'course-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		$handler->handle($this->makeEvent($entry));

		self::assertCount(0, array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'bsa-progress-flag'));

	}//end testNoFlagWhenNotAtRisk()

	/**
	 * A trajectory with no interimNormEcts configured is skipped entirely.
	 *
	 * @return void
	 */
	public function testTrajectoryWithoutInterimNormIsSkipped(): void {
		$now = new DateTime('2026-02-05 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		$trajectory = [
			'id' => 'trajectory-1',
			'programmeId' => 'programme-1',
			'academicYear' => '2026-2027',
			'interimNormEcts' => null,
			'windowOpensAt' => '2026-02-01',
		];

		$handler = $this->makeHandler(
			programmeIds: ['programme-1'],
			trajectories: [$trajectory],
			ectsEarned: 5.0,
			now: $now
		);

		$entry = ['id' => 'entry-1', 'learnerId' => 'learner-1', 'courseId' => 'course-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		$handler->handle($this->makeEvent($entry));

		self::assertCount(0, array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'bsa-progress-flag'));

	}//end testTrajectoryWithoutInterimNormIsSkipped()

	/**
	 * A GradeEntry with no courseId (cohort-only scope) is a no-op — no
	 * Programme scope to check trajectories against.
	 *
	 * @return void
	 */
	public function testMissingCourseIdIsNoOp(): void {
		$now = new DateTime('2026-02-05 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		$handler = $this->makeHandler(programmeIds: ['programme-1'], trajectories: [], ectsEarned: 0.0, now: $now);

		$entry = ['id' => 'entry-1', 'learnerId' => 'learner-1', 'courseId' => null, 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];

		$handler->handle($this->makeEvent($entry));

		self::assertCount(0, $this->savedObjects);

	}//end testMissingCourseIdIsNoOp()

	/**
	 * An event on a different schema/transition is ignored entirely.
	 *
	 * @return void
	 */
	public function testUnrelatedTransitionIsIgnored(): void {
		$now = new DateTime('2026-02-05 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		$handler = $this->makeHandler(programmeIds: ['programme-1'], trajectories: [], ectsEarned: 0.0, now: $now);

		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn(['id' => 'x']);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('attendance-record');
		$event->method('getTo')->willReturn('published');

		$handler->handle($event);

		self::assertCount(0, $this->savedObjects);

	}//end testUnrelatedTransitionIsIgnored()
	/**
	 * Only a published learniq GradeEntry with a learner and a course is
	 * checked, against every programme of its course in turn.
	 *
	 * @return void
	 */
	public function testOnlyAPublishedLearniqGradeEntryIsCheckedPerProgramme(): void {
		$reads = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use (&$reads) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$reads[] = 'find:' . $schema . ':' . $id;
				return OrEntityFactory::make(['id' => (string)$id, 'programmeIds' => ['p-1', '', 'p-2']], 'course');
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use (&$reads): array {
				$reads[] = 'findAll:' . $config['filters']['schema'] . ':' . ($config['filters']['programmeId'] ?? '') . ':' . ($config['filters']['lifecycle'] ?? '');
				return [];
			}
		);
		$handler = new BsaProgressFlagHandler($objectService, $this->createMock(BsaProgressEvaluator::class), $this->createMock(ITimeFactory::class), \OCA\Learniq\Tests\Support\TransitionScope::resolver());

		$event = function (string $register, string $schema, string $to, array $entry): ObjectTransitionedEvent {
			$objectEntity = $this->createMock(ObjectEntity::class);
			$objectEntity->method('jsonSerialize')->willReturn($entry);
			$transition = $this->createMock(ObjectTransitionedEvent::class);
			$transition->method('getObject')->willReturn($objectEntity);
			$transition->method('getRegister')->willReturn($register);
			$transition->method('getSchema')->willReturn($schema);
			$transition->method('getTo')->willReturn($to);
			return $transition;
		};
		$entry = ['learnerId' => 'learner-1', 'courseId' => 'course-1', 'tenant_id' => 'tenant-a'];

		$handler->handle(new \OCP\EventDispatcher\Event());
		$handler->handle($event(\OCA\Learniq\Tests\Support\TransitionScope::OTHER_REGISTER_ID, 'grade-entry', 'published', $entry));
		$handler->handle($event('learniq', 'grade-entry', 'concept', $entry));
		$handler->handle($event('learniq', 'grade-entry', 'published', ['courseId' => 'course-1']));
		$handler->handle($event('learniq', 'grade-entry', 'published', ['learnerId' => 'learner-1']));
		self::assertSame([], $reads);

		$handler->handle($event('learniq', 'grade-entry', 'published', $entry));
		self::assertSame(
			['find:course:course-1', 'findAll:bsa-trajectory:p-1:active', 'findAll:bsa-trajectory:p-2:active'],
			$reads
		);
	}//end testOnlyAPublishedLearniqGradeEntryIsCheckedPerProgramme()

	/**
	 * The GradeEntry every edge-case test publishes.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(): array {
		return ['id' => 'entry-1', 'learnerId' => 'learner-1', 'courseId' => 'course-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'published'];
	}//end entry()

	/**
	 * An unknown course, or one whose programmeIds is not a list, checks no programme.
	 *
	 * @return void
	 */
	public function testAnUnknownCourseOrUnlistedProgrammesFlagNothing(): void {
		$now = new DateTime('2026-02-05 10:00:00');
		$trajectory = ['id' => 'trajectory-1', 'programmeId' => 'programme-1', 'interimNormEcts' => 15, 'windowOpensAt' => '2026-02-01'];

		$this->makeHandler(programmeIds: null, trajectories: [$trajectory], ectsEarned: 0.0, now: $now)->handle($this->makeEvent(self::entry()));
		$this->makeHandler(programmeIds: 'programme-1', trajectories: [$trajectory], ectsEarned: 0.0, now: $now)->handle($this->makeEvent(self::entry()));

		self::assertSame([], $this->savedObjects);
	}//end testAnUnknownCourseOrUnlistedProgrammesFlagNothing()

	/**
	 * A trajectory without a window, with an unreadable window, or without an id or programme flags nothing.
	 *
	 * @return void
	 */
	public function testAnUnusableTrajectoryFlagsNothing(): void {
		$base = ['id' => 'trajectory-1', 'programmeId' => 'programme-1', 'interimNormEcts' => 15, 'windowOpensAt' => '2026-02-01'];
		$trajectories = [
			array_diff_key($base, ['windowOpensAt' => true]),
			['windowOpensAt' => 'not a date'] + $base,
			['id' => ''] + $base,
			['programmeId' => ''] + $base,
		];

		$this->makeHandler(programmeIds: ['programme-1'], trajectories: $trajectories, ectsEarned: 0.0, now: new DateTime('2026-02-05 10:00:00'))
			->handle($this->makeEvent(self::entry()));

		self::assertSame([], $this->savedObjects);
	}//end testAnUnusableTrajectoryFlagsNothing()

	/**
	 * A trajectory OpenRegister answers as an entity is checked like an array row.
	 *
	 * @return void
	 */
	public function testAnEntityTrajectoryIsChecked(): void {
		$trajectory = OrEntityFactory::make(['id' => 'trajectory-1', 'programmeId' => 'programme-1', 'interimNormEcts' => 15, 'windowOpensAt' => '2026-02-01'], 'bsa-trajectory');

		$this->makeHandler(programmeIds: ['programme-1'], trajectories: [$trajectory], ectsEarned: 3.0, now: new DateTime('2026-02-05 10:00:00'))
			->handle($this->makeEvent(self::entry()));

		self::assertSame(['trajectory-1'], array_map(static fn (array $s): string => $s['object']['bsaTrajectoryId'], $this->savedObjects));
		self::assertSame(3.0, $this->savedObjects[0]['object']['ectsEarned']);
	}//end testAnEntityTrajectoryIsChecked()
}//end class
