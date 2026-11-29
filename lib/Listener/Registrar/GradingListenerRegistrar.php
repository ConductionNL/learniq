<?php

/**
 * Learniq Grading Listener Registrar
 *
 * One of the domain-scoped registrars `Application::register()` delegates its
 * event-listener wiring to, so no single class has to name every listener in
 * the app. This one wires the grading, credential and evidence bridges: the
 * listeners that turn a completed/approved/graded domain event into a
 * GradeEntry, a FinalGrade recompute, a Credential or an AttendanceFlag.
 *
 * Every listener below is an ADR-031 legitimate exception: a cross-object
 * write no declarative schema expression covers.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener\Registrar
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener\Registrar;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\Learniq\Lifecycle\AttendanceFlagCreationHandler;
use OCA\Learniq\Lifecycle\ExcuseApprovalHandler;
use OCA\Learniq\Listener\CredentialIssuanceHandler;
use OCA\Learniq\Listener\ExamObjectionDeadlineStamp;
use OCA\Learniq\Listener\ExamProgressCascade;
use OCA\Learniq\Listener\ExamSittingEstablishHandler;
use OCA\Learniq\Listener\ExamObjectionDecisionHandler;
use OCA\Learniq\Listener\ExemptionGrantHandler;
use OCA\Learniq\Listener\GradeRollupHandler;
use OCA\Learniq\Listener\ItemAnalysisRecomputeHandler;
use OCA\Learniq\Listener\LearningPlanEvaluationHandler;
use OCA\Learniq\Listener\PortfolioGradeEmitHandler;
use OCA\Learniq\Listener\RegulationAssignmentHandler;
use OCA\Learniq\Listener\WerkprocesGradeEmitHandler;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Wires the grading, credential-issuance and evidence-to-GradeEntry bridges.
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
 */
class GradingListenerRegistrar {

	use RegistersEventListeners;

	/**
	 * Event and listener class pairs registered by register(), in order.
	 */
	private const LISTENERS = [
		// ADR-031 legitimate exception: Enrolment.completed → Credential.issue bridge.
		// Listens for OR's ObjectTransitionedEvent; issues a Credential when an
		// Enrolment transitions to `completed` and the Course names a certificate template.
		[ObjectTransitionedEvent::class, CredentialIssuanceHandler::class],
		// ADR-031 exception: Regulation publish -> mandatory Enrolments for its audience (learniq#951).
		[ObjectTransitionedEvent::class, RegulationAssignmentHandler::class],
		// ADR-031 legitimate exception: GradeEntry.published → FinalGrade recompute bridge,
		// and AssessmentResult.graded → concept GradeEntry creation bridge.
		// Listens for OR's ObjectTransitionedEvent; the GradeRollupHandler filters to the
		// relevant schemas and states. All FinalGrade computation logic lives in
		// GradeFormulaEvaluator (stateless calculation engine — ADR-031 "above schema metadata").
		[ObjectTransitionedEvent::class, GradeRollupHandler::class],
		// ADR-031 legitimate exception: LearningPlanEvaluation.recorded → LearningPlan
		// goal-status + nextReviewAt update bridge.
		// When an evaluation transitions to `recorded`, the handler updates the parent
		// LearningPlan's goals[] statuses and nextReviewAt date then persists via
		// ObjectService::saveObject. No declarative schema expression covers this cross-object
		// write.
		[ObjectTransitionedEvent::class, LearningPlanEvaluationHandler::class],
		// ADR-031 legitimate exception: ExcuseRequest.approved → AttendanceRecord flip bridge.
		// When an ExcuseRequest transitions to `approved`, the handler queries matching
		// AttendanceRecords (same learner, absent-unexcused, markedAt within dateFrom/dateTo)
		// and flips each to absent-excused + sets excuseRequestId via ObjectService::saveObject.
		[ObjectTransitionedEvent::class, ExcuseApprovalHandler::class],
		// ADR-031 legitimate exception: AttendanceThreshold calculatedChange crossing → AttendanceFlag creation.
		// When OR fires a threshold-crossed event for an AttendanceThreshold, the handler
		// creates an AttendanceFlag (open) with mentor/window/metric details and, when
		// onCross.dataExchangeTarget is set, asks integriq for an exchange job to that target.
		// It does NOT auto-act against the learner.
		[ObjectTransitionedEvent::class, AttendanceFlagCreationHandler::class],
		// ADR-031 legitimate exception: WerkprocesAssessment `confirmed` transition →
		// GradeEntry create/update bridge, matching GradeRollupHandler's cross-schema
		// write-bridge shape. WerkprocesAssessment computes no final grade itself.
		[ObjectTransitionedEvent::class, WerkprocesGradeEmitHandler::class],
		// ADR-031 legitimate exception (eportfolio): Portfolio `graded` transition →
		// concept GradeEntry create + back-link bridge, mirroring
		// GradeRollupHandler::handleAssessmentResultGraded()/WerkprocesGradeEmitHandler's
		// existing cross-schema write-bridge shape exactly. Portfolio computes no
		// final grade itself.
		[ObjectTransitionedEvent::class, PortfolioGradeEmitHandler::class],
		// ADR-031 legitimate exception: ExemptionCase `granted` → GradeEntry
		// (sourceKind: exemption) create + publish bridge. Creates a GradeEntry
		// with value:null and drives it through the *existing* publish transition
		// so the standard audit trail and gradePublished notification fire
		// unchanged, per exam-board-case-handling design §4.
		[ObjectTransitionedEvent::class, ExemptionGrantHandler::class],
		// ADR-031 legitimate exception (exam-committee-today-and-keuzedelen):
		// ExamObjection `decided` with a changed result -> the contested
		// GradeEntry gets the new value through its own revise and republish,
		// so the publish guards run and the audit trail keeps the old value.
		[ObjectTransitionedEvent::class, ExamObjectionDecisionHandler::class],
		// A new ExamObjection gets its decision deadline from the exam
		// regulation's term in working days (server-written, never the creator's).
		[ObjectCreatingEvent::class, ExamObjectionDeadlineStamp::class],
		// ADR-031 legitimate exception (exam-committee-today-and-keuzedelen):
		// ExamSitting `established` -> every result of the sitting that is not
		// yet established gets the sitting's establishedAt and establishedBy, so
		// the committee establishes them all at once.
		[ObjectTransitionedEvent::class, ExamSittingEstablishHandler::class],
		// Exam-committee-today-and-keuzedelen: a published result, a new sitting, or an
		// established or cancelled sitting re-derives the exam progress line and the
		// next sitting on the students it touches (server-written copies).
		[ObjectTransitionedEvent::class, ExamProgressCascade::class],
		[ObjectCreatedEvent::class, ExamProgressCascade::class],
		// ADR-031 legitimate exception (assessment-item-pools-and-analysis):
		// AssessmentResult.graded -> ItemStatistics/AssessmentReliability
		// recompute + ItemRevisionFlag creation bridge. Listens for the SAME
		// ObjectTransitionedEvent<AssessmentResult, graded> GradeRollupHandler
		// already reacts to (a sibling listener, not an edit to that class).
		// The statistics themselves (p-value, corrected item-total
		// correlation, distractor analysis, Cronbach's alpha) are computed by
		// ItemAnalysisService — arithmetic that exceeds OR's declarative
		// aggregation engine (design.md's aggregation-engine-insufficiency
		// table). Never auto-alters the flagged Item.
		[ObjectTransitionedEvent::class, ItemAnalysisRecomputeHandler::class],
	];

	/**
	 * Register every grading/credential listener.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerEventListeners(context: $context, listeners: self::LISTENERS);

	}//end register()
}//end class
