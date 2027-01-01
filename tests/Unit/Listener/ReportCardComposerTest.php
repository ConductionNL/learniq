<?php

/**
 * Learniq ReportCardComposer unit tests.
 *
 * Covers subject-row population from FinalGrade.breakdown.periods[periodCode]
 * plus contributing published GradeEntry ids, the "no matching period
 * component -> no row, not an error" rule, attendance aggregation, and the
 * `recompose` self-loop's overwrite behaviour.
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
 * @spec openspec/specs/report-card/spec.md#scenario-composing-a-period-creates-one-reportcard-per-cohort-learner
 * @spec openspec/specs/report-card/spec.md#scenario-a-subject-with-no-matching-period-component-contributes-no-row-not-an-error
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Listener\ReportCardComposer;
use OCA\Learniq\Service\AttendanceWindowAggregator;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Service\ReportCardTemplateSectionResolver;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for ReportCardComposer::handle().
 */
#[CoversClass(\OCA\Learniq\Listener\ReportCardComposer::class)]
#[UsesClass(\OCA\Learniq\Service\AttendanceWindowAggregator::class)]
#[UsesClass(\OCA\Learniq\Service\LearnerRefResolver::class)]
#[UsesClass(\OCA\Learniq\Service\ListenerSchemaResolver::class)]
#[UsesClass(\OCA\Learniq\Service\ReportCardTemplateSectionResolver::class)]
#[UsesClass(\OCA\Learniq\Support\EntityRow::class)]
#[UsesClass(\OCA\Learniq\Support\SerialisedRow::class)]
class ReportCardComposerTest extends TestCase {

	/**
	 * Recorded saveObject() calls.
	 *
	 * @var array<int, array{register: string, schema: string, object: array<string, mixed>}>
	 */
	private array $savedObjects = [];

	/**
	 * What the composer built by makeComposer() logged.
	 *
	 * @var CapturingLogger
	 */
	private CapturingLogger $logged;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->savedObjects = [];
		$this->logged = new CapturingLogger();

	}//end setUp()

	/**
	 * Build a composer with a fully-stubbed ObjectService fixture.
	 *
	 * @param array<string,array<string,mixed>> $cohorts cohortId => Cohort data.
	 * @param array<string,array<string,mixed>> $plans curriculumPlanId => CurriculumPlan data.
	 * @param array<string,array<string,mixed>> $finalGrades "{learnerId}|{planId}" => FinalGrade data.
	 * @param array<string,array<int,array<string,mixed>>> $gradeEntries "{learnerId}|{planId}|{period}" => published GradeEntry rows.
	 * @param array<int,array<string,mixed>> $sessions Session rows (any cohort).
	 * @param array<int,array<string,mixed>> $attendance AttendanceRecord rows (any learner).
	 * @param array<int,array<string,mixed>> $learnerProfiles LearnerProfile rows, answered the way OpenRegister does (a filter
	 *                                                        on a property LearnerProfile does not declare matches nothing).
	 * @param array<string,array<string,mixed>> $templates templateId => ReportCardTemplate data (report-card-templates change).
	 * @param array<string,array<string,mixed>> $periods periodId => ReportPeriod data, for the recompose path.
	 *
	 * @return ReportCardComposer
	 */
	private function makeComposer(
		array $cohorts = [],
		array $plans = [],
		array $finalGrades = [],
		array $gradeEntries = [],
		array $sessions = [],
		array $attendance = [],
		array $learnerProfiles = [],
		array $templates = [],
		array $periods = [],
	): ReportCardComposer {
		$objectService = $this->createMock(ObjectService::class);

		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($cohorts, $plans, $templates, $periods): ?ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'cohort' && isset($cohorts[$id]) === true) {
					return OrEntityFactory::make($cohorts[$id], 'cohort');
				}

				if ($schema === 'curriculum-plan' && isset($plans[$id]) === true) {
					return OrEntityFactory::make($plans[$id], 'curriculum-plan');
				}

				if ($schema === 'report-card-template' && isset($templates[$id]) === true) {
					return OrEntityFactory::make($templates[$id], 'report-card-template');
				}

				if ($schema === 'report-period' && isset($periods[$id]) === true) {
					return OrEntityFactory::make($periods[$id], 'report-period');
				}

				return null;
			}
		);

		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($finalGrades, $gradeEntries, $sessions, $attendance, $learnerProfiles) {
				if ($config['filters']['schema'] === 'final-grade') {
					$key = ($config['filters']['learnerId'] ?? '') . '|' . ($config['filters']['curriculumPlanId'] ?? '');
					$fg = $finalGrades[$key] ?? null;
					return $fg === null ? [] : [$fg];
				}

				if ($config['filters']['schema'] === 'grade-entry') {
					$key = ($config['filters']['learnerId'] ?? '') . '|' . ($config['filters']['curriculumPlanId'] ?? '') . '|' . ($config['filters']['period'] ?? '');
					return $gradeEntries[$key] ?? [];
				}

				if ($config['filters']['schema'] === 'session') {
					$cohortId = $config['filters']['cohortId'] ?? '';
					return array_values(array_filter($sessions, static fn ($s) => ($s['cohortId'] ?? '') === $cohortId));
				}

				if ($config['filters']['schema'] === 'attendance-record') {
					$learnerId = $config['filters']['learnerId'] ?? '';
					return array_values(array_filter($attendance, static fn ($a) => ($a['learnerId'] ?? '') === $learnerId));
				}

				if ($config['filters']['schema'] === 'learner-profile') {
					$store = new RegisterFaithfulStore();
					$store->rows['learner-profile'] = $learnerProfiles;
					return $store->findAll($config);
				}

				return [];
			}
		);

		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $data,
				];
				return OrEntityFactory::make($data, (string)$schema, (string)$register);
			}
		);

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturn(new DateTime('2026-07-13T09:00:00+00:00'));

		return new ReportCardComposer(
			$objectService,
			$timeFactory,
			$this->logged,
			new AttendanceWindowAggregator($objectService),
			new ReportCardTemplateSectionResolver($objectService, new NullLogger()),
			new LearnerRefResolver($objectService),
			\OCA\Learniq\Tests\Support\TransitionScope::resolver()
		);

	}//end makeComposer()

	/**
	 * Build a mocked ObjectTransitionedEvent.
	 *
	 * @param array<string,mixed> $objectData The transitioned object's payload.
	 * @param string $schema OR schema slug.
	 * @param string $action Transition action name.
	 * @param string $to Lifecycle value after the transition.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $objectData, string $schema, string $action, string $to): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($objectData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn($schema);
		$event->method('getAction')->willReturn($action);
		$event->method('getTo')->willReturn($to);

		return $event;
	}//end makeEvent()

	/**
	 * Composing a period with 2 cohorts totalling 3 learners and one
	 * qualifying + one non-qualifying subject creates exactly 3 ReportCards,
	 * each with exactly one subjectGrades row (the qualifying subject).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-composing-a-period-creates-one-reportcard-per-cohort-learner
	 * @spec openspec/specs/report-card/spec.md#scenario-a-subject-with-no-matching-period-component-contributes-no-row-not-an-error
	 */
	public function testComposeCreatesOneReportCardPerCohortLearnerWithQualifyingSubjectsOnly(): void {
		$composer = $this->makeComposer(
			cohorts: [
				'cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1', 'learner-2']],
				'cohort-b' => ['id' => 'cohort-b', 'learnerIds' => ['learner-3']],
			],
			plans: [
				'plan-bio' => ['id' => 'plan-bio', 'components' => [['componentId' => 'c1', 'period' => '1', 'weight' => 1, 'kind' => 'assessment']]],
				// No component matching period '1' — this subject contributes no row.
				'plan-mus' => ['id' => 'plan-mus', 'components' => [['componentId' => 'c2', 'period' => '2', 'weight' => 1, 'kind' => 'assessment']]],
			],
			finalGrades: [
				'learner-1|plan-bio' => ['learnerId' => 'learner-1', 'curriculumPlanId' => 'plan-bio', 'courseId' => 'course-1', 'passed' => true, 'breakdown' => ['periods' => ['1' => 7.5]]],
				'learner-2|plan-bio' => ['learnerId' => 'learner-2', 'curriculumPlanId' => 'plan-bio', 'courseId' => 'course-1', 'passed' => false, 'breakdown' => ['periods' => ['1' => 4.5]]],
				'learner-3|plan-bio' => ['learnerId' => 'learner-3', 'curriculumPlanId' => 'plan-bio', 'courseId' => 'course-1', 'passed' => true, 'breakdown' => ['periods' => ['1' => 8.0]]],
			],
			gradeEntries: [
				'learner-1|plan-bio|1' => [['id' => 'entry-1']],
				'learner-2|plan-bio|1' => [['id' => 'entry-2']],
				'learner-3|plan-bio|1' => [['id' => 'entry-3']],
			],
		);

		$period = [
			'id' => 'period-1',
			'periodCode' => '1',
			'curriculumPlanIds' => ['plan-bio', 'plan-mus'],
			'cohortIds' => ['cohort-a', 'cohort-b'],
			'attendanceIncluded' => false,
			'tenant_id' => 'tenant-a',
		];

		$composer->handle($this->makeEvent($period, 'report-period', 'compose', 'composed'));

		$cardSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
		self::assertCount(3, $cardSaves);

		$byLearner = [];
		foreach ($cardSaves as $save) {
			$byLearner[$save['object']['learnerId']] = $save['object'];
		}

		$byLearnerKeys = array_keys($byLearner);
		sort($byLearnerKeys);
		self::assertSame(['learner-1', 'learner-2', 'learner-3'], $byLearnerKeys);

		foreach (['learner-1', 'learner-2', 'learner-3'] as $learnerId) {
			self::assertArrayHasKey($learnerId, $byLearner, "expected a ReportCard for {$learnerId}");
			$card = $byLearner[$learnerId];
			self::assertSame('draft', $card['lifecycle']);
			self::assertSame('period-1', $card['reportPeriodId']);
			// Only plan-bio qualifies (matching period component) — plan-mus contributes no row.
			self::assertCount(1, $card['subjectGrades']);
			self::assertSame('plan-bio', $card['subjectGrades'][0]['curriculumPlanId']);
			self::assertNull($card['attendanceSummary']);
		}

		self::assertSame(7.5, $byLearner['learner-1']['subjectGrades'][0]['periodAverage']);
		self::assertTrue($byLearner['learner-1']['subjectGrades'][0]['passed']);
		self::assertSame(['entry-1'], $byLearner['learner-1']['subjectGrades'][0]['sourceGradeEntryIds']);

		self::assertFalse($byLearner['learner-2']['subjectGrades'][0]['passed']);

	}//end testComposeCreatesOneReportCardPerCohortLearnerWithQualifyingSubjectsOnly()

	/**
	 * Writing `lifecycle: composed` on the period is an update, not the
	 * compose transition, and builds no report card. The compose dialog must
	 * run the transition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-composing-a-period-creates-one-reportcard-per-cohort-learner
	 */
	public function testALifecycleWriteComposesNothing(): void {
		$composer = $this->makeComposer(
			cohorts: ['cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1']]],
			plans: ['plan-bio' => ['id' => 'plan-bio', 'components' => [['componentId' => 'c1', 'period' => '1', 'weight' => 1, 'kind' => 'assessment']]]],
			finalGrades: ['learner-1|plan-bio' => ['learnerId' => 'learner-1', 'curriculumPlanId' => 'plan-bio', 'courseId' => 'course-1', 'passed' => true, 'breakdown' => ['periods' => ['1' => 7.5]]]],
			gradeEntries: ['learner-1|plan-bio|1' => [['id' => 'entry-1']]],
		);
		$period = ['id' => 'period-1', 'periodCode' => '1', 'curriculumPlanIds' => ['plan-bio'], 'cohortIds' => ['cohort-a'], 'attendanceIncluded' => false, 'lifecycle' => 'composed', 'tenant_id' => 'tenant-a'];

		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($period);
		$update = $this->createMock(ObjectUpdatedEvent::class);
		$update->method('getNewObject')->willReturn($entity);
		$composer->handle($update);
		self::assertSame([], array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));

		$composer->handle($this->makeEvent($period, 'report-period', 'compose', 'composed'));
		self::assertCount(1, array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
	}//end testALifecycleWriteComposesNothing()

	/**
	 * Each card carries the learner's LearnerProfile UUID as learnerRef, found
	 * on ncUserId. LearnerProfile has no learnerId property, so the old lookup
	 * on learnerId matched nothing and no card ever reached the portal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#requirement-a-composed-report-card-carries-the-learners-profile-as-learnerref
	 * @spec   openspec/specs/report-card/spec.md#scenario-the-card-names-the-pupils-profile
	 */
	public function testComposeStampsTheLearnerRefFromTheProfileKeyedOnNcUserId(): void {
		$composer = $this->makeComposer(
			cohorts: [
				'cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1', 'learner-2']],
			],
			plans: [
				'plan-bio' => ['id' => 'plan-bio', 'components' => [['componentId' => 'c1', 'period' => '1', 'weight' => 1, 'kind' => 'assessment']]],
			],
			finalGrades: [
				'learner-1|plan-bio' => ['learnerId' => 'learner-1', 'curriculumPlanId' => 'plan-bio', 'courseId' => 'course-1', 'passed' => true, 'breakdown' => ['periods' => ['1' => 7.5]]],
				'learner-2|plan-bio' => ['learnerId' => 'learner-2', 'curriculumPlanId' => 'plan-bio', 'courseId' => 'course-1', 'passed' => true, 'breakdown' => ['periods' => ['1' => 6.5]]],
			],
			learnerProfiles: [
				['id' => 'profile-1', 'ncUserId' => 'learner-1'],
				['id' => 'profile-other', 'ncUserId' => 'learner-9'],
			],
		);

		$period = [
			'id' => 'period-1',
			'periodCode' => '1',
			'curriculumPlanIds' => ['plan-bio'],
			'cohortIds' => ['cohort-a'],
			'attendanceIncluded' => false,
			'tenant_id' => 'tenant-a',
		];

		$composer->handle($this->makeEvent($period, 'report-period', 'compose', 'composed'));

		$byLearner = [];
		foreach ($this->savedObjects as $save) {
			if ($save['schema'] === 'report-card') {
				$byLearner[$save['object']['learnerId']] = $save['object'];
			}
		}

		self::assertSame('profile-1', $byLearner['learner-1']['learnerRef']);
		// No profile for learner-2: the card stays out of the portal.
		self::assertNull($byLearner['learner-2']['learnerRef']);

	}//end testComposeStampsTheLearnerRefFromTheProfileKeyedOnNcUserId()

	/**
	 * A subject whose CurriculumPlan has no component matching the period
	 * contributes no subjectGrades row and does not error the composition
	 * for the learner's other subjects.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-a-subject-with-no-matching-period-component-contributes-no-row-not-an-error
	 */
	public function testNoQualifyingSubjectsYieldsEmptySubjectGrades(): void {
		$composer = $this->makeComposer(
			cohorts: ['cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1']]],
			plans: ['plan-x' => ['id' => 'plan-x', 'components' => [['componentId' => 'c1', 'period' => '2', 'weight' => 1, 'kind' => 'assessment']]]],
		);

		$period = [
			'id' => 'period-1',
			'periodCode' => '1',
			'curriculumPlanIds' => ['plan-x'],
			'cohortIds' => ['cohort-a'],
			'attendanceIncluded' => false,
			'tenant_id' => 'tenant-a',
		];

		$composer->handle($this->makeEvent($period, 'report-period', 'compose', 'composed'));

		$cardSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
		self::assertCount(1, $cardSaves);
		self::assertSame([], $cardSaves[0]['object']['subjectGrades']);

	}//end testNoQualifyingSubjectsYieldsEmptySubjectGrades()

	/**
	 * When attendanceIncluded is true, sessions within [startDate, endDate]
	 * are aggregated per learner into presentCount/absentUnexcusedCount/etc
	 * and a percent, ignoring records outside the window.
	 *
	 * @return void
	 */
	public function testAttendanceIncludedAggregatesSessionsWithinWindow(): void {
		$composer = $this->makeComposer(
			cohorts: ['cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1']]],
			plans: [],
			sessions: [
				['id' => 'session-1', 'cohortId' => 'cohort-a', 'startsAt' => '2026-01-10T09:00:00+00:00', 'endsAt' => '2026-01-10T10:00:00+00:00'],
				['id' => 'session-2', 'cohortId' => 'cohort-a', 'startsAt' => '2026-01-15T09:00:00+00:00', 'endsAt' => '2026-01-15T10:00:00+00:00'],
				// Outside the window — must not be counted.
				['id' => 'session-3', 'cohortId' => 'cohort-a', 'startsAt' => '2026-03-01T09:00:00+00:00', 'endsAt' => '2026-03-01T10:00:00+00:00'],
			],
			attendance: [
				['learnerId' => 'learner-1', 'sessionId' => 'session-1', 'status' => 'present'],
				['learnerId' => 'learner-1', 'sessionId' => 'session-2', 'status' => 'absent-unexcused'],
				// Outside-window session — must not be counted even though the record exists.
				['learnerId' => 'learner-1', 'sessionId' => 'session-3', 'status' => 'present'],
			],
		);

		$period = [
			'id' => 'period-1',
			'periodCode' => '1',
			'curriculumPlanIds' => [],
			'cohortIds' => ['cohort-a'],
			'startDate' => '2026-01-01',
			'endDate' => '2026-01-31',
			'attendanceIncluded' => true,
			'tenant_id' => 'tenant-a',
		];

		$composer->handle($this->makeEvent($period, 'report-period', 'compose', 'composed'));

		$cardSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
		self::assertCount(1, $cardSaves);

		$summary = $cardSaves[0]['object']['attendanceSummary'];
		self::assertSame(1, $summary['presentCount']);
		self::assertSame(1, $summary['absentUnexcusedCount']);
		self::assertSame(0, $summary['lateCount']);
		self::assertSame(50.0, $summary['attendancePercent']);

	}//end testAttendanceIncludedAggregatesSessionsWithinWindow()

	/**
	 * The `recompose` self-loop overwrites an existing draft ReportCard's
	 * subjectGrades/attendanceSummary in place (same id), re-resolving the
	 * governing ReportPeriod via find().
	 *
	 * @return void
	 */
	public function testRecomposeOverwritesExistingCardInPlace(): void {
		// find(report-period) isn't wired via makeComposer()'s callback (that
		// callback only handles cohort/curriculum-plan) — build a composer
		// directly whose find() also resolves the governing ReportPeriod.
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'curriculum-plan') {
					return OrEntityFactory::make(
						['id' => 'plan-bio', 'components' => [['componentId' => 'c1', 'period' => '1', 'weight' => 1, 'kind' => 'assessment']]],
						'curriculum-plan'
					);
				}

				if ($schema === 'report-period') {
					return OrEntityFactory::make(
						[
							'id' => 'period-1',
							'periodCode' => '1',
							'curriculumPlanIds' => ['plan-bio'],
							'cohortIds' => [],
							'attendanceIncluded' => false,
						],
						'report-period'
					);
				}

				return null;
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) {
				if ($config['filters']['schema'] === 'final-grade') {
					return [['learnerId' => 'learner-1', 'curriculumPlanId' => 'plan-bio', 'passed' => true, 'breakdown' => ['periods' => ['1' => 9.0]]]];
				}

				if ($config['filters']['schema'] === 'grade-entry') {
					return [['id' => 'entry-9']];
				}

				return [];
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $data,
				];
				return OrEntityFactory::make($data, (string)$schema, (string)$register);
			}
		);

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturn(new DateTime('2026-07-13T09:00:00+00:00'));

		$composer = new ReportCardComposer(
			$objectService,
			$timeFactory,
			new NullLogger(),
			new AttendanceWindowAggregator($objectService),
			new ReportCardTemplateSectionResolver($objectService, new NullLogger()),
			new LearnerRefResolver($objectService),
			\OCA\Learniq\Tests\Support\TransitionScope::resolver()
		);

		$card = [
			'id' => 'card-existing-1',
			'learnerId' => 'learner-1',
			'reportPeriodId' => 'period-1',
			'lifecycle' => 'draft',
			'subjectGrades' => [],
			'attendanceSummary' => null,
		];

		$composer->handle($this->makeEvent($card, 'report-card', 'recompose', 'draft'));

		$cardSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
		self::assertCount(1, $cardSaves);
		// Same id — an in-place update, not a new object.
		self::assertSame('card-existing-1', $cardSaves[0]['object']['id']);
		self::assertCount(1, $cardSaves[0]['object']['subjectGrades']);
		self::assertSame(9.0, $cardSaves[0]['object']['subjectGrades'][0]['periodAverage']);
		self::assertNotEmpty($cardSaves[0]['object']['composedAt']);

	}//end testRecomposeOverwritesExistingCardInPlace()

	/**
	 * Recomposing a card that carries a `templateId` limits population to
	 * exactly the sections the template declares — the same gating
	 * `composeForPeriod()` applies, exercised on the `recomposeCard()` path
	 * (report-card-templates change).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-a-templated-cohort-composes-only-the-sections-its-template-declares
	 */
	public function testRecomposeWithTemplateLimitsPopulatedSections(): void {
		$composer = $this->makeTemplateAwareRecomposer();

		$card = [
			'id' => 'card-existing-2',
			'learnerId' => 'learner-1',
			'reportPeriodId' => 'period-1',
			'templateId' => 'template-1',
			'lifecycle' => 'draft',
			'subjectGrades' => [],
			'attendanceSummary' => null,
		];

		$composer->handle($this->makeEvent($card, 'report-card', 'recompose', 'draft'));

		$cardSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
		self::assertCount(1, $cardSaves);
		self::assertSame('card-existing-2', $cardSaves[0]['object']['id']);
		// The template declares only 'narrative' — 'grades' and 'attendance' stay empty on recompose too.
		self::assertSame([], $cardSaves[0]['object']['subjectGrades']);
		self::assertNull($cardSaves[0]['object']['attendanceSummary']);

	}//end testRecomposeWithTemplateLimitsPopulatedSections()

	/**
	 * Build a composer whose `find()`/`findAll()`/`saveObject()` resolve a
	 * governing ReportPeriod (`attendanceIncluded: true`), a Cohort's
	 * curriculum plan, a `report-card-template` named `template-1`
	 * (declaring only the `narrative` section), and an attendance window —
	 * everything {@see self::testRecomposeWithTemplateLimitsPopulatedSections()}
	 * needs, extracted so that test method stays a plain arrange/act/assert.
	 *
	 * @return ReportCardComposer
	 */
	private function makeTemplateAwareRecomposer(): ReportCardComposer {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback([$this, 'resolveTemplateAwareFixture']);
		$objectService->method('findAll')->willReturnCallback([$this, 'resolveTemplateAwareFindAllFixture']);
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$data = $object;
				if ($object instanceof ObjectEntity) {
					$data = $object->jsonSerialize();
				}

				$this->savedObjects[] = [
					'register' => (string)$register,
					'schema' => (string)$schema,
					'object' => $data,
				];
				return OrEntityFactory::make($data, (string)$schema, (string)$register);
			}
		);

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturn(new DateTime('2026-07-13T09:00:00+00:00'));

		return new ReportCardComposer(
			$objectService,
			$timeFactory,
			new NullLogger(),
			new AttendanceWindowAggregator($objectService),
			new ReportCardTemplateSectionResolver($objectService, new NullLogger()),
			new LearnerRefResolver($objectService),
			\OCA\Learniq\Tests\Support\TransitionScope::resolver()
		);

	}//end makeTemplateAwareRecomposer()

	/**
	 * `find()` fixture for {@see self::makeTemplateAwareRecomposer()}.
	 *
	 * @param int|string $id Object id.
	 * @param array<string,mixed>|null $_extend Unused extend list.
	 * @param bool $files Unused files flag.
	 * @param mixed $register Unused register.
	 * @param mixed $schema Schema being resolved.
	 *
	 * @return ObjectEntity|null
	 */
	public function resolveTemplateAwareFixture(int|string $id, ?\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions $options = null): ?ObjectEntity {
		$_extend = $options?->extend;
		$files = $options?->files ?? false;
		$register = $options?->register;
		$schema = $options?->schema;
		if ($schema === 'curriculum-plan') {
			return OrEntityFactory::make(
				['id' => 'plan-bio', 'components' => [['componentId' => 'c1', 'period' => '1', 'weight' => 1, 'kind' => 'assessment']]],
				'curriculum-plan'
			);
		}

		if ($schema === 'report-period') {
			return OrEntityFactory::make(
				[
					'id' => 'period-1',
					'periodCode' => '1',
					'curriculumPlanIds' => ['plan-bio'],
					'cohortIds' => ['cohort-a'],
					'attendanceIncluded' => true,
					'startDate' => '2026-01-01',
					'endDate' => '2026-01-31',
				],
				'report-period'
			);
		}

		if ($schema === 'report-card-template' && $id === 'template-1') {
			return OrEntityFactory::make(
				[
					'id' => 'template-1',
					'slug' => 'narrative-only',
					'sections' => [['kind' => 'narrative', 'order' => 1, 'scale' => 'text']],
				],
				'report-card-template'
			);
		}

		return null;
	}//end resolveTemplateAwareFixture()

	/**
	 * `findAll()` fixture for {@see self::makeTemplateAwareRecomposer()}.
	 *
	 * @param array<string,mixed> $config Query config, keyed by 'schema'/'filters'.
	 *
	 * @return array<int,mixed>
	 */
	public function resolveTemplateAwareFindAllFixture(array $config): array {
		if ($config['filters']['schema'] === 'final-grade') {
			return [['learnerId' => 'learner-1', 'curriculumPlanId' => 'plan-bio', 'passed' => true, 'breakdown' => ['periods' => ['1' => 9.0]]]];
		}

		if ($config['filters']['schema'] === 'grade-entry') {
			return [['id' => 'entry-9']];
		}

		if ($config['filters']['schema'] === 'session') {
			return [['id' => 'session-1', 'cohortId' => 'cohort-a']];
		}

		if ($config['filters']['schema'] === 'attendance-record') {
			return [['learnerId' => 'learner-1', 'sessionId' => 'session-1', 'status' => 'present']];
		}

		return [];
	}//end resolveTemplateAwareFindAllFixture()

	/**
	 * A Cohort with no `reportCardTemplateId` composes exactly the
	 * pre-existing fixed shape (report-card-templates change: fallback
	 * path) — `templateId` is null and every field composes unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-an-untemplated-cohort-composes-exactly-as-before-this-change
	 */
	public function testComposeWithoutTemplateFallsBackToFixedShape(): void {
		$composer = $this->makeComposer(
			cohorts: [
				'cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1']],
			],
			plans: [
				'plan-bio' => ['id' => 'plan-bio', 'components' => [['componentId' => 'c1', 'period' => '1', 'weight' => 1, 'kind' => 'assessment']]],
			],
			finalGrades: [
				'learner-1|plan-bio' => ['learnerId' => 'learner-1', 'curriculumPlanId' => 'plan-bio', 'passed' => true, 'breakdown' => ['periods' => ['1' => 8.0]]],
			],
			gradeEntries: [
				'learner-1|plan-bio|1' => [['id' => 'entry-1']],
			],
		);

		$period = [
			'id' => 'period-1',
			'periodCode' => '1',
			'curriculumPlanIds' => ['plan-bio'],
			'cohortIds' => ['cohort-a'],
			'attendanceIncluded' => false,
			'tenant_id' => 'tenant-a',
		];

		$composer->handle($this->makeEvent($period, 'report-period', 'compose', 'composed'));

		$cardSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
		self::assertCount(1, $cardSaves);
		self::assertNull($cardSaves[0]['object']['templateId']);
		self::assertCount(1, $cardSaves[0]['object']['subjectGrades']);
		self::assertSame('plan-bio', $cardSaves[0]['object']['subjectGrades'][0]['curriculumPlanId']);

	}//end testComposeWithoutTemplateFallsBackToFixedShape()

	/**
	 * A Cohort with `reportCardTemplateId` set stamps `templateId` on the
	 * composed ReportCard and limits population to exactly the sections
	 * the template declares (report-card-templates change).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-a-cohorts-assigned-template-determines-its-report-cards-sections
	 * @spec openspec/specs/report-card/spec.md#scenario-a-templated-cohort-composes-only-the-sections-its-template-declares
	 */
	public function testComposeWithTemplateLimitsPopulatedSections(): void {
		$composer = $this->makeComposer(
			cohorts: [
				'cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1'], 'reportCardTemplateId' => 'template-1'],
			],
			plans: [
				'plan-bio' => ['id' => 'plan-bio', 'components' => [['componentId' => 'c1', 'period' => '1', 'weight' => 1, 'kind' => 'assessment']]],
			],
			finalGrades: [
				'learner-1|plan-bio' => ['learnerId' => 'learner-1', 'curriculumPlanId' => 'plan-bio', 'passed' => true, 'breakdown' => ['periods' => ['1' => 8.0]]],
			],
			gradeEntries: [
				'learner-1|plan-bio|1' => [['id' => 'entry-1']],
			],
			sessions: [
				['id' => 'session-1', 'cohortId' => 'cohort-a'],
			],
			attendance: [
				['learnerId' => 'learner-1', 'sessionId' => 'session-1', 'status' => 'present'],
			],
			templates: [
				'template-1' => [
					'id' => 'template-1',
					'name' => 'Narrative-only template',
					'slug' => 'narrative-only',
					'sections' => [
						['kind' => 'narrative', 'order' => 1, 'scale' => 'text'],
					],
				],
			],
		);

		$period = [
			'id' => 'period-1',
			'periodCode' => '1',
			'curriculumPlanIds' => ['plan-bio'],
			'cohortIds' => ['cohort-a'],
			'attendanceIncluded' => true,
			'startDate' => '2026-01-01',
			'endDate' => '2026-01-31',
			'tenant_id' => 'tenant-a',
		];

		$composer->handle($this->makeEvent($period, 'report-period', 'compose', 'composed'));

		$cardSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
		self::assertCount(1, $cardSaves);
		$card = $cardSaves[0]['object'];

		self::assertSame('template-1', $card['templateId']);
		// The template declares only 'narrative' — 'grades' and 'attendance' are NOT populated.
		self::assertSame([], $card['subjectGrades']);
		self::assertNull($card['attendanceSummary']);

	}//end testComposeWithTemplateLimitsPopulatedSections()

	/**
	 * A template declaring only grades and narrative fills the grades and the narrative field, and writes no other section.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-a-templated-cohort-composes-only-the-sections-its-template-declares
	 */
	public function testAGradesAndNarrativeTemplateWritesOnlyThoseSections(): void {
		$composer = $this->makeComposer(
			cohorts: [
				'cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1'], 'reportCardTemplateId' => 'template-1'],
			],
			plans: [
				'plan-bio' => ['id' => 'plan-bio', 'components' => [['componentId' => 'c1', 'period' => '1', 'weight' => 1, 'kind' => 'assessment']]],
			],
			finalGrades: [
				'learner-1|plan-bio' => ['learnerId' => 'learner-1', 'curriculumPlanId' => 'plan-bio', 'passed' => true, 'breakdown' => ['periods' => ['1' => 8.0]]],
			],
			gradeEntries: [
				'learner-1|plan-bio|1' => [['id' => 'entry-1']],
			],
			sessions: [
				['id' => 'session-1', 'cohortId' => 'cohort-a'],
			],
			attendance: [
				['learnerId' => 'learner-1', 'sessionId' => 'session-1', 'status' => 'present'],
			],
			templates: [
				'template-1' => [
					'id' => 'template-1',
					'name' => 'Grades and narrative template',
					'slug' => 'grades-narrative',
					'sections' => [
						['kind' => 'grades', 'order' => 1, 'scale' => 'numeric'],
						['kind' => 'narrative', 'order' => 2, 'scale' => 'text'],
					],
				],
			],
		);

		$period = [
			'id' => 'period-1',
			'periodCode' => '1',
			'curriculumPlanIds' => ['plan-bio'],
			'cohortIds' => ['cohort-a'],
			'attendanceIncluded' => true,
			'startDate' => '2026-01-01',
			'endDate' => '2026-01-31',
			'tenant_id' => 'tenant-a',
		];

		$composer->handle($this->makeEvent($period, 'report-period', 'compose', 'composed'));

		$cardSaves = array_values(array_filter($this->savedObjects, static fn ($s) => $s['schema'] === 'report-card'));
		self::assertCount(1, $cardSaves);
		$card = $cardSaves[0]['object'];

		self::assertSame('template-1', $card['templateId']);
		self::assertSame(['plan-bio'], array_column($card['subjectGrades'], 'curriculumPlanId'));
		self::assertArrayHasKey('mentorComment', $card);
		// Attendance is not declared by the template, so it stays empty although the period includes it.
		self::assertNull($card['attendanceSummary']);
		foreach (['pupilVoice', 'socialEmotional', 'portfolio', 'lvsResults'] as $undeclared) {
			self::assertArrayNotHasKey($undeclared, $card);
		}
	}//end testAGradesAndNarrativeTemplateWritesOnlyThoseSections()

	/**
	 * The report cards saved so far.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function savedCards(): array {
		return array_values(
			array_map(
				static fn (array $save): array => $save['object'],
				array_filter($this->savedObjects, static fn (array $save): bool => $save['schema'] === 'report-card')
			)
		);
	}//end savedCards()

	/**
	 * The warnings logged so far, message and context.
	 *
	 * @return array<int, array{0: string, 1: array<mixed>}>
	 */
	private function warnings(): array {
		return array_values(
			array_map(
				static fn (array $record): array => [$record['message'], $record['context']],
				array_filter($this->logged->records, static fn (array $record): bool => $record['level'] === 'warning')
			)
		);
	}//end warnings()

	/**
	 * A compose transition of a ReportPeriod in another register composes nothing.
	 *
	 * @return void
	 */
	public function testAnotherRegistersPeriodComposesNothing(): void {
		$composer = $this->makeComposer(cohorts: ['cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1']]]);
		$objectEntity = $this->createMock(type: ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn(
			['id' => 'period-1', 'periodCode' => '1', 'cohortIds' => ['cohort-a'], 'attendanceIncluded' => false]
		);
		$event = $this->createMock(type: ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn(\OCA\Learniq\Tests\Support\TransitionScope::OTHER_REGISTER_ID);
		$event->method('getSchema')->willReturn('report-period');
		$event->method('getAction')->willReturn('compose');

		$composer->handle(event: $event);

		$this->assertSame(expected: [], actual: $this->savedObjects);
	}//end testAnotherRegistersPeriodComposesNothing()

	/**
	 * A ReportPeriod without an id or a periodCode is not composed, and that is logged.
	 *
	 * @return void
	 */
	public function testAPeriodWithoutIdOrCodeIsNotComposed(): void {
		$composer = $this->makeComposer(cohorts: ['cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1']]]);

		foreach ([['id' => 'period-1', 'cohortIds' => ['cohort-a']], ['periodCode' => '1', 'cohortIds' => ['cohort-a']]] as $period) {
			$composer->handle(event: $this->makeEvent(objectData: $period, schema: 'report-period', action: 'compose', to: 'composed'));
		}

		$this->assertSame(expected: [], actual: $this->savedObjects);
		$abort = ['[ReportCardComposer] ReportPeriod missing id/periodCode; aborting composition.', []];
		$this->assertSame(expected: [$abort, $abort], actual: $this->warnings());
	}//end testAPeriodWithoutIdOrCodeIsNotComposed()

	/**
	 * Unusable references are skipped, not errors: a plan or cohort that is
	 * gone, a plan whose components are not a list, a component that is not
	 * an object, and a period average that is not a number.
	 *
	 * @return void
	 */
	public function testComposeSkipsUnusableReferences(): void {
		$composer = $this->makeComposer(
			cohorts: ['cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1']]],
			plans: [
				'plan-flat' => ['id' => 'plan-flat', 'components' => 'period 1'],
				'plan-mixed' => ['id' => 'plan-mixed', 'components' => ['not-a-component', ['componentId' => 'c1', 'period' => '1']]],
			],
			finalGrades: [
				'learner-1|plan-mixed' => [
					'learnerId' => 'learner-1',
					'curriculumPlanId' => 'plan-mixed',
					'passed' => false,
					'breakdown' => ['periods' => ['1' => 'n/a']],
				],
			],
		);

		$period = [
			'id' => 'period-1',
			'periodCode' => '1',
			'curriculumPlanIds' => ['plan-gone', 'plan-flat', 'plan-mixed'],
			'cohortIds' => ['cohort-gone', 'cohort-a'],
			'attendanceIncluded' => false,
		];
		$composer->handle(event: $this->makeEvent(objectData: $period, schema: 'report-period', action: 'compose', to: 'composed'));

		$cards = $this->savedCards();
		$this->assertCount(expectedCount: 1, haystack: $cards);
		$this->assertSame(expected: 'cohort-a', actual: $cards[0]['cohortId']);
		$this->assertSame(expected: ['plan-mixed'], actual: array_column($cards[0]['subjectGrades'], 'curriculumPlanId'));
		$this->assertNull(actual: $cards[0]['subjectGrades'][0]['periodAverage']);
		$this->assertFalse(condition: $cards[0]['subjectGrades'][0]['passed']);
	}//end testComposeSkipsUnusableReferences()

	/**
	 * Id lists that are not lists compose nothing for them.
	 *
	 * @return void
	 */
	public function testIdListsThatAreNotListsAreEmpty(): void {
		$composer = $this->makeComposer(cohorts: ['cohort-a' => ['id' => 'cohort-a', 'learnerIds' => ['learner-1']]]);

		$period = ['id' => 'period-1', 'periodCode' => '1', 'curriculumPlanIds' => 'plan-bio', 'cohortIds' => 'cohort-a', 'attendanceIncluded' => false];
		$composer->handle(event: $this->makeEvent(objectData: $period, schema: 'report-period', action: 'compose', to: 'composed'));

		$this->assertSame(expected: [], actual: $this->savedCards());
		$this->assertSame(expected: ['period' => 'period-1', 'count' => 0], actual: $this->logged->records[0]['context']);
	}//end testIdListsThatAreNotListsAreEmpty()

	/**
	 * A card without an id, learner or period is not recomposed, and that is logged.
	 *
	 * @return void
	 */
	public function testACardMissingItsKeysIsNotRecomposed(): void {
		$composer = $this->makeComposer(periods: ['period-1' => ['id' => 'period-1', 'periodCode' => '1', 'attendanceIncluded' => false]]);

		$cards = [
			['id' => 'card-1', 'reportPeriodId' => 'period-1'],
			['learnerId' => 'learner-1', 'reportPeriodId' => 'period-1'],
			['uuid' => 'card-3', 'learnerId' => 'learner-1'],
		];
		foreach ($cards as $card) {
			$composer->handle(event: $this->makeEvent(objectData: $card, schema: 'report-card', action: 'recompose', to: 'draft'));
		}

		$this->assertSame(expected: [], actual: $this->savedObjects);
		$message = '[ReportCardComposer] ReportCard {id} missing id/learnerId/reportPeriodId; aborting recompose.';
		$this->assertSame(
			expected: [[$message, ['id' => 'card-1']], [$message, ['id' => '']], [$message, ['id' => 'card-3']]],
			actual: $this->warnings()
		);
	}//end testACardMissingItsKeysIsNotRecomposed()

	/**
	 * A card whose ReportPeriod is gone is left as it is, and that is logged.
	 *
	 * @return void
	 */
	public function testACardWithoutItsPeriodIsNotRecomposed(): void {
		$composer = $this->makeComposer();

		$card = ['id' => 'card-1', 'learnerId' => 'learner-1', 'reportPeriodId' => 'period-gone'];
		$composer->handle(event: $this->makeEvent(objectData: $card, schema: 'report-card', action: 'recompose', to: 'draft'));

		$this->assertSame(expected: [], actual: $this->savedObjects);
		$this->assertSame(
			expected: [
				[
					'[ReportCardComposer] ReportCard {id} recompose: governing ReportPeriod {period} not found.',
					['id' => 'card-1', 'period' => 'period-gone'],
				],
			],
			actual: $this->warnings()
		);
	}//end testACardWithoutItsPeriodIsNotRecomposed()

	/**
	 * Recomposing under a period that includes attendance recounts it over
	 * the period's cohorts and window.
	 *
	 * @return void
	 */
	public function testRecomposeRecountsAttendance(): void {
		$composer = $this->makeComposer(
			sessions: [
				['id' => 'session-1', 'cohortId' => 'cohort-a', 'startsAt' => '2026-01-10T09:00:00+00:00', 'endsAt' => '2026-01-10T10:00:00+00:00'],
				['id' => 'session-9', 'cohortId' => 'cohort-a', 'startsAt' => '2026-03-01T09:00:00+00:00', 'endsAt' => '2026-03-01T10:00:00+00:00'],
			],
			attendance: [
				['learnerId' => 'learner-1', 'sessionId' => 'session-1', 'status' => 'present'],
				['learnerId' => 'learner-1', 'sessionId' => 'session-9', 'status' => 'absent-unexcused'],
			],
			periods: [
				'period-1' => [
					'id' => 'period-1',
					'periodCode' => '1',
					'curriculumPlanIds' => [],
					'cohortIds' => ['cohort-a'],
					'startDate' => '2026-01-01',
					'endDate' => '2026-01-31',
				],
			],
		);

		$card = ['id' => 'card-1', 'learnerId' => 'learner-1', 'reportPeriodId' => 'period-1', 'attendanceSummary' => null];
		$composer->handle(event: $this->makeEvent(objectData: $card, schema: 'report-card', action: 'recompose', to: 'draft'));

		$cards = $this->savedCards();
		$this->assertCount(expectedCount: 1, haystack: $cards);
		$this->assertSame(expected: 1, actual: $cards[0]['attendanceSummary']['presentCount']);
		$this->assertSame(expected: 0, actual: $cards[0]['attendanceSummary']['absentUnexcusedCount']);
		$this->assertSame(expected: '2026-07-13T09:00:00+00:00', actual: $cards[0]['composedAt']);
		$this->assertSame(
			expected: [['[ReportCardComposer] ReportCard {id} recomposed.', ['id' => 'card-1']]],
			actual: array_map(static fn (array $r): array => [$r['message'], $r['context']], $this->logged->records)
		);
	}//end testRecomposeRecountsAttendance()
}//end class
