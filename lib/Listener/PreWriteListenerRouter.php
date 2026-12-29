<?php

/**
 * Learniq pre-write listener router.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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
 * @spec exclude Listener plumbing, not a behavioural requirement: it decides
 *       which of learniq's own pre-write listeners can act on a write, so the
 *       others are not built for it. Every listener keeps its own guard.
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\AccessibilityFeedbackReporterStamp;
use OCA\Learniq\Listener\AdmissionAdviceStamp;
use OCA\Learniq\Listener\AssessmentAttemptGateListener;
use OCA\Learniq\Listener\AssessmentAttemptTimeLimitListener;
use OCA\Learniq\Listener\AssessmentResultIntegrityListener;
use OCA\Learniq\Listener\AssignmentLearnerRefsStamp;
use OCA\Learniq\Listener\AttestationActorIpStamp;
use OCA\Learniq\Listener\AttestationFreezeListener;
use OCA\Learniq\Listener\BpvPlacementPhaseStamp;
use OCA\Learniq\Listener\BpvVisitProposalStamp;
use OCA\Learniq\Listener\CheckInWindowStamp;
use OCA\Learniq\Listener\CompetencyAlignmentListener;
use OCA\Learniq\Listener\ConcernReportReporterStamp;
use OCA\Learniq\Listener\ConferenceRoundBookingModeStamp;
use OCA\Learniq\Listener\ConferenceSignupPortalStamp;
use OCA\Learniq\Listener\ConferenceSlotBookingStamp;
use OCA\Learniq\Listener\ConferenceSlotBookingSync;
use OCA\Learniq\Listener\CourseNoticeStamp;
use OCA\Learniq\Listener\DataCorrectionRequestStamp;
use OCA\Learniq\Listener\ElectiveOfferCopiesStamp;
use OCA\Learniq\Listener\ElectiveSignUpRules;
use OCA\Learniq\Listener\EnrolmentPrerequisiteListener;
use OCA\Learniq\Listener\ExamObjectionDeadlineStamp;
use OCA\Learniq\Listener\ExamSittingPlacementCheck;
use OCA\Learniq\Listener\ExcuseRecoveryGuard;
use OCA\Learniq\Listener\ExcuseRequestOwnerStamp;
use OCA\Learniq\Listener\GradeEntryLearnerRefStamp;
use OCA\Learniq\Listener\HourWeekSubmissionStamp;
use OCA\Learniq\Listener\HrFieldOwnershipGuard;
use OCA\Learniq\Listener\InvigilatorAssignmentCheck;
use OCA\Learniq\Listener\LearnerUserIdStamp;
use OCA\Learniq\Listener\LearningRecordOwnerStamp;
use OCA\Learniq\Listener\LearningPlanTemplateStamp;
use OCA\Learniq\Listener\LeaveRequestPortalStamp;
use OCA\Learniq\Listener\LeaveRequestSchoolDaysStamp;
use OCA\Learniq\Listener\LessonNextStepGuard;
use OCA\Learniq\Listener\LessonNoteAuthorGuard;
use OCA\Learniq\Listener\LvsResultFreezeListener;
use OCA\Learniq\Listener\LvsResultLearnerRefStamp;
use OCA\Learniq\Listener\MaterialAttributionKeeper;
use OCA\Learniq\Listener\PortfolioEntryOwnershipListener;
use OCA\Learniq\Listener\PreviewWriteGuard;
use OCA\Learniq\Listener\ProctoringFlagReviewGuard;
use OCA\Learniq\Listener\PublishedGradeFreezeListener;
use OCA\Learniq\Listener\ReadableCopyStamp;
use OCA\Learniq\Listener\RegulationExemptionRequestStamp;
use OCA\Learniq\Listener\ReportCardGradeLinesStamp;
use OCA\Learniq\Listener\SovereigntyPolicySetByStamp;
use OCA\Learniq\Listener\StandbySlotDefaultsStamp;
use OCA\Learniq\Listener\SubjectChoiceConsentStamp;
use OCA\Learniq\Listener\SubmissionLearnerRefsStamp;
use OCA\Learniq\Listener\SubmissionOwnerStamp;
use OCA\Learniq\Listener\SubmissionResubmissionDateListener;
use OCA\Learniq\Listener\SyncedCohortGuard;
use OCA\Learniq\Listener\WerkprocesAssessmentLearnerStamp;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One listener per pre-write event in place of every learniq listener on it.
 *
 * Nextcloud builds each registered listener (and its dependencies) the first
 * time its event fires, so a create of any object used to build every learniq
 * ObjectCreatingEvent listener, each of which then returned on its schema
 * guard. This router resolves the written object's schema slug once and
 * builds and calls only the listeners whose guard can match it, in the order
 * they were registered before, and stops as soon as one stops propagation,
 * as the dispatcher did between them. A listener mapped to null is always
 * called. When the slug cannot be resolved, every listener is called.
 *
 * Boot-time filtered subscriptions (OpenRegister's ObjectEventSubscription)
 * still run after this router, as they ran after the register()-phase
 * listeners before.
 *
 * @spec exclude Listener plumbing, not a behavioural requirement.
 *
 * @template-implements IEventListener<Event>
 */
class PreWriteListenerRouter implements IEventListener {

	/**
	 * The schemas ReadableCopies covers (its EMPTY table's keys).
	 *
	 * @var list<string>
	 */
	private const READABLE_COPY_SLUGS = [
		'grade-entry',
		'final-grade',
		'assignment',
		'submission',
		'enrolment',
		'portfolio-share',
		'exam-assessor-assignment',
		'teacher-availability',
		'learner-profile',
		'credential',
		'bpv-hour-week',
	];

	/**
	 * Every learniq pre-write listener in its former register() order: event
	 * class, listener class, and the schema slugs its own guard accepts (null:
	 * always called; only EnrolmentPrerequisiteListener, whose guard reads the
	 * contract-gated schemaSlug() that can answer a raw id while the contract
	 * is off).
	 *
	 * @var list<array{0:class-string,1:class-string,2:list<string>|null}>
	 */
	public const LISTENERS = [
		[ObjectCreatingEvent::class, ExamObjectionDeadlineStamp::class, ['exam-objection']],
		[ObjectCreatingEvent::class, ConferenceRoundBookingModeStamp::class, ['conference-round']],
		[ObjectCreatingEvent::class, ConferenceSlotBookingStamp::class, ['conference-signup']],
		[ObjectUpdatingEvent::class, ConferenceSlotBookingSync::class, ['conference-slot']],
		[ObjectCreatingEvent::class, EnrolmentPrerequisiteListener::class, null],
		[ObjectCreatingEvent::class, AssessmentAttemptGateListener::class, ['assessment-result']],
		[ObjectCreatingEvent::class, AdmissionAdviceStamp::class, ['admission-advice']],
		[ObjectUpdatingEvent::class, AdmissionAdviceStamp::class, ['admission-advice']],
		[ObjectUpdatingEvent::class, AssessmentAttemptTimeLimitListener::class, ['assessment-result']],
		[ObjectUpdatingEvent::class, AssessmentResultIntegrityListener::class, ['assessment-result']],
		[ObjectUpdatingEvent::class, LvsResultFreezeListener::class, ['lvs-result']],
		[ObjectUpdatingEvent::class, AttestationFreezeListener::class, ['attestation']],
		[ObjectCreatingEvent::class, AttestationActorIpStamp::class, ['attestation']],
		[ObjectUpdatingEvent::class, AttestationActorIpStamp::class, ['attestation']],
		[ObjectCreatingEvent::class, ProctoringFlagReviewGuard::class, ['proctoring-session']],
		[ObjectUpdatingEvent::class, ProctoringFlagReviewGuard::class, ['proctoring-session']],
		[ObjectCreatingEvent::class, SubmissionOwnerStamp::class, ['submission']],
		[ObjectUpdatingEvent::class, SubmissionOwnerStamp::class, ['submission']],
		[ObjectCreatingEvent::class, ReportCardGradeLinesStamp::class, ['report-card']],
		[ObjectUpdatingEvent::class, ReportCardGradeLinesStamp::class, ['report-card']],
		[ObjectCreatingEvent::class, ExcuseRequestOwnerStamp::class, ['excuse-request']],
		[ObjectUpdatingEvent::class, ExcuseRequestOwnerStamp::class, ['excuse-request']],
		[ObjectUpdatingEvent::class, ExcuseRecoveryGuard::class, ['excuse-request']],
		[ObjectCreatingEvent::class, LeaveRequestSchoolDaysStamp::class, ['leave-request']],
		[ObjectUpdatingEvent::class, LeaveRequestSchoolDaysStamp::class, ['leave-request']],
		[ObjectCreatingEvent::class, LeaveRequestPortalStamp::class, ['leave-request']],
		[ObjectCreatingEvent::class, ConferenceSignupPortalStamp::class, ['conference-signup']],
		[ObjectCreatingEvent::class, CheckInWindowStamp::class, ['check-in-window']],
		[ObjectUpdatingEvent::class, CheckInWindowStamp::class, ['check-in-window']],
		[ObjectCreatingEvent::class, SubjectChoiceConsentStamp::class, ['subject-choice']],
		[ObjectUpdatingEvent::class, SubjectChoiceConsentStamp::class, ['subject-choice']],
		[ObjectCreatingEvent::class, LearningRecordOwnerStamp::class, ['learning-record-export', 'learning-record-share']],
		[ObjectUpdatingEvent::class, LearningRecordOwnerStamp::class, ['learning-record-export', 'learning-record-share']],
		[ObjectCreatingEvent::class, PortfolioEntryOwnershipListener::class, ['portfolio-entry']],
		[ObjectUpdatingEvent::class, PortfolioEntryOwnershipListener::class, ['portfolio-entry']],
		[ObjectCreatingEvent::class, LessonNoteAuthorGuard::class, ['lesson-note']],
		[ObjectUpdatingEvent::class, LessonNoteAuthorGuard::class, ['lesson-note']],
		[ObjectUpdatingEvent::class, SyncedCohortGuard::class, ['cohort']],
		[ObjectUpdatingEvent::class, HrFieldOwnershipGuard::class, ['learner-profile']],
		[ObjectCreatingEvent::class, CompetencyAlignmentListener::class, ['lesson', 'course', 'assignment', 'exam']],
		[ObjectUpdatingEvent::class, CompetencyAlignmentListener::class, ['lesson', 'course', 'assignment', 'exam']],
		[ObjectCreatingEvent::class, GradeEntryLearnerRefStamp::class, ['grade-entry']],
		[ObjectUpdatingEvent::class, GradeEntryLearnerRefStamp::class, ['grade-entry']],
		[ObjectCreatingEvent::class, LvsResultLearnerRefStamp::class, ['lvs-result']],
		[ObjectUpdatingEvent::class, LvsResultLearnerRefStamp::class, ['lvs-result']],
		[ObjectCreatingEvent::class, SubmissionLearnerRefsStamp::class, ['submission']],
		[ObjectUpdatingEvent::class, SubmissionLearnerRefsStamp::class, ['submission']],
		[ObjectCreatingEvent::class, AssignmentLearnerRefsStamp::class, ['assignment', 'session']],
		[ObjectUpdatingEvent::class, AssignmentLearnerRefsStamp::class, ['assignment', 'session']],
		[ObjectCreatingEvent::class, ReadableCopyStamp::class, self::READABLE_COPY_SLUGS],
		[ObjectUpdatingEvent::class, ReadableCopyStamp::class, self::READABLE_COPY_SLUGS],
		[ObjectUpdatingEvent::class, MaterialAttributionKeeper::class, ['material']],
		[ObjectCreatingEvent::class, CourseNoticeStamp::class, ['course-notice']],
		[ObjectCreatingEvent::class, LearningPlanTemplateStamp::class, ['learning-plan']],
		[ObjectUpdatingEvent::class, CourseNoticeStamp::class, ['course-notice']],
		[ObjectCreatingEvent::class, HourWeekSubmissionStamp::class, ['bpv-hour-week']],
		[ObjectUpdatingEvent::class, HourWeekSubmissionStamp::class, ['bpv-hour-week']],
		[ObjectCreatingEvent::class, WerkprocesAssessmentLearnerStamp::class, ['werkproces-assessment']],
		[ObjectUpdatingEvent::class, WerkprocesAssessmentLearnerStamp::class, ['werkproces-assessment']],
		[ObjectCreatingEvent::class, BpvPlacementPhaseStamp::class, ['bpv-placement']],
		[ObjectUpdatingEvent::class, BpvPlacementPhaseStamp::class, ['bpv-placement']],
		[ObjectCreatingEvent::class, BpvVisitProposalStamp::class, ['bpv-visit']],
		[ObjectUpdatingEvent::class, BpvVisitProposalStamp::class, ['bpv-visit']],
		[ObjectCreatingEvent::class, SubmissionResubmissionDateListener::class, ['submission']],
		[ObjectUpdatingEvent::class, SubmissionResubmissionDateListener::class, ['submission']],
		[ObjectCreatingEvent::class, LearnerUserIdStamp::class, ['external-training-record', 'exemption-case', 'exam-objection', 'fraud-case']],
		[ObjectUpdatingEvent::class, LearnerUserIdStamp::class, ['external-training-record', 'exemption-case', 'exam-objection', 'fraud-case']],
		[ObjectCreatingEvent::class, ElectiveSignUpRules::class, ['elective-sign-up']],
		[ObjectUpdatingEvent::class, ElectiveSignUpRules::class, ['elective-sign-up']],
		[ObjectCreatingEvent::class, ElectiveOfferCopiesStamp::class, ['elective-offer']],
		[ObjectUpdatingEvent::class, ElectiveOfferCopiesStamp::class, ['elective-offer']],
		[ObjectCreatingEvent::class, ExamSittingPlacementCheck::class, ['exam-sitting']],
		[ObjectUpdatingEvent::class, ExamSittingPlacementCheck::class, ['exam-sitting']],
		[ObjectCreatingEvent::class, InvigilatorAssignmentCheck::class, ['invigilator-assignment']],
		[ObjectCreatingEvent::class, StandbySlotDefaultsStamp::class, ['standby-slot']],
		[ObjectCreatingEvent::class, LessonNextStepGuard::class, ['lesson']],
		[ObjectUpdatingEvent::class, LessonNextStepGuard::class, ['lesson']],
		[ObjectCreatingEvent::class, PreviewWriteGuard::class, ['lesson-completion', 'assessment-result', 'xapi-statement']],
		[ObjectCreatingEvent::class, ConcernReportReporterStamp::class, ['concern-report']],
		[ObjectUpdatingEvent::class, ConcernReportReporterStamp::class, ['concern-report']],
		[ObjectCreatingEvent::class, AccessibilityFeedbackReporterStamp::class, ['accessibility-feedback']],
		[ObjectUpdatingEvent::class, AccessibilityFeedbackReporterStamp::class, ['accessibility-feedback']],
		[ObjectCreatingEvent::class, RegulationExemptionRequestStamp::class, ['regulation-exemption']],
		[ObjectUpdatingEvent::class, RegulationExemptionRequestStamp::class, ['regulation-exemption']],
		[ObjectCreatingEvent::class, SovereigntyPolicySetByStamp::class, ['sovereignty-policy']],
		[ObjectUpdatingEvent::class, SovereigntyPolicySetByStamp::class, ['sovereignty-policy']],
		[ObjectCreatingEvent::class, DataCorrectionRequestStamp::class, ['data-correction-request']],
		[ObjectUpdatingEvent::class, DataCorrectionRequestStamp::class, ['data-correction-request']],
		[ObjectUpdatingEvent::class, PublishedGradeFreezeListener::class, ['grade-entry']],
	];

	/**
	 * Listeners built in this request, by class.
	 *
	 * @var array<string, IEventListener|null>
	 */
	private array $built = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface              $container      Builds a listener only when it is called.
	 * @param ListenerSchemaResolverInterface $schemaResolver The slug every mapped guard compares.
	 * @param LoggerInterface                 $logger         Logs a listener that cannot be built.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Call the learniq listeners of this event that can act on this object.
	 *
	 * @param Event $event The pre-write event.
	 *
	 * @return void
	 *
	 * @spec exclude Listener plumbing, not a behavioural requirement.
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false && $event instanceof ObjectUpdatingEvent === false) {
			return;
		}

		$slugs = $this->slugsOf(event: $event);
		foreach (self::LISTENERS as [$eventClass, $listenerClass, $accepts]) {
			if ($event->isPropagationStopped() === true) {
				return;
			}

			if ($event::class !== $eventClass || self::wanted(accepts: $accepts, slugs: $slugs) === false) {
				continue;
			}

			$this->listener(class: $listenerClass)?->handle($event);
		}
	}//end handle()

	/**
	 * Whether a listener with these accepted slugs can act on these slugs.
	 *
	 * @param list<string>|null $accepts The slugs the listener's guard accepts, null for any.
	 * @param list<string>|null $slugs   The written object's slugs, null when unknown.
	 *
	 * @return bool
	 *
	 * @spec exclude Listener plumbing, not a behavioural requirement.
	 */
	public static function wanted(?array $accepts, ?array $slugs): bool {
		if ($accepts === null || $slugs === null) {
			return true;
		}

		return array_intersect($accepts, $slugs) !== [];
	}//end wanted()

	/**
	 * The guard slugs of the written object, and of the stored one on an
	 * update (a guard may look at either), or null when resolving failed.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The pre-write event.
	 *
	 * @return list<string>|null
	 */
	private function slugsOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ?array {
		try {
			if ($event instanceof ObjectUpdatingEvent === true) {
				return [
					$this->schemaResolver->guardSchemaSlug(entity: $event->getNewObject()),
					$this->schemaResolver->guardSchemaSlug(entity: $event->getOldObject()),
				];
			}

			return [$this->schemaResolver->guardSchemaSlug(entity: $event->getObject())];
		} catch (Throwable) {
			return null;
		}
	}//end slugsOf()

	/**
	 * Build a listener once per request; a listener that cannot be built is
	 * logged and skipped, as Nextcloud's lazy listener did.
	 *
	 * @param string $class The listener class.
	 *
	 * @return IEventListener|null
	 */
	private function listener(string $class): ?IEventListener {
		if (array_key_exists($class, $this->built) === false) {
			$this->built[$class] = null;
			try {
				$listener = $this->container->get($class);
				if ($listener instanceof IEventListener) {
					$this->built[$class] = $listener;
				}
			} catch (Throwable $exception) {
				$this->logger->error(
					'[PreWriteListenerRouter] Could not build {listener}: {msg}',
					['listener' => $class, 'msg' => $exception->getMessage()]
				);
			}
		}

		return $this->built[$class];
	}//end listener()
}//end class
