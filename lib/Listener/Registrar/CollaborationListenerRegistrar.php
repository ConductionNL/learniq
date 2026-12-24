<?php

/**
 * Learniq Collaboration Listener Registrar
 *
 * One of the domain-scoped registrars `Application::register()` delegates its
 * event-listener wiring to, so no single class has to name every listener in
 * the app. This one wires the reporting, conference, Talk-classroom, peer-review
 * and course-evaluation bridges — the listeners that assemble something for
 * people to read, or that react to what people submitted.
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

use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\Learniq\Lifecycle\PortfolioShareGrantHandler;
use OCA\Learniq\Listener\CohortGroupProvisioningHandler;
use OCA\Learniq\Listener\CohortTalkMembershipHandler;
use OCA\Learniq\Listener\CohortTalkRoomProvisioner;
use OCA\Learniq\Listener\ConferenceScheduleGenerator;
use OCA\Learniq\Listener\CourseEvaluationResponseSubmittedHandler;
use OCA\Learniq\Listener\CourseQualityScoreRollupHandler;
use OCA\Learniq\Listener\EvaluationInvitationProvisioningHandler;
use OCA\Learniq\Listener\PeerFeedbackAggregator;
use OCA\Learniq\Listener\PointAwardTriggerHandler;
use OCA\Learniq\Listener\ReportCardComposer;
use OCA\Learniq\Listener\ReportCardPublishHandler;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Wires the reporting, conference, collaboration and course-evaluation bridges.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) This class exists precisely
 * to aggregate every listener registration in its domain "so no single class
 * has to name every listener in the app" (see the class docblock above) —
 * high coupling is the whole point, not an accident. Splitting it further
 * into ever-smaller registrars to dodge this metric would just move the same
 * total coupling around without reducing it anywhere.
 */
class CollaborationListenerRegistrar {
	use RegistersEventListeners;

	/**
	 * Every transition handler below returns early unless the transitioned
	 * object is in register `learniq`, so each is narrowed to it: a transition
	 * in another app's register no longer constructs them (learniq#3608).
	 */
	private const LEARNIQ = ['learniq'];

	/**
	 * Register every reporting/collaboration/evaluation listener.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerReportingListeners(context: $context);
		$this->registerEvaluationListeners(context: $context);

		// Direct conference booking has its own registrar (direct-conference-booking).
		(new ConferenceListenerRegistrar())->register(context: $context);

	}//end register()

	/**
	 * Register the conference, report-card, Talk-sync and peer-review listeners.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
	 */
	private function registerReportingListeners(IRegistrationContext $context): void {
		// ADR-031 legitimate exception: ConferenceRound `generate`/`regenerate` →
		// ConferenceSlot generation bridge. Runs the greedy, submission-order,
		// earliest-fit conflict-free slot-assignment algorithm (design.md) over
		// submitted/locked TeacherAvailability and submitted/waitlisted
		// ConferenceSignup rows for the round, writing ConferenceSlot objects.
		// Not expressible as a schema declaration — a genuine allocation algorithm.
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, ConferenceScheduleGenerator::class, self::LEARNIQ]]);

		// ADR-031 legitimate exception: ReportPeriod `compose` transition →
		// ReportCard composition bridge (report-card-composer), mirroring
		// DataExchangeRunHandler::composeLeerplichtDossier()/
		// composeSwvDossier()'s "assemble from multiple linked objects" shape
		// — NOT the DataExchangeJob queue those methods live in. Also handles
		// ReportCard's own `recompose` self-loop (single-learner re-run).
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, ReportCardComposer::class, self::LEARNIQ]]);

		// ADR-031 legitimate exception: ReportCard `publishToParents` →
		// ReportCardParentNotification fan-out bridge, mirroring
		// GradeRollupHandler::fanOutParentNotifications()'s reasoning and
		// shape exactly (OR's declarative notifications address a single
		// field, not LearnerProfile.parentIds[]).
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, ReportCardPublishHandler::class, self::LEARNIQ]]);

		// ADR-031 legitimate exception (talk-classroom-spaces): Enrolment
		// activate/withdraw -> Cohort Talk conversation participant sync
		// bridge. Cohort and Session both declare linkedTypes: ["talk"],
		// consuming OpenRegister's existing TalkLinkService/TalkLinksController
		// unchanged; the one genuinely new piece is keeping a Cohort's
		// enrolled learners in sync with its linked conversation's
		// participant list, an external-API bridge with a cross-object
		// lookup (Enrolment.cohortId -> linked Talk rooms) not expressible
		// as a schema declaration. Fails soft (no-op, logged) when Talk is
		// unavailable or the Cohort has no room linked yet.
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, CohortTalkMembershipHandler::class, self::LEARNIQ]]);

		// ADR-031 legitimate exception (cohort-room-and-feedback-summary-for-the-learner):
		// a Cohort that becomes active with no Talk conversation linked gets
		// its own one, named after the cohort and linked through
		// OpenRegister's TalkLinkService, with its active learners added.
		// Fails soft (no-op, logged) when Talk is unavailable or a room is
		// already linked; a coordinator can still link one by hand.
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, CohortTalkRoomProvisioner::class, self::LEARNIQ]]);

		// ADR-031 legitimate exception (cohort-group-provisioning): Cohort
		// `activate` -> real Nextcloud group provisioning bridge
		// (OCP\IGroupManager), writing the provisioned group id back onto
		// Cohort.ncGroupId (previously a field nothing populated —
		// CohortMembershipGuard's own docblock deferred this to "a separate
		// event listener"), plus the Enrolment activate/withdraw membership
		// sync that keeps that group in step afterwards. Mirrors
		// CohortTalkMembershipHandler's shape exactly, for NC groups instead
		// of Talk conversations.
		$this->registerEventListeners(
			context: $context,
			listeners: [[ObjectTransitionedEvent::class, CohortGroupProvisioningHandler::class, self::LEARNIQ]]
		);

		// ADR-031 legitimate exception (peer-and-self-assessment): PeerReview
		// `released` -> PeerFeedbackSummary recompute bridge (reviewCount,
		// averageScore, and the anonymity-projected feedbackItems[].reviewerId).
		// Mirrors GradeRollupHandler's "recompute on publish" shape — this
		// register's x-openregister-aggregations vocabulary is count/count_distinct
		// only and cannot conditionally redact a field per matching row.
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, PeerFeedbackAggregator::class, self::LEARNIQ]]);

	}//end registerReportingListeners()

	/**
	 * Register the portfolio-share, gamification and course-evaluation listeners.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-1
	 */
	private function registerEvaluationListeners(IRegistrationContext $context): void {
		// ADR-031 legitimate exception (eportfolio): PortfolioShare `grant` transition
		// (draft -> active) -> native NC Files read-only share creation for
		// sharedWithKind=teacher, via OCP\Share\IManager. The same class is ALSO
		// referenced as the transition's `requires:` guard in learniq_register.json
		// (self-grant block) — this registration only wires its IEventListener half;
		// praktijkopleider/external-assessor visibility is served declaratively by
		// PortalContributionProvider, not by this listener.
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, PortfolioShareGrantHandler::class, self::LEARNIQ]]);

		// ADR-031 legitimate exception (engagement-gamification): Enrolment
		// `completed` / Submission `submitted` (isLate:false) / GradeEntry
		// `published` (GradeFormulaEvaluator passed:true) -> idempotency-keyed
		// PointAward creation bridge. Mirrors GradeRollupHandler/
		// BsaProgressFlagHandler's event-to-object-write shape exactly; no
		// invented event sources (see design.md "Event -> points mechanics").
		$this->registerEventListeners(context: $context, listeners: [[ObjectTransitionedEvent::class, PointAwardTriggerHandler::class, self::LEARNIQ]]);

		// ADR-031 legitimate exception (course-evaluation): EvaluationCampaign
		// `open` transition -> one EvaluationInvitation per learner in scope
		// (resolved from courseIds/cohortIds via the referenced
		// Cohort.learnerIds) provisioning bridge. Idempotency-keyed so a
		// duplicate/replayed open event does not create duplicate invitations.
		$this->registerEventListeners(
			context: $context,
			listeners: [[ObjectTransitionedEvent::class, EvaluationInvitationProvisioningHandler::class, self::LEARNIQ]]
		);

		// ADR-031 legitimate exception (course-evaluation): CourseEvaluationResponse
		// `submit` transition -> the caller's own EvaluationInvitation flip
		// (hasResponded:true, respondedAt:now). Re-resolves the SAME
		// session-caller identity CourseEvaluationEligibilityGuard used —
		// the response itself carries no identity field to read from — and
		// never writes a field referencing the response back onto the
		// invitation (design.md Decision 2's anonymity mechanism, second half).
		$this->registerEventListeners(
			context: $context,
			listeners: [[ObjectTransitionedEvent::class, CourseEvaluationResponseSubmittedHandler::class, self::LEARNIQ]]
		);

		// ADR-031 legitimate exception (course-evaluation): CourseEvaluationResponse
		// `submit` transition -> CourseQualityScore find-or-create + recompute
		// bridge, mirroring GradeRollupHandler/FinalGrade's shape exactly.
		// Averaging (CourseQualityScoreEvaluator) is beyond this register's
		// proven declarative count/count_distinct aggregation metrics; NOT a
		// TimedJob (ADR-022).
		$this->registerEventListeners(
			context: $context,
			listeners: [[ObjectTransitionedEvent::class, CourseQualityScoreRollupHandler::class, self::LEARNIQ]]
		);

	}//end registerEvaluationListeners()
}//end class
