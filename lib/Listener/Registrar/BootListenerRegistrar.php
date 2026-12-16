<?php

/**
 * Learniq Boot Listener Registrar
 *
 * The boot-phase half of the app's listener wiring, delegated to from
 * `Application::boot()`. Every listener here declares the register/schema pair
 * it reacts to up front, so an uninterested object write never constructs it.
 *
 * This MUST run from boot(), never from register(). Nextcloud enables each
 * app's autoloader immediately before calling THAT app's own register(), so
 * from register() the `class_exists()` guard in
 * {@see self::registerFilteredObjectListener()} is boot-order dependent:
 * OpenRegister's classes are only autoloadable to apps that happen to register
 * after it, and every earlier app silently took the unfiltered fallback branch.
 * boot() runs only after every app's register() has completed, so the guard
 * resolves regardless of this app's position.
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
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Learniq\Lifecycle\XapiCompletionHandler;
use OCA\Learniq\Listener\AssessmentDrawResolver;
use OCA\Learniq\Listener\AttendanceSummaryListener;
use OCA\Learniq\Listener\BpvVisitPhaseRollup;
use OCA\Learniq\Listener\CohortNameCascade;
use OCA\Learniq\Listener\ConferenceInvitationSync;
use OCA\Learniq\Listener\ConferenceSlotBookingSync;
use OCA\Learniq\Listener\ElectiveOfferCopiesStamp;
use OCA\Learniq\Listener\ConferenceSlotPupilMayBookCascade;
use OCA\Learniq\Listener\ConferenceWaitlistPlacement;
use OCA\Learniq\Listener\CourseDayStatusCascade;
use OCA\Learniq\Listener\EmployerBookingCascade;
use OCA\Learniq\Listener\ExamProgressCascade;
use OCA\Learniq\Listener\LearningRecordCreatedTransition;
use OCA\Learniq\Listener\NonCommercialWithholdingCascade;
use OCA\Learniq\Listener\PlacementQualificationCascade;
use OCA\Learniq\Listener\SessionMoveNoticeHandler;
use OCA\Learniq\Listener\TimetableDayNoticeHandler;
use OCA\Learniq\Listener\TrainerStepTaskSync;
use OCA\Learniq\Listener\SchoolAdviesVoorlopigRodHandler;
use OCA\Learniq\Listener\HourWeekTotalRollup;
use OCA\Learniq\Listener\LearnerGroupLabelCascade;
use OCA\Learniq\Listener\ProfileScopeChangeHandler;
use OCA\Learniq\Listener\CompetencyAttainmentRollupHandler;
use OCA\Learniq\Listener\EngagementSignalHandler;
use OCA\Learniq\Listener\EnrolmentProgressRollupHandler;
use OCA\Learniq\Listener\LearnerEngagementRollupHandler;
use OCA\Learniq\Listener\LessonProgressHandler;
use OCA\Learniq\Listener\SessionConflictListener;
use OCA\Learniq\Listener\ShillinqContributionSettledListener;
use OCA\Learniq\Listener\BookingInvoiceSettledListener;
use OCA\Learniq\Listener\SubjectChoiceValidator;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Subscribes the boot-phase object listeners that declare their register/schema interest.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) This class exists to name
 * every boot-phase listener in one place, the same reason
 * CollaborationListenerRegistrar carries this suppression. Each listener is
 * one more class by construction; splitting the registrar to dodge the metric
 * would move the same coupling around without reducing it.
 */
class BootListenerRegistrar {

	/**
	 * Filtered object listeners registered at boot: event, listener, registers, schemas.
	 */
	private const BOOT_LISTENERS = [
		// ADR-031 legitimate exception: xAPI completion → Enrolment lifecycle transition.
		// Listens for OR's ObjectCreatedEvent (fires when any OR object is saved); the
		// handler filters to XapiStatement schema objects in the learniq register.
		// All other Enrolment behaviour is declarative in learniq_register.json.
		//
		// The register/schema pair the handler's own guard tests is declared up
		// front so an unrelated object write never constructs it.
		[ObjectCreatedEvent::class, XapiCompletionHandler::class, ['learniq'], ['xapi-statement']],
		// ADR-031 legitimate exception (competency-framework):
		// WerkprocesAssessment creation -> server-side competencyId resolution
		// bridge. Only the ObjectCreatedEvent half of
		// CompetencyAttainmentRollupHandler is narrowed: handleObjectCreated()
		// guards on register `learniq` + schema `werkproces-assessment`. Its
		// ObjectTransitionedEvent half stays a plain registration in register().
		[ObjectCreatedEvent::class, CompetencyAttainmentRollupHandler::class, ['learniq'], ['werkproces-assessment']],
		// ADR-031 legitimate exception (learning-progress-and-analytics): xAPI
		// completion statement -> per-lesson LessonCompletion upsert bridge.
		// Listens for the SAME ObjectCreatedEvent<XapiStatement> XapiCompletionHandler
		// already consumes — a sibling listener, NOT an edit to that class. No
		// mandatoryTraining or last-lesson gate: every resolvable completed/passed
		// statement produces or updates a LessonCompletion row.
		[ObjectCreatedEvent::class, LessonProgressHandler::class, ['learniq'], ['xapi-statement']],
		// ADR-031 legitimate exception (learning-progress-and-analytics):
		// LessonCompletion creation -> Enrolment.progressPercent recompute bridge.
		// Listens for ObjectCreatedEvent<LessonCompletion>; the DSL has no division
		// operator (verified), mirrors FinalGrade/GradeRollupHandler's shape.
		[ObjectCreatedEvent::class, EnrolmentProgressRollupHandler::class, ['learniq'], ['lesson-completion']],
		// Updates too (learniq#945): a re-completion within the same enrolment
		// or a changed score updates the existing row, and progress must follow.
		[ObjectUpdatedEvent::class, EnrolmentProgressRollupHandler::class, ['learniq'], ['lesson-completion']],
		// ADR-031 legitimate exception (capability-rows-say-what-they-do): a
		// minor's own SubjectChoice stays `submitted` until a linked guardian
		// consents; the update that records that consent is when the choice
		// is checked against the plan's elective rules.
		[ObjectUpdatedEvent::class, SubjectChoiceValidator::class, ['learniq'], ['subject-choice']],
	];

	/**
	 * Filtered object listeners of the learning-analytics bridges: event, listener, registers, schemas.
	 */
	private const ANALYTICS_LISTENERS = [
		// ADR-031 legitimate exception (learning-progress-and-analytics): xAPI
		// statement -> EngagementScore recompute + EngagementRiskThreshold check ->
		// EngagementRiskFlag creation bridge. Listens for the SAME
		// ObjectCreatedEvent<XapiStatement> LessonProgressHandler independently
		// reacts to. Mirrors BsaProgressFlagHandler's combined evaluate-then-flag
		// shape. Rule-based only — no AI/ML inference; never auto-acts against the
		// learner.
		[ObjectCreatedEvent::class, EngagementSignalHandler::class, ['learniq'], ['xapi-statement']],
		// ADR-031 legitimate exception (assessment-item-pools-and-analysis):
		// AssessmentResult creation -> server-side item-pool draw + shuffle
		// resolution bridge. Listens for OR's ObjectCreatedEvent, filtered to
		// schema `assessment-result`. Resolves and persists drawnItemRefs —
		// never trusts a client-supplied value, mirroring the trust boundary
		// AssessmentScoringHandler already enforces for autoScore. Populated
		// for EVERY attempt (fixed or random-draw) so exam-board review/
		// appeal always has a faithful reconstruction of what the learner saw.
		[ObjectCreatedEvent::class, AssessmentDrawResolver::class, ['learniq'], ['assessment-result']],
		// ADR-031 legitimate exception (engagement-gamification): PointAward
		// creation -> LearnerEngagement totals/level/streak recompute bridge,
		// plus the streak-milestone bonus-award check (recursion-guarded on
		// sourceKind). Mirrors GradeRollupHandler's FinalGrade roll-up shape;
		// NOT a TimedJob (ADR-022) and NOT a declarative sum aggregation (no
		// sum metric is precedented anywhere in this register).
		[ObjectCreatedEvent::class, LearnerEngagementRollupHandler::class, ['learniq'], ['point-award']],
		// ADR-031 legitimate exception (timetabling-and-substitution): Session
		// create/update -> TimetableConflictDetector pairwise overlap scan
		// dispatcher. Registered against BOTH ObjectCreatedEvent and
		// ObjectUpdatedEvent (the latter is a real OpenRegister event class
		// with no prior learniq listener precedent, needed here since a
		// Session's roomId/startsAt/endsAt can be edited via the generic OR
		// object-update endpoint without any lifecycle transition). The
		// actual scan algorithm lives in TimetableConflictDetector, not here
		// — it only ever creates TimetableConflict rows, never edits a
		// Session.
		[ObjectCreatedEvent::class, SessionConflictListener::class, ['learniq'], ['session']],
		[ObjectUpdatedEvent::class, SessionConflictListener::class, ['learniq'], ['session']],
	];

	/**
	 * Post-write cascades that react to one learniq schema only. They were
	 * plain register() listeners, so every object write instance-wide built
	 * each of them only for its schema guard to return. Narrowed here they
	 * are built for their own schema alone. Post-write (`*ed`) events only:
	 * the shared proxy does not consult isPropagationStopped(), which no
	 * post-write listener uses. The schema listed is exactly the one the
	 * listener's own guard tests, so nothing it handled before is skipped.
	 *
	 * @var list<array{0: class-string, 1: class-string, 2: list<string>, 3: list<string>}>
	 */
	private const POST_WRITE_LISTENERS = [
		// HR-fed profiles (compliance-assign-from-hr-roles): a created profile
		// or a change of department, roles or job title re-runs the
		// mandatory-training assignment for that one person.
		[ObjectCreatedEvent::class, ProfileScopeChangeHandler::class, ['learniq'], ['learner-profile']],
		[ObjectUpdatedEvent::class, ProfileScopeChangeHandler::class, ['learniq'], ['learner-profile']],
		// A pupil's group line in the guardian's menu follows the enrolment
		// (school-portals-use-the-new-blocks).
		[ObjectCreatedEvent::class, LearnerGroupLabelCascade::class, ['learniq'], ['enrolment']],
		[ObjectUpdatedEvent::class, LearnerGroupLabelCascade::class, ['learniq'], ['enrolment']],
		// A placement's approved hours stay equal to the sum of its weeks,
		// because the trainer's progress card reads one row and a total that
		// lived only in a query could never reach it (internship-hours).
		[ObjectCreatedEvent::class, HourWeekTotalRollup::class, ['learniq'], ['bpv-hour-week']],
		[ObjectUpdatedEvent::class, HourWeekTotalRollup::class, ['learniq'], ['bpv-hour-week']],
		// The placement is saved again when one of its visits changes, so its
		// phase follows (bpv-coach-today-and-placement-board T1).
		[ObjectCreatedEvent::class, BpvVisitPhaseRollup::class, ['learniq'], ['bpv-visit']],
		[ObjectUpdatedEvent::class, BpvVisitPhaseRollup::class, ['learniq'], ['bpv-visit']],
	];

	/**
	 * More post-write cascades, each narrowed to exactly the schemas its own
	 * guard tests (a `WATCHED`/`MOVES` map's keys, or its one schema
	 * literal). Same reasoning and same restriction to `*ed` events as
	 * POST_WRITE_LISTENERS.
	 *
	 * @var list<array{0: class-string, 1: class-string, 2: list<string>, 3: list<string>}>
	 */
	private const CASCADE_LISTENERS = [
		// A course day's status follows its bookings, enrolments, sessions,
		// minimum and decision, deferred (training-provider-course-days).
		[ObjectCreatedEvent::class, CourseDayStatusCascade::class, ['learniq'], ['enrolment', 'course-booking', 'session', 'cohort']],
		[ObjectUpdatedEvent::class, CourseDayStatusCascade::class, ['learniq'], ['enrolment', 'course-booking', 'session', 'cohort']],
		// A company booking follows its participants' enrolments, birth dates
		// and names, deferred (employer-portal-audience).
		[ObjectCreatedEvent::class, EmployerBookingCascade::class, ['learniq'], ['enrolment', 'learner-profile', 'course-booking']],
		[ObjectUpdatedEvent::class, EmployerBookingCascade::class, ['learniq'], ['enrolment', 'learner-profile', 'course-booking']],
		// The learner's own export or share moves on as soon as it is created.
		[ObjectCreatedEvent::class, LearningRecordCreatedTransition::class, ['learniq'], ['learning-record-export', 'learning-record-share']],
		// A renamed cohort's copies follow.
		[ObjectUpdatedEvent::class, CohortNameCascade::class, ['learniq'], ['cohort']],
		// A new sitting re-derives the exam progress line (its transition half
		// stays in GradingListenerRegistrar).
		[ObjectCreatedEvent::class, ExamProgressCascade::class, ['learniq'], ['exam-sitting']],
		// The voorlopig school advice goes to ROD once it is due (gate 61).
		[ObjectCreatedEvent::class, SchoolAdviesVoorlopigRodHandler::class, ['learniq'], ['school-advies']],
		[ObjectUpdatedEvent::class, SchoolAdviesVoorlopigRodHandler::class, ['learniq'], ['school-advies']],
		// A hand-placed slot for a waitlisted signup schedules the signup once
		// every requested teacher has a slot.
		[ObjectCreatedEvent::class, ConferenceWaitlistPlacement::class, ['learniq'], ['conference-slot']],
		// One invitation row per invited child: a round or a child's time
		// moves, the round's rows follow.
		[ObjectCreatedEvent::class, ConferenceInvitationSync::class, ['learniq'], ['conference-round', 'conference-slot']],
		[ObjectUpdatedEvent::class, ConferenceInvitationSync::class, ['learniq'], ['conference-round', 'conference-slot']],
		// A round that starts or stops letting pupils book: its times follow.
		[ObjectUpdatedEvent::class, ConferenceSlotPupilMayBookCascade::class, ['learniq'], ['conference-round']],
	];

	/**
	 * The schemas TrainerStepTaskSync::route() handles.
	 *
	 * @var list<string>
	 */
	private const TRAINER_STEP_SCHEMAS = ['bpv-placement', 'werkproces-assessment', 'praktijkovereenkomst', 'pok-signature', 'praktijkopleider'];

	/**
	 * The post-write halves of listeners whose other half (a transition)
	 * stays a plain registration, plus two session notices. Each is narrowed
	 * to exactly the schemas its own guard accepts, as in CASCADE_LISTENERS.
	 *
	 * @var list<array{0: class-string, 1: class-string, 2: list<string>, 3: list<string>}>
	 */
	private const ROUTED_LISTENERS = [
		// A trainer's step tasks follow the placement, assessment, agreement,
		// signature or trainer they are read from (site-workplace-trainer-portal-design T5).
		[ObjectCreatedEvent::class, TrainerStepTaskSync::class, ['learniq'], self::TRAINER_STEP_SCHEMAS],
		[ObjectUpdatedEvent::class, TrainerStepTaskSync::class, ['learniq'], self::TRAINER_STEP_SCHEMAS],
		// Non-commercial material in a paid course is withheld, and follows
		// the course, its fee items and its material.
		[ObjectCreatedEvent::class, NonCommercialWithholdingCascade::class, ['learniq'], ['course', 'fee-item', 'material']],
		[ObjectUpdatedEvent::class, NonCommercialWithholdingCascade::class, ['learniq'], ['course', 'fee-item', 'material']],
		[ObjectDeletedEvent::class, NonCommercialWithholdingCascade::class, ['learniq'], ['course', 'fee-item', 'material']],
		// A placement's qualification label follows the placement.
		[ObjectCreatedEvent::class, PlacementQualificationCascade::class, ['learniq'], ['bpv-placement']],
		[ObjectUpdatedEvent::class, PlacementQualificationCascade::class, ['learniq'], ['bpv-placement']],
		// A session moved outside a change batch notifies its learners and parents.
		[ObjectUpdatedEvent::class, SessionMoveNoticeHandler::class, ['learniq'], ['session']],
		// A group's changes of one day as one message (the transition half stays plain).
		[ObjectUpdatedEvent::class, TimetableDayNoticeHandler::class, ['learniq'], ['session']],
		// An offer's copies and lesson rows follow the offer and its sign-ups
		// (the pre-write half stays plain: it stops on a stopped event).
		[ObjectCreatedEvent::class, ElectiveOfferCopiesStamp::class, ['learniq'], ['elective-offer', 'elective-sign-up']],
		[ObjectUpdatedEvent::class, ElectiveOfferCopiesStamp::class, ['learniq'], ['elective-offer', 'elective-sign-up']],
		// A booked time acknowledged, declined or cancelled: the booking follows
		// (the pre-write half stays plain).
		[ObjectUpdatedEvent::class, ConferenceSlotBookingSync::class, ['learniq'], ['conference-slot']],
	];

	/**
	 * Every table-driven filtered subscription: event, listener, registers, schemas.
	 *
	 * The boot listeners first, then the learning-analytics bridges, then the
	 * post-write cascades, in table order.
	 *
	 * @return list<array{0: class-string, 1: class-string, 2: list<string>, 3: list<string>}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
	 */
	public static function filteredTable(): array {
		return [
			...self::BOOT_LISTENERS,
			...self::ANALYTICS_LISTENERS,
			...self::POST_WRITE_LISTENERS,
			...self::CASCADE_LISTENERS,
			...self::ROUTED_LISTENERS,
		];
	}//end filteredTable()

	/**
	 * Subscribe every boot-phase filtered object listener.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param string $appId The Learniq app id (log context only).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
	 */
	public function register(IEventDispatcher $dispatcher, string $appId): void {
		foreach (self::filteredTable() as [$event, $listener, $registers, $schemas]) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				subscription: ['appId' => $appId, 'event' => $event, 'listener' => $listener, 'registers' => $registers, 'schemas' => $schemas]
			);
		}

		$this->registerPaymentListeners(dispatcher: $dispatcher, appId: $appId);
		$this->registerAttendanceListeners(dispatcher: $dispatcher, appId: $appId);

	}//end register()

	/**
	 * Subscribe the listener that turns shillinq's settled contributions into Entitlement grants.
	 *
	 * ADR-031 legitimate exception (payments-to-shillinq-migration, D19;
	 * shillinq contract extracurricular-fee-to-shillinq v1): the first time
	 * shillinq stamps `settledAt` on a PaymentRequest whose `subject.app` is
	 * learniq, the learner's pending Entitlement for that FeeItem is granted.
	 * Shillinq saves the request, hence ObjectUpdatedEvent, and only shillinq's
	 * PaymentRequest writes construct the listener. No shillinq class is
	 * referenced: without shillinq nothing ever matches.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param string $appId The Learniq app id (log context only).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payments/spec.md#requirement-a-settled-shillinq-contribution-grants-the-learners-entitlement
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
	 */
	private function registerPaymentListeners(IEventDispatcher $dispatcher, string $appId): void {
		// A settled fee grants the entitlement; a settled booking invoice marks the booking paid (academy-invoices-on-the-portal T3).
		foreach ([ShillinqContributionSettledListener::class, BookingInvoiceSettledListener::class] as $listener) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				subscription: [
					'appId' => $appId,
					'event' => ObjectUpdatedEvent::class,
					'listener' => $listener,
					'registers' => ['shillinq'],
					'schemas' => ['PaymentRequest'],
				]
			);
		}
	}//end registerPaymentListeners()

	/**
	 * Subscribe the listener that keeps AttendanceSummary current.
	 *
	 * ADR-031 legitimate exception (attendance-summary-per-school-year): every
	 * AttendanceRecord create, update and delete defers a recount of that
	 * learner's school year to AttendanceSummaryRecomputeJob.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param string $appId The Learniq app id (log context only).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-the-summary-follows-every-attendance-write
	 */
	private function registerAttendanceListeners(IEventDispatcher $dispatcher, string $appId): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				subscription: [
					'appId' => $appId,
					'event' => $event,
					'listener' => AttendanceSummaryListener::class,
					'registers' => ['learniq'],
					'schemas' => ['attendance-record'],
				]
			);
		}
	}//end registerAttendanceListeners()

	/**
	 * Register an object-lifecycle listener that declares its interest up front.
	 *
	 * OpenRegister's `ObjectEventSubscription` records the register/schema slugs
	 * a listener reacts to and routes dispatches through a single shared proxy,
	 * so an uninterested listener is neither constructed nor invoked. Every
	 * listener wired through here already re-derives the same answer inside its
	 * own `handle()` (`getRegister()`/`getSchema()` guard); declaring it at
	 * registration time moves that decision ahead of construction instead of
	 * after it. When OpenRegister is absent — learniq carries no hard dependency
	 * on it — this degrades to the plain global registration it replaced, which
	 * is exactly the behaviour every listener had before.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param array{appId: string, event: string, listener: string, registers: array<int,string>, schemas: array<int,string>} $subscription The
	 *     Learniq app id (log context only), the OpenRegister event class name, the listener class name, and the register and schema
	 *     slugs the listener reacts to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#requirement-coverage-is-recomputed-on-save-for-the-touched-frameworks-only-never-by-a-timedjob
	 */
	public function registerFilteredObjectListener(IEventDispatcher $dispatcher, array $subscription): void {
		$event = $subscription['event'];
		$listener = $subscription['listener'];
		$subscriber = $this->subscriptionClass();
		if (class_exists($subscriber) === true) {
			$subscriber::subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: $listener,
				registers: $subscription['registers'],
				schemas: $subscription['schemas']
			);
			return;
		}

		// Loud on purpose. This fallback is correct but UNFILTERED, and while it
		// was silent it was indistinguishable from a working narrowing.
		// Raised, not looked up: a container lookup during boot can recurse
		// outside a booted Nextcloud (openregister #3523), and Nextcloud's
		// error handler writes a user warning to its log.
		trigger_error(
			'[' . $subscription['appId'] . '] OpenRegister ObjectEventSubscription unavailable: ' . $listener
			. ' fell back to an UNFILTERED registration for ' . $event
			. ' and will be invoked on every object write instance-wide.',
			E_USER_WARNING
		);

		$dispatcher->addServiceListener($event, $listener);

	}//end registerFilteredObjectListener()

	/**
	 * The OpenRegister class that records the register/schema interest of a listener.
	 *
	 * A method so a test can name a class that does not exist: a real server has
	 * always loaded the true one, so its absence cannot be arranged there.
	 *
	 * @return string The class name, leading backslash included.
	 *
	 * @spec openspec/specs/competency/spec.md#requirement-coverage-is-recomputed-on-save-for-the-touched-frameworks-only-never-by-a-timedjob
	 */
	protected function subscriptionClass(): string {
		return '\\OCA\\OpenRegister\\Event\\ObjectEventSubscription';
	}//end subscriptionClass()
}//end class
