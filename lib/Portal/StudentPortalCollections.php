<?php

/**
 * Learniq StudentPortalCollections
 *
 * The read collections of the `student` audience (the learner herself), moved
 * out of PortalContributionProvider so that class stays readable and under
 * phpmd's class length: her grades, final grades and attendance, her
 * enrolments and submissions, her BPV placement and hour weeks (through
 * StudentPortalPages), her absence reports and inbox, and her tests as a timed
 * task. Every entry is scoped by the scalar `learnerRef` == her own
 * LearnerProfile UUID and field-projected to hide staff-only columns. The
 * declarations are unchanged by the move.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * Declares the student audience's read collections.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class StudentPortalCollections {

	/**
	 * The OpenRegister register slug every collection below lives in.
	 *
	 * @var string
	 */
	private const REGISTER = 'learniq';

	private const STUDENT_GRADES = [
		'id' => 'studentGrades',
		'register' => self::REGISTER,
		'schema' => 'grade-entry',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'label' => 'My grades',
		'listable' => true,
		'minTrust' => 'low',
		'fields' => [
			'learnerRef',
			'courseId',
			// Readable copies and the weight (site-guardian-portal-design):
			// the subject and test a grade is for, and how often it counts.
			'courseName',
			// The test's name beside the mark on her subject page (vaartveld/Detail).
			'componentLabel',
			'methodName',
			'methodBlock',
			'weight',
			'curriculumPlanId',
			'componentId',
			'value',
			'gradeScaleId',
			'period',
			'gradedAt',
		],
		// Readable headers instead of field keys (portal proof run 1,
		// defect 10): subject, date and grade, as on the board. The
		// test's own name ("Leestoets") is a curriculum-plan component
		// label with no readable copy on the grade yet.
		'columns' => [
			['field' => 'courseName', 'label' => 'Subject'],
			['field' => 'gradedAt', 'label' => 'Date', 'render' => 'date'],
			['field' => 'value', 'label' => 'Grade'],
		],
	];

	private const STUDENT_FINAL_GRADES = [
		'id' => 'studentFinalGrades',
		'register' => self::REGISTER,
		'schema' => 'final-grade',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'label' => 'My final grades',
		'listable' => true,
		'minTrust' => 'low',
		'fields' => [
			'learnerRef',
			'courseId',
			'programmeId',
			'curriculumPlanId',
			'gradeScaleId',
			'value',
			'passed',
			'lastRecomputedAt',
		],
	];

	private const STUDENT_ATTENDANCE = [
		'id' => 'studentAttendance',
		'register' => self::REGISTER,
		'schema' => 'attendance-record',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'label' => 'My attendance',
		'listable' => true,
		'minTrust' => 'low',
		'fields' => [
			'learnerRef',
			'sessionId',
			'cohortId',
			'status',
			// Minutes late, not minutes present (portal proof run 3).
			'lateMinutes',
			'markedAt',
		],
		'columns' => [
			['field' => 'markedAt', 'label' => 'Date', 'render' => 'date'],
			['field' => 'status', 'label' => 'Attendance', 'valueLabels' => PortalValueLabels::ATTENDANCE_STATUS],
			['field' => 'lateMinutes', 'label' => 'Minutes late'],
		],
	];

	/**
	 * Her own school, not listed in the portal menu. Portaliq reads it to
	 * know which school events reach the pupil herself
	 * (`learnerAudience.school`); only `schoolId` is projected.
	 *
	 * Reached as a forward join through her own enrolments: OpenRegister
	 * ignores an `id` filter, so a direct scope on the profile's own id read
	 * nothing live (29 Nov 2026), while the join selects the profile by its
	 * id. Only her own profile qualifies: the enrolments are scoped by her
	 * `learnerRef` claim.
	 */
	private const STUDENT_OWN_SCHOOL = [
		'id' => 'studentOwnSchool',
		'register' => self::REGISTER,
		'schema' => 'learner-profile',
		// Not read in forward join mode; portaliq matches the row's own id.
		'scopeField' => 'id',
		'scopeClaim' => 'learnerRef',
		'via' => [
			'register' => self::REGISTER,
			'schema' => 'enrolment',
			'scopeField' => 'learnerRef',
			'targetField' => 'learnerRef',
		],
		'label' => 'Your school',
		'listable' => false,
		'minTrust' => 'low',
		'fields' => ['schoolId'],
	];

	/**
	 * Where portaliq reads the pupil's own audience: her school from her
	 * profile and her groups from her enrolments, so school and group events
	 * reach her and not only her guardians.
	 */
	public const LEARNER_AUDIENCE = [
		'school' => ['collection' => 'studentOwnSchool', 'field' => 'schoolId'],
		'groups' => ['collection' => 'studentEnrolments', 'field' => 'cohortId'],
	];

	private const STUDENT_ENROLMENTS = [
		'id' => 'studentEnrolments',
		'register' => self::REGISTER,
		'schema' => 'enrolment',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'label' => 'My enrolments',
		'listable' => true,
		'fields' => [
			'learnerRef',
			'courseId',
			'mandatory',
			'dueDate',
			'source',
			'regulationSlug',
			'cohortId',
			'cohortName',
			'courseName',
		],
		// Her "Vakken en profiel" page (vaartveld/MyMenu): her class and
		// programme by name, never the group or course uuid.
		'columns' => [
			['field' => 'cohortName', 'label' => 'Class'],
			['field' => 'courseName', 'label' => 'Programme'],
		],
		// Who she may write to: the teachers of each active group
		// (portal-message-contacts, portaliq site-messages-per-record).
		'contacts' => [
			'provider' => 'ownMessageContacts',
			'composeLabel' => 'A message to your teacher',
			'composeHint' => 'Your teacher usually answers within two school days.',
			// Where the teacher opens the enrolment from portaliq's Conversations page.
			'recordLink' => '/apps/learniq/enrolments/{id}',
		],
		// Her own documents per enrolment (school-documents-on-the-portal T3):
		// reports, statements, agreements with their signing state, certificates.
		'documents' => ['label' => 'Documents', 'provider' => 'studentDocuments'],
	];

	private const STUDENT_SUBMISSIONS = [
		'id' => 'studentSubmissions',
		'register' => self::REGISTER,
		'schema' => 'submission',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'label' => 'My submissions',
		// The line under "Je inleveringen" (vaartveld/HandIn).
		'intro' => 'This school year, newest first',
		'listable' => true,
		// Portal-assignment-hand-in-endpoint: a per-row hand-in on the
		// pupil's drafts (portaliq contribution-pay-screen row actions).
		'rowActions' => ['handIn'],
		'fields' => [
			'learnerRef',
			'assignmentId',
			// What the hand-in is for, the copies ReadableCopies writes (vaartveld/HandIn).
			'assignmentTitle',
			'courseName',
			'attachmentRefs',
			// What she wrote with her work, "Toelichting" (vaartveld/HandIn).
			'learnerNote',
			'submittedAt',
			'feedbackText',
			'lifecycle',
		],
	];

	private const STUDENT_INBOX = [
		'id' => 'studentInbox',
		'kind' => 'inbox',
		'register' => self::REGISTER,
		'schema' => 'grade-notification',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'label' => 'Notifications',
		'listable' => true,
		'fields' => [
			'learnerRef',
			'event',
			'courseId',
			'courseName',
			'visibleFrom',
		],
		// A grade held back by the teacher stays out until its moment (portaliq #1198).
		'visibleFromField' => 'visibleFrom',
		'messageFields' => [
			'subject' => 'courseName',
			'receivedAt' => 'visibleFrom',
		],
	];

	/**
	 * Her own new grades as messages (board vaartveld/Berichten): "Je cijfer
	 * voor de leestoets Engels staat erin", with her mark and her new average
	 * in the text. The server writes both on the grade when it is published
	 * and rolled up (GradeRollupHandler, GradeNotice) and marks it
	 * `pupilNotice`; a grade held back by the teacher stays out until its
	 * `visibleFrom`, as on her grades page.
	 */
	private const STUDENT_GRADE_NOTICES = [
		'id' => 'studentGradeNotices',
		'kind' => 'inbox',
		'register' => self::REGISTER,
		'schema' => 'grade-entry',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'filter' => ['lifecycle' => 'published', 'pupilNotice' => true],
		'label' => 'New grades',
		'listable' => true,
		'minTrust' => 'low',
		'fields' => [
			'learnerRef',
			'courseName',
			'noticeSubject',
			'noticeText',
			'visibleFrom',
			'lifecycle',
		],
		'visibleFromField' => 'visibleFrom',
		'messageFields' => [
			'subject' => 'noticeSubject',
			'body' => 'noticeText',
			'receivedAt' => 'visibleFrom',
		],
	];

	/**
	 * Her test week's schedule as a message (board vaartveld/Berichten):
	 * "Toetsweek 1: je rooster staat klaar", with the dates and the
	 * planner's note, from whoever the school names. A test week belongs to
	 * classes, not to a pupil, so it is read through her live enrolments, as
	 * her timetable is: a week counts when one of its `cohortIds` is a group
	 * she is enrolled in. Every value is written on the week by the server
	 * when it is published (ExamPeriodNoticeHandler).
	 */
	private const STUDENT_TEST_WEEK_NOTICES = [
		'id' => 'studentTestWeekNotices',
		'kind' => 'inbox',
		'register' => self::REGISTER,
		'schema' => 'exam-period',
		'scopeField' => 'cohortIds',
		'scopeClaim' => 'learnerRef',
		'via' => [
			'register' => self::REGISTER,
			'schema' => 'enrolment',
			'scopeField' => 'learnerRef',
			'targetField' => 'cohortId',
			'match' => 'scopeField',
			'when' => ['field' => 'lifecycle', 'in' => ['active']],
		],
		'filter' => ['lifecycle' => 'published', 'pupilNotice' => true],
		'label' => 'Test weeks',
		'listable' => true,
		'minTrust' => 'low',
		'fields' => [
			'name',
			'noticeSubject',
			'noticeText',
			'senderLine',
			'noticeAt',
			'lifecycle',
		],
		'messageFields' => [
			'subject' => 'noticeSubject',
			'body' => 'noticeText',
			'receivedAt' => 'noticeAt',
		],
		'senderRoleField' => 'senderLine',
	];

	/**
	 * The changes to a day of her timetable as one message (board
	 * vaartveld/Berichten): "Roosterwijziging voor maandag 5 oktober" from
	 * the Roosterkamer, with "Economie zit het 3e uur in lokaal 0.21. Het 7e
	 * uur lichamelijke opvoeding vervalt." The server keeps the message on
	 * the group's first changed lesson of that day (TimetableDayNoticeHandler);
	 * lessons belong to groups, so it is read through her live enrolments,
	 * as her timetable is. Never the affected pupils, parents or substitute.
	 */
	private const STUDENT_TIMETABLE_CHANGE_NOTICES = [
		'id' => 'studentTimetableChangeNotices',
		'kind' => 'inbox',
		'register' => self::REGISTER,
		'schema' => 'session',
		'scopeField' => 'cohortId',
		'scopeClaim' => 'learnerRef',
		'via' => [
			'register' => self::REGISTER,
			'schema' => 'enrolment',
			'scopeField' => 'learnerRef',
			'targetField' => 'cohortId',
			'match' => 'scopeField',
			'when' => ['field' => 'lifecycle', 'in' => ['active']],
		],
		'filter' => ['pupilNotice' => true],
		'label' => 'Timetable changes',
		'listable' => true,
		'minTrust' => 'low',
		'fields' => [
			'cohortId',
			'noticeSubject',
			'noticeText',
			'senderLine',
			'noticeAt',
		],
		'messageFields' => [
			'subject' => 'noticeSubject',
			'body' => 'noticeText',
			'receivedAt' => 'noticeAt',
		],
		'senderRoleField' => 'senderLine',
	];

	/**
	 * Her weeks of hours her workplace trainer sent back, as messages: the
	 * line names the day ("Vraag over je uren van dinsdag 29 september"),
	 * the text is the trainer's question (bpv-hours-per-day). A week drops
	 * out once she sends it again, because only `rejected` weeks are read.
	 */
	private const STUDENT_RETURNED_HOURS = [
		'id' => 'studentReturnedHours',
		'kind' => 'inbox',
		'register' => self::REGISTER,
		'schema' => 'bpv-hour-week',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'filter' => ['lifecycle' => 'rejected'],
		'label' => 'Questions about your hours',
		'listable' => true,
		'minTrust' => 'low',
		'fields' => [
			'learnerRef',
			'isoWeek',
			'returnSubject',
			'returnAction',
			'note',
			'approvedByName',
			'senderLine',
			'approvedAt',
			'lifecycle',
		],
		'messageFields' => [
			'subject' => 'returnSubject',
			'body' => 'note',
			'receivedAt' => 'approvedAt',
		],
		// "Uren aanpassen" under the message: her hours page with this week
		// chosen, where she writes the day again (bpv-hours-per-day T3, D-5).
		'actionField' => 'returnAction',
		// "Petra Bakker, Praktijkopleider, Bakker Techniek BV" above it (board esdoornveen/Berichten;
		// portaliq a-message-names-its-record-and-links-its-action).
		'senderRoleField' => 'senderLine',
	];

	private const STUDENT_EXCUSE_REQUESTS = [
		'id' => 'studentExcuseRequests',
		'register' => self::REGISTER,
		'schema' => 'excuse-request',
		'scopeField' => 'learnerRef',
		'scopeClaim' => 'learnerRef',
		'label' => 'My absence excuses',
		'listable' => true,
		'fields' => [
			'learnerRef',
			'dateFrom',
			'dateTo',
			'reason',
			'reasonKind',
			'attachmentRef',
			'lifecycle',
			'decidedAt',
			// The school's first look and the lesson hours (absence-reports-seen-and-ended).
			'seenAt',
			'fromLessonHour',
			'toLessonHour',
		],
		// The columns her guardian's list has, so her list reads "Goedgekeurd"
		// and not `approved`: the site's list draws a column's value words, not
		// those of a field without one (portal-fields-read-in-words T3, live).
		'columns' => [
			['field' => 'dateFrom', 'label' => 'From'],
			['field' => 'dateTo', 'label' => 'Until'],
			['field' => 'reason', 'label' => 'Reason'],
			['field' => 'reasonKind', 'label' => 'Kind of absence', 'valueLabels' => PortalValueLabels::ABSENCE_KIND],
			['field' => 'lifecycle', 'label' => 'Status', 'valueLabels' => PortalValueLabels::EXCUSE_STATUS],
			['field' => 'decidedAt', 'label' => 'Decided on'],
			['field' => 'seenAt', 'label' => 'Seen at', 'render' => 'datetime'],
		],
		// She ends her own open illness (absence-reports-seen-and-ended T4).
		'rowActions' => [ExcuseRecoveryAction::ID],
	];

	private const STUDENT_TESTS_FIELDS = [
		'assessmentId',
		'assessmentTitle',
		'lifecycle',
		'attemptNumber',
		'startedAt',
		'submittedAt',
	];

	private const STUDENT_TESTS_TIMED_TASK = [
		'available' => 'listTests',
		'start' => 'startTest',
		'answer' => 'saveTestAnswer',
		'submit' => 'submitTest',
		'result' => 'readTestResult',
	];

	/**
	 * The learner's own result collections — grades, final grades and attendance.
	 *
	 * Every entry is scoped by `learnerRef` == the student's own LearnerProfile
	 * UUID and field-projected to hide staff-only columns.
	 *
	 * @return array<int, array<string, mixed>> Student result collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-student-pages-use-the-words-of-the-boards
	 */
	public function studentResultCollections(): array {
		return [
			self::STUDENT_GRADES,
			self::STUDENT_FINAL_GRADES,
			self::STUDENT_ATTENDANCE,
		];

	}//end studentResultCollections()

	/**
	 * The learner's own activity collections — enrolments, submissions, excuses and inbox.
	 *
	 * Every entry is scoped by the scalar `learnerRef`: portaliq's direct scope
	 * compares one value, so the Submission array `learnerRefs` never matched
	 * (assignment-portal-wiring). The inbox entry carries `kind: inbox` so portaliq renders it
	 * in the shared inbox surface rather than as a plain collection.
	 *
	 * @param StudentPortalPages $site The pupil's own declarations.
	 *
	 * @return array<int, array<string, mixed>> Student activity collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function studentActivityCollections(StudentPortalPages $site): array {
		return array_merge(
			$this->studentEnrolmentAndSubmissionCollections(),
			// Her placement and her weeks of hours sit between them, which is
			// the order the pupil's pages read (internship-hours).
			$site->bpvCollections(),
			$this->studentWelfareAndInboxCollections()
		);

	}//end studentActivityCollections()

	/**
	 * What she is enrolled in and what she has handed in.
	 *
	 * @return array<int, array<string, mixed>> Two collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function studentEnrolmentAndSubmissionCollections(): array {
		return [
			self::STUDENT_ENROLMENTS,
			self::STUDENT_SUBMISSIONS,
		];

	}//end studentEnrolmentAndSubmissionCollections()

	/**
	 * Her own school, read by portaliq for the events that reach her.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-student-contribution-declares-the-pupils-own-audience
	 */
	public function studentOwnSchoolCollection(): array {
		return self::STUDENT_OWN_SCHOOL;

	}//end studentOwnSchoolCollection()


	/**
	 * Her absence reports, her inbox and her trainer's questions about her hours.
	 *
	 * @return array<int, array<string, mixed>> Six collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function studentWelfareAndInboxCollections(): array {
		return [
			self::STUDENT_EXCUSE_REQUESTS,
			// Inbox (contract v2): the learner's grade-published
			// notifications, scoped by learnerRef. Portaliq renders
			// `kind: inbox` collections in the shared inbox surface.
			self::STUDENT_INBOX,
			self::STUDENT_GRADE_NOTICES,
			// Her test week's schedule is ready (vaartveld/Berichten).
			self::STUDENT_TEST_WEEK_NOTICES,
			// The changes to a day of her timetable (vaartveld/Berichten).
			self::STUDENT_TIMETABLE_CHANGE_NOTICES,
			self::STUDENT_RETURNED_HOURS,
		];

	}//end studentWelfareAndInboxCollections()

	/**
	 * The learner's tests as a portaliq timed task (ConductionNL/portaliq#749).
	 *
	 * The collection lists the learner's own attempts, scoped by the scalar
	 * `AssessmentResult.learnerRef` the attempt gate stamps, and exposes no
	 * responses or scores: a result only leaves learniq through the `result`
	 * step, once the teacher released it. The `timedTask` block names the five
	 * endpoint actions of studentTestActions().
	 *
	 * @return array<string, mixed> The studentTests collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-takes-a-timed-test-through-the-portal-req-pcon-008
	 */
	public function studentTestsCollection(): array {
		return [
			'id' => 'studentTests',
			'kind' => 'timedTask',
			'register' => self::REGISTER,
			'schema' => 'assessment-result',
			'scopeField' => 'learnerRef',
			'scopeClaim' => 'learnerRef',
			'label' => 'My tests',
			'listable' => true,
			'minTrust' => 'low',
			'fields' => self::STUDENT_TESTS_FIELDS,
			'timedTask' => self::STUDENT_TESTS_TIMED_TASK,
		];

	}//end studentTestsCollection()
}//end class
