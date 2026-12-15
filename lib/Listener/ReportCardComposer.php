<?php

/**
 * Learniq Report Card Composer
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * IEventListener for two ObjectTransitionedEvents (register=learniq):
 *  - schema=report-period, action=compose (open -> composed): composes one
 *    `draft` ReportCard per learner in `cohortIds[] -> Cohort.learnerIds`.
 *  - schema=report-card, action=recompose (draft -> draft self-loop):
 *    re-runs the same composition for a single, already-existing `draft`
 *    ReportCard, overwriting its `subjectGrades[]`/`attendanceSummary`.
 *
 * Mirrors DataExchangeRunHandler::composeLeerplichtDossier()/
 * composeSwvDossier()'s "assemble from multiple linked objects" shape
 * (ADR-031 cross-object write bridge) — NOT the DataExchangeJob queue those
 * methods live in, per report-card's own "Composition is a declared-
 * transition-triggered PHP composer, not a DataExchangeJob and not a
 * TimedJob" requirement.
 *
 * For every learner in scope, for every `curriculumPlanId` in
 * `ReportPeriod.curriculumPlanIds[]` whose `CurriculumPlan.components[]`
 * declares a component matching the period's `periodCode`, reads the
 * learner's `FinalGrade.breakdown.periods[periodCode]` (already computed by
 * GradeRollupHandler — this class NEVER recomputes it) plus the contributing
 * published `GradeEntry` ids for that (learner, curriculumPlanId, period),
 * and — when `attendanceIncluded` — aggregates `AttendanceRecord`s within
 * `[startDate, endDate]` (via a two-step Session-then-AttendanceRecord fetch,
 * mirroring `TimetableController::fetchSessions()`'s window-overlap style).
 * A subject with no matching period component contributes no
 * `subjectGrades[]` row, not an error, per report-card's own scenario.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/report-card/spec.md#requirement-composition-is-a-declared-transition-triggered-php-composer-not-a-dataexchangejob-and-not-a-timedjob
 * @spec openspec/specs/report-card/spec.md#scenario-composing-a-period-creates-one-reportcard-per-cohort-learner
 * @spec openspec/specs/report-card/spec.md#scenario-a-subject-with-no-matching-period-component-contributes-no-row-not-an-error
 * @spec openspec/specs/report-card/spec.md#requirement-composition-is-a-declared-transition-triggered-php-composer-not-a-dataexchangejob-and-not-a-timedjob
 * @spec openspec/specs/report-card/spec.md#scenario-an-untemplated-cohort-composes-exactly-as-before-this-change
 * @spec openspec/specs/report-card/spec.md#scenario-a-templated-cohort-composes-only-the-sections-its-template-declares
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\AttendanceWindowAggregatorInterface;
use OCA\Learniq\Kernel\Contracts\LearnerRefResolverInterface;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\ReportCardTemplateSectionResolverInterface;
use OCA\Learniq\Support\EntityRow;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Composes ReportCards for a ReportPeriod's `compose` transition, and
 * re-composes a single ReportCard for its own `recompose` self-loop.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/report-card/spec.md#requirement-composition-is-a-declared-transition-triggered-php-composer-not-a-dataexchangejob-and-not-a-timedjob
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The thirteenth collaborator is ListenerSchemaResolver,
 *                                                 which every transition listener needs to read the ids
 *                                                 OpenRegister sends; splitting the class for it would hide
 *                                                 the listener's one job across two files.
 */
class ReportCardComposer implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const REPORT_PERIOD_SCHEMA = 'report-period';
	private const REPORT_CARD_SCHEMA = 'report-card';
	private const COHORT_SCHEMA = 'cohort';
	private const CURRICULUM_PLAN_SCHEMA = 'curriculum-plan';
	private const FINAL_GRADE_SCHEMA = 'final-grade';
	private const GRADE_ENTRY_SCHEMA = 'grade-entry';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access service.
	 * @param ITimeFactory $timeFactory NC time source (injectable "now" for tests).
	 * @param LoggerInterface $logger PSR logger.
	 * @param AttendanceWindowAggregatorInterface $attendance Resolves window Sessions and aggregates attendance.
	 * @param ReportCardTemplateSectionResolverInterface $templateSections Resolves a template's declared
	 *                                                            sections and gates population by
	 *                                                            them (report-card-templates change).
	 * @param LearnerRefResolverInterface $learnerRefs Nextcloud user id to LearnerProfile UUID, the card's learnerRef.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
		private readonly AttendanceWindowAggregatorInterface $attendance,
		private readonly ReportCardTemplateSectionResolverInterface $templateSections,
		private readonly LearnerRefResolverInterface $learnerRefs,
		private readonly ListenerSchemaResolverInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Handle an ObjectTransitionedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-composing-a-period-creates-one-reportcard-per-cohort-learner
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return;
		}

		if ($this->schemas->eventSchema(event: $event) === self::REPORT_PERIOD_SCHEMA && $event->getAction() === 'compose') {
			$this->composeForPeriod(period: $event->getObject()->jsonSerialize());
			return;
		}

		if ($this->schemas->eventSchema(event: $event) === self::REPORT_CARD_SCHEMA && $event->getAction() === 'recompose') {
			$this->recomposeCard(card: $event->getObject()->jsonSerialize());
		}

	}//end handle()

	/**
	 * Compose one `draft` ReportCard per learner in `cohortIds[] ->
	 * Cohort.learnerIds` for a ReportPeriod that just transitioned to
	 * `composed`.
	 *
	 * @param array<string,mixed> $period The ReportPeriod data array.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-composing-a-period-creates-one-reportcard-per-cohort-learner
	 */
	private function composeForPeriod(array $period): void {
		$periodId = (string)($period['id'] ?? ($period['uuid'] ?? ''));
		$periodCode = (string)($period['periodCode'] ?? '');

		if ($periodId === '' || $periodCode === '') {
			$this->logger->warning('[ReportCardComposer] ReportPeriod missing id/periodCode; aborting composition.');
			return;
		}

		$curriculumPlanIds = $this->stringList(value: $period['curriculumPlanIds'] ?? []);
		$cohortIds = $this->stringList(value: $period['cohortIds'] ?? []);
		$startDate = (string)($period['startDate'] ?? '');
		$endDate = (string)($period['endDate'] ?? '');
		$attendanceIncluded = ($period['attendanceIncluded'] ?? true) === true;
		$tenantId = (string)($period['tenant_id'] ?? '');

		$qualifyingPlanIds = $this->qualifyingCurriculumPlanIds(curriculumPlanIds: $curriculumPlanIds, periodCode: $periodCode);

		[$learnerCohortMap, $learnerIds, $cohortTemplateMap] = $this->resolveLearnersByCohort(cohortIds: $cohortIds);

		$sessionIds = [];
		if ($attendanceIncluded === true) {
			$sessionIds = $this->attendance->fetchWindowSessionIds(cohortIds: $cohortIds, startDate: $startDate, endDate: $endDate);
		}

		$createdCount = 0;

		$context = [
			'periodId' => $periodId,
			'periodCode' => $periodCode,
			'qualifyingPlanIds' => $qualifyingPlanIds,
			'attendanceIncluded' => $attendanceIncluded,
			'sessionIds' => $sessionIds,
			'tenantId' => $tenantId,
		];
		foreach ($learnerIds as $learnerId) {
			$cohortId = $learnerCohortMap[$learnerId] ?? null;
			$reportCard = $this->composeCard(
				learnerId: $learnerId,
				context: $context + ['cohortId' => $cohortId, 'templateId' => $cohortTemplateMap[$cohortId] ?? null]
			);

			$this->objectService->saveObject(
				object: $reportCard,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::REPORT_CARD_SCHEMA))
			);
			$createdCount++;
		}

		$this->logger->info(
			'[ReportCardComposer] ReportPeriod {period}: {count} ReportCard(s) composed.',
			['period' => $periodId, 'count' => $createdCount]
		);

	}//end composeForPeriod()

	/**
	 * The draft ReportCard of one learner in the period being composed.
	 *
	 * @param string               $learnerId The learner.
	 * @param array<string, mixed> $context   periodId, periodCode, qualifyingPlanIds, attendanceIncluded,
	 *                                        sessionIds, tenantId, and the learner's cohortId and templateId.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-composing-a-period-creates-one-reportcard-per-cohort-learner
	 */
	private function composeCard(string $learnerId, array $context): array {
		$sectionKinds = $this->templateSections->resolveSectionKinds(rawTemplateId: $context['templateId']);

		$subjectGrades = [];
		if ($this->templateSections->sectionEnabled(kind: 'grades', sectionKinds: $sectionKinds) === true) {
			$subjectGrades = $this->buildSubjectGrades(
				learnerId: $learnerId,
				curriculumPlanIds: $context['qualifyingPlanIds'],
				periodCode: $context['periodCode']
			);
		}

		$attendanceSummary = null;
		if ($this->templateSections->attendanceSectionEnabled(attendanceIncluded: $context['attendanceIncluded'], sectionKinds: $sectionKinds) === true) {
			$attendanceSummary = $this->attendance->buildAttendanceSummary(learnerId: $learnerId, sessionIds: $context['sessionIds']);
		}

		return [
			'learnerId' => $learnerId,
			'learnerRef' => $this->learnerRefs->resolve(learnerId: $learnerId),
			'reportPeriodId' => $context['periodId'],
			'cohortId' => $context['cohortId'],
			'templateId' => $context['templateId'],
			'subjectGrades' => $subjectGrades,
			'attendanceSummary' => $attendanceSummary,
			'mentorComment' => null,
			'competencyAttainment' => null,
			'composedAt' => $this->now(),
			'docudeskRenderStatus' => null,
			'docudeskRequestedAt' => null,
			'docudeskDocumentRef' => null,
			'docudeskRenderError' => null,
			'tenant_id' => $context['tenantId'],
			'lifecycle' => 'draft',
		];
	}//end composeCard()

	/**
	 * Re-run composition for a single, already-existing `draft` ReportCard
	 * (the `recompose` self-loop), overwriting its `subjectGrades[]` and
	 * `attendanceSummary`.
	 *
	 * @param array<string,mixed> $card The ReportCard data array (post-transition, still `draft`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-card/spec.md#requirement-composition-is-a-declared-transition-triggered-php-composer-not-a-dataexchangejob-and-not-a-timedjob
	 */
	private function recomposeCard(array $card): void {
		$cardId = (string)($card['id'] ?? ($card['uuid'] ?? ''));
		$learnerId = (string)($card['learnerId'] ?? '');
		$reportPeriodId = (string)($card['reportPeriodId'] ?? '');

		if ($cardId === '' || $learnerId === '' || $reportPeriodId === '') {
			$this->logger->warning(
				'[ReportCardComposer] ReportCard {id} missing id/learnerId/reportPeriodId; aborting recompose.',
				['id' => $cardId]
			);
			return;
		}

		$period = $this->objectService->find(
			id: $reportPeriodId,
			options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::REPORT_PERIOD_SCHEMA)
		);
		if ($period === null) {
			$this->logger->warning(
				'[ReportCardComposer] ReportCard {id} recompose: governing ReportPeriod {period} not found.',
				['id' => $cardId, 'period' => $reportPeriodId]
			);
			return;
		}

		$periodData = $this->normalise(row: $period);

		[$subjectGrades, $attendanceSummary] = $this->recomposedSections(card: $card, periodData: $periodData);

		$updated = $card;
		$updated['subjectGrades'] = $subjectGrades;
		$updated['attendanceSummary'] = $attendanceSummary;
		$updated['composedAt'] = $this->now();

		$this->objectService->saveObject(
			object: $updated,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::REPORT_CARD_SCHEMA))
		);

		$this->logger->info('[ReportCardComposer] ReportCard {id} recomposed.', ['id' => $cardId]);

	}//end recomposeCard()

	/**
	 * The grade and attendance sections of a card, recomputed against its period.
	 *
	 * @param array<string, mixed> $card       The ReportCard.
	 * @param array<string, mixed> $periodData Its governing ReportPeriod.
	 *
	 * @return array{0: array<int, mixed>, 1: mixed} subjectGrades and attendanceSummary.
	 *
	 * @spec openspec/specs/report-card/spec.md#requirement-composition-is-a-declared-transition-triggered-php-composer-not-a-dataexchangejob-and-not-a-timedjob
	 */
	private function recomposedSections(array $card, array $periodData): array {
		$learnerId = (string)($card['learnerId'] ?? '');
		$periodCode = (string)($periodData['periodCode'] ?? '');
		$curriculumPlanIds = $this->stringList(value: $periodData['curriculumPlanIds'] ?? []);
		$attendanceIncluded = ($periodData['attendanceIncluded'] ?? true) === true;
		$startDate = (string)($periodData['startDate'] ?? '');
		$endDate = (string)($periodData['endDate'] ?? '');

		$qualifyingPlanIds = $this->qualifyingCurriculumPlanIds(curriculumPlanIds: $curriculumPlanIds, periodCode: $periodCode);

		$sectionKinds = $this->templateSections->resolveSectionKinds(rawTemplateId: $card['templateId'] ?? null);

		$subjectGrades = [];
		if ($this->templateSections->sectionEnabled(kind: 'grades', sectionKinds: $sectionKinds) === true) {
			$subjectGrades = $this->buildSubjectGrades(learnerId: $learnerId, curriculumPlanIds: $qualifyingPlanIds, periodCode: $periodCode);
		}

		$attendanceSummary = null;
		if ($this->templateSections->attendanceSectionEnabled(attendanceIncluded: $attendanceIncluded, sectionKinds: $sectionKinds) === true) {
			$cohortIds = $this->stringList(value: $periodData['cohortIds'] ?? []);
			$sessionIds = $this->attendance->fetchWindowSessionIds(cohortIds: $cohortIds, startDate: $startDate, endDate: $endDate);
			$attendanceSummary = $this->attendance->buildAttendanceSummary(learnerId: $learnerId, sessionIds: $sessionIds);
		}

		return [$subjectGrades, $attendanceSummary];
	}//end recomposedSections()

	/**
	 * Filter `curriculumPlanIds` down to those whose `CurriculumPlan.components[]`
	 * declares at least one component matching `periodCode`.
	 *
	 * @param array<int,string> $curriculumPlanIds Candidate CurriculumPlan UUIDs.
	 * @param string $periodCode The ReportPeriod's periodCode.
	 *
	 * @return array<int,string> The subset that qualifies.
	 *
	 * @spec openspec/specs/report-card/spec.md#scenario-a-subject-with-no-matching-period-component-contributes-no-row-not-an-error
	 */
	private function qualifyingCurriculumPlanIds(array $curriculumPlanIds, string $periodCode): array {
		$qualifying = [];

		foreach ($curriculumPlanIds as $curriculumPlanId) {
			$plan = $this->objectService->find(
				id: $curriculumPlanId,
				options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::CURRICULUM_PLAN_SCHEMA)
			);
			if ($plan === null) {
				continue;
			}

			$planData = $this->normalise(row: $plan);
			$components = $planData['components'] ?? [];
			if (is_array($components) === false) {
				continue;
			}

			foreach ($components as $component) {
				if (is_array($component) === false) {
					continue;
				}

				if ((string)($component['period'] ?? '') === $periodCode) {
					$qualifying[] = $curriculumPlanId;
					break;
				}
			}
		}//end foreach

		return $qualifying;
	}//end qualifyingCurriculumPlanIds()

	/**
	 * Resolve every learner in `cohortIds[] -> Cohort.learnerIds`, a
	 * learnerId => cohortId map (first cohort a learner is found in wins,
	 * denormalised onto the composed ReportCard), and a cohortId =>
	 * reportCardTemplateId map (report-card-templates change) so the caller
	 * can look up each learner's assigned template without a second Cohort
	 * fetch.
	 *
	 * @param array<int,string> $cohortIds ReportPeriod.cohortIds.
	 *
	 * @return array{0:array<string,string>,1:array<int,string>,2:array<string,string|null>}
	 *         [learnerId => cohortId map, unique learnerIds list, cohortId => reportCardTemplateId map].
	 */
	private function resolveLearnersByCohort(array $cohortIds): array {
		$learnerCohortMap = [];
		$cohortTemplateMap = [];

		foreach ($cohortIds as $cohortId) {
			$cohort = $this->objectService->find(
				id: $cohortId,
				options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::COHORT_SCHEMA)
			);
			if ($cohort === null) {
				continue;
			}

			$cohortData = $this->normalise(row: $cohort);
			$learnerIds = $this->stringList(value: $cohortData['learnerIds'] ?? []);

			$cohortTemplateMap[$cohortId] = $cohortData['reportCardTemplateId'] ?? null;

			foreach ($learnerIds as $learnerId) {
				if (isset($learnerCohortMap[$learnerId]) === false) {
					$learnerCohortMap[$learnerId] = $cohortId;
				}
			}
		}//end foreach

		return [$learnerCohortMap, array_keys($learnerCohortMap), $cohortTemplateMap];
	}//end resolveLearnersByCohort()

	/**
	 * Build the `subjectGrades[]` array for a learner: one row per qualifying
	 * `curriculumPlanId`, populated from that learner's
	 * `FinalGrade.breakdown.periods[periodCode]` plus the contributing
	 * published `GradeEntry` ids for that (learner, curriculumPlanId, period).
	 *
	 * @param string $learnerId NC user ID.
	 * @param array<int,string> $curriculumPlanIds Qualifying CurriculumPlan UUIDs.
	 * @param string $periodCode The ReportPeriod's periodCode.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function buildSubjectGrades(string $learnerId, array $curriculumPlanIds, string $periodCode): array {
		$scope = ['learnerId' => $learnerId, 'periodCode' => $periodCode];

		return array_map(
			fn ($curriculumPlanId): array => $this->subjectGrade(scope: $scope, curriculumPlanId: $curriculumPlanId),
			array_values($curriculumPlanIds)
		);
	}//end buildSubjectGrades()

	/**
	 * One `subjectGrades[]` row: the learner's period average from the
	 * plan's FinalGrade and the contributing published GradeEntry ids.
	 *
	 * @param array{learnerId: string, periodCode: string} $scope            The learner's NC user ID and the ReportPeriod's periodCode.
	 * @param mixed                                        $curriculumPlanId The qualifying CurriculumPlan UUID.
	 *
	 * @return array<string,mixed>
	 */
	private function subjectGrade(array $scope, mixed $curriculumPlanId): array {
		$periodCode = $scope['periodCode'];
		$finalGrade = $this->planFinalGrade(learnerId: $scope['learnerId'], curriculumPlanId: $curriculumPlanId);

		$breakdown = $finalGrade['breakdown'] ?? [];

		$periods = [];
		if (is_array($breakdown) === true) {
			$periods = $breakdown['periods'] ?? [];
		}

		$periodAverage = null;
		if (is_array($periods) === true) {
			$periodAverage = $periods[$periodCode] ?? null;
		}

		return [
			'curriculumPlanId' => $curriculumPlanId,
			'courseId' => $finalGrade['courseId'] ?? null,
			'periodAverage' => $this->toNullableFloat(value: $periodAverage),
			'passed' => $finalGrade['passed'] ?? null,
			'teacherComment' => null,
			'sourceGradeEntryIds' => $this->sourceGradeEntryIds(scope: $scope, curriculumPlanId: $curriculumPlanId),
		];
	}//end subjectGrade()

	/**
	 * The learner's FinalGrade for a plan, normalised, or [] when there is none.
	 *
	 * @param string $learnerId        NC user ID.
	 * @param mixed  $curriculumPlanId The CurriculumPlan UUID.
	 *
	 * @return array<string,mixed>
	 */
	private function planFinalGrade(string $learnerId, mixed $curriculumPlanId): array {
		$finalGrades = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::FINAL_GRADE_SCHEMA,
					'learnerId' => $learnerId,
					'curriculumPlanId' => $curriculumPlanId,
				],
				'limit' => 1,
			]
		);

		$finalGrade = [];
		if (empty($finalGrades) === false) {
			$finalGrade = $this->normalise(row: $finalGrades[0]);
		}

		return $finalGrade;
	}//end planFinalGrade()

	/**
	 * The ids of the published GradeEntries for (learner, plan, period).
	 *
	 * @param array{learnerId: string, periodCode: string} $scope            The learner's NC user ID and the ReportPeriod's periodCode.
	 * @param mixed                                        $curriculumPlanId The CurriculumPlan UUID.
	 *
	 * @return array<int,string>
	 */
	private function sourceGradeEntryIds(array $scope, mixed $curriculumPlanId): array {
		$learnerId = $scope['learnerId'];
		$periodCode = $scope['periodCode'];
		$sourceGradeEntries = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::GRADE_ENTRY_SCHEMA,
					'learnerId' => $learnerId,
					'curriculumPlanId' => $curriculumPlanId,
					'period' => $periodCode,
					'lifecycle' => 'published',
				],
				'limit' => 500,
			]
		);

		return array_values(
			array_filter(
				array_map(
					function ($entry): string {
						$entry = $this->normalise(row: $entry);
						return (string)($entry['id'] ?? ($entry['uuid'] ?? ''));
					},
					$sourceGradeEntries
				),
				static fn (string $id): bool => $id !== ''
			)
		);
	}//end sourceGradeEntryIds()

	/**
	 * Current moment as an ISO-8601 string, via the injected time source.
	 *
	 * @return string
	 */
	private function now(): string {
		return $this->timeFactory->getDateTime()->format(\DATE_ATOM);
	}//end now()

	/**
	 * Coerce a mixed value into a float, or null when not numeric.
	 *
	 * @param mixed $value Raw FinalGrade.breakdown.periods[periodCode] value.
	 *
	 * @return float|null
	 */
	private function toNullableFloat(mixed $value): ?float {
		if (is_numeric($value) === false) {
			return null;
		}

		return (float)$value;
	}//end toNullableFloat()

	/**
	 * Coerce a mixed array value into a list of non-empty strings.
	 *
	 * @param mixed $value Raw property value.
	 *
	 * @return array<int,string>
	 */
	private function stringList(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(
			array_filter(
				array_map(static fn ($item): string => (string)$item, $value),
				static fn (string $item): bool => $item !== ''
			)
		);

	}//end stringList()

	/**
	 * Normalise an ObjectService row/entity to a plain array.
	 *
	 * @param mixed $row Raw row from ObjectService::findAll()/find().
	 *
	 * @return array<string,mixed>
	 */
	private function normalise(mixed $row): array {
		return (new EntityRow())->asArray(row: $row);
	}//end normalise()
}//end class
