<?php

/**
 * Learniq Integrity Listener Registrar
 *
 * One of the domain-scoped registrars `Application::register()` delegates its
 * event-listener wiring to. This one wires the pre-write vetoes that keep
 * evidence objects immutable where a schema flag cannot: today the
 * AssessmentResult integrity rules that replace `appendOnly` (learniq#948).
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
 * @spec openspec/specs/assessment/spec.md#requirement-a-teacher-scores-open-answers-question-by-question-and-a-finished-attempt-stays-immutable
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener\Registrar;

use OCA\Learniq\Listener\PlacementQualificationCascade;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Wires the evidence-integrity vetoes.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) This class exists to name
 * every integrity listener in one place, the same reason BootListenerRegistrar
 * carries this suppression. Each listener is one more class by construction;
 * splitting the registrar to dodge the metric would move the same coupling
 * around without reducing it.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-a-teacher-scores-open-answers-question-by-question-and-a-finished-attempt-stays-immutable
 */
class IntegrityListenerRegistrar {
	/**
	 * Register every integrity listener.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#requirement-a-teacher-scores-open-answers-question-by-question-and-a-finished-attempt-stays-immutable
	 */
	public function register(IRegistrationContext $context): void {
		// The evidence freezes (a submitted AssessmentResult, a verified
		// LvsResult) live in their own registrar.
		(new EvidenceFreezeListenerRegistrar())->register(context: $context);

		$this->registerOwnerStamps(context: $context);

		// PortfolioEntry ownership (learniq#981): every learner may create an
		// entry, so a non-staff caller may only write one in their own name
		// into their own portfolio.

		// Lesson notes (timetabling-lesson-note): only a lesson's own teachers,
		// its substitute and team leads write a note on it. A rule across
		// rows (cohort teachers, substitute), so a pre-write veto.

		// HR-fed profiles (compliance-assign-from-hr-roles): the HR system
		// owns department, roles, manager and job title on a profile with
		// hrSource, so a manual change is vetoed before the write; and a
		// created profile or a change of department, roles or job title
		// re-runs the mandatory-training assignment for that one person.
		// The re-assignment after a profile write is ProfileScopeChangeHandler,
		// a filtered boot listener (BootListenerRegistrar).

		// Competency alignments (goal-alignment-depth): keeps competencyIds
		// derived from competencyAlignments on Lesson, Course, Assignment and
		// Assessment, and refuses a depth the goal's framework does not know.
		// A pre-write veto that also writes, so registered directly.

		// GradeEntry learnerRef (gradeentry-learnerref-stamp): the server
		// derives the portal subject from learnerId on every write, whoever
		// creates the grade. A stamp, not a veto: it never stops the write.

		// LvsResult learnerRef (lvs-result-learner-ref): a Cito, IEP, Boom or
		// Dia result names its pupil by LearnerProfile, derived by the server
		// from learnerId on every write, imported or entered by hand. A stamp,
		// not a veto: it never stops the write.

		// Submission learnerRefs (learner-lookup-and-learnerrefs-fixes): the
		// portal's student submissions collection scopes on learnerRefs, so the
		// server derives it from learnerIds on every write. A stamp, not a veto.

		$this->registerHomeworkScope(context: $context);
		$this->registerReadableCopies(context: $context);

		// Submission resubmission date (submission-resubmission-action): the
		// date moves the hand-in deadline, so only staff may write it. Drops
		// or restores the value; never stops the write.
	}//end register()

	/**
	 * Register the owner stamps: the listeners that fill, on the server, who a
	 * portal write belongs to, and refuse any write that still lacks it.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#requirement-the-server-stamps-who-an-excuse-request-is-about-and-who-filed-it
	 */
	private function registerOwnerStamps(IRegistrationContext $context): void {
		// Submission owner (assignment-portal-wiring): a portal hand-in gets
		// its learners and tenant from the pupil's profile, every other write
		// gets learnerRef from learnerIds[0], and no write may end without
		// learners or tenant. Create and update, so a client never keeps a
		// learnerRef of its own.

		// ReportCard grade lines (portal-parent-report-card-grades): the
		// period name and one readable line per subject, derived from
		// subjectGrades on every write, so the parent portal can show them.

		// ExcuseRequest owner (settings-and-excuse-authorization): a portal
		// absence report gets its pupil, submitter, level and tenant from the
		// profile, a guardian's only for a child that lists them, every other
		// write gets learnerRef from learnerId, and no write may end without
		// the pupil, a submitter or the tenant.

		// An open illness ended with reportRecovered (absence-reports-seen-
		// and-ended T4): the last day may not be before the first day.

		// LeaveRequest school days (leave-requests-decided-by-the-school T2):
		// the server counts the school days of the range, which decide who may
		// decide, and stamps the date the school answers by on a new request.
		// A guardian asks leave for her own child only, checked again on the
		// server after portaliq's cross-reference check; the pupil's group
		// teachers are stamped so they read it.

		// ConferenceSignup from the parent portal (portal-parent-conference-
		// booking): the child must list the guardian and the round must be
		// open to the child; learnerId, guardianId, tenant and `submitted` are
		// stamped so the scheduling generator considers the signup.

		// CheckInWindow (attendance-self-check-in): the teacher who opens it,
		// the lesson's tenant and the default times.

		// SubjectChoice: who gave the guardian consent.

		// LearningRecordExport and LearningRecordShare: the learner, their
		// profile and tenant, and the requester or sharer come from the
		// session; once created, the export is generated and the share granted.
		// The learner's own export or share moving on is
		// LearningRecordCreatedTransition, a filtered boot listener.
	}//end registerOwnerStamps()

	/**
	 * Assignment learnerRefs (portal-parent-child-record): the guardian portal
	 * scopes homework on the pupils of the assignment's group, so the server
	 * derives them from the group's enrolments on every write.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerHomeworkScope(IRegistrationContext $context): void {
	}//end registerHomeworkScope()

	/**
	 * Readable copies (site-guardian-portal-design, site-external-assessor-portal-design):
	 * the portal shows a course name on a grade, a group name on an enrolment
	 * and a portfolio title and learner name on a share, so the server writes
	 * them on every save and re-stamps the enrolments when a group is renamed.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerReadableCopies(IRegistrationContext $context): void {
		// A renamed cohort's copies follow through CohortNameCascade, a
		// filtered boot listener.
		$this->registerWithholdingCascade(context: $context);

		$this->registerEmployerListeners(context: $context);
		// A course day's status follows its bookings, enrolments, sessions,
		// minimum and decision through CourseDayStatusCascade, a filtered boot
		// listener (training-provider-course-days).

		// Who entered a week of hours, when, for which student and for which
		// school, all from the placement the week names: the pupil's form may
		// send none of it (internship-hours).
		// The student a werkproces assessment is about, copied from its
		// placement on every write, so the student's own read rule can match
		// it (learning-record-own-rows). A stamp, not a veto.
		// A placement's phase follows its facts, so the board card moves by
		// itself: stamped on every save of the placement (the re-save when one
		// of its visits changes is BpvVisitPhaseRollup, a filtered boot
		// listener) (bpv-coach-today-and-placement-board T1).
		// "Datum voorstellen": a moment the coach proposes puts the visit in
		// proposed, waiting for the praktijkopleider (T3).
	}//end registerReadableCopies()

	/**
	 * NC material follows its course: withheld from learners while the course
	 * is paid or corporate (open-learning-material). A Material added from an
	 * open source keeps its source, makers and licence through every edit. A
	 * student's profile keeps the qualification line of her running placement
	 * for the pupil page's header (learner-list-and-page-follow-the-boards T3).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerWithholdingCascade(IRegistrationContext $context): void {
		// NonCommercialWithholdingCascade is a filtered boot listener, built
		// for course, fee-item and material writes only.

		// Its created and updated halves are filtered boot listeners, built
		// for placement writes only.
		$context->registerEventListener(event: ObjectTransitionedEvent::class, listener: PlacementQualificationCascade::class);
	}//end registerWithholdingCascade()

	/**
	 * The employer portal's listeners: a company booking follows its
	 * participants' enrolments, birth dates and names, deferred
	 * (employer-portal-audience); a course notice gets its sender line,
	 * enrolment line and link on every save
	 * (notices-name-their-sender-and-link-their-action T3).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
	 */
	private function registerEmployerListeners(IRegistrationContext $context): void {
		// The booking cascade is EmployerBookingCascade, a filtered boot
		// listener built only for the schemas it watches.
	}//end registerEmployerListeners()
}//end class
