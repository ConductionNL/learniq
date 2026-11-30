/**
 * Learniq v2 component registry (ADR-036).
 *
 * Kind-tagged map passed as the `registry` prop to CnAppRoot. CnPageRenderer
 * resolves each manifest page's `component` string against entries whose
 * `kind === "page"` (with precedence over the deprecated `customComponents`
 * prop, which Learniq no longer ships).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

import { defineAsyncComponent } from 'vue'

/**
 * A registry component that loads its own chunk the first time it renders.
 *
 * Every view, section and dialog here used to be a static import, so all of
 * them sat in learniq-main.js and every page parsed and booted them all before
 * its first request (measured on the reference stack, 30 Nov 2026: the first
 * XHR left ~680 ms after navigation, the main bundle was 6.3 MB). A bare
 * `() => import()` is NOT an async component in Vue 3 (`:is` would call it as
 * a functional component and render nothing), so it goes through
 * `defineAsyncComponent`, as OpenRegister's registry does.
 *
 * @param {() => Promise<object>} loader `() => import('./SomeView.vue')`.
 *
 * @return {object} The async component.
 */
function lazy(loader) {
	return defineAsyncComponent(loader)
}

// open-learning-material: the Lesmateriaal tab of a course.
const CourseOpenMaterials = lazy(() => import('./components/openMaterial/CourseOpenMaterials.vue'))
// assignment-missing-submissions-view: body section on AssignmentDetail.
const AssignmentHandInStatus = lazy(() => import('./components/sections/AssignmentHandInStatus.vue'))
const AssignmentPeerReviewAllocation = lazy(() => import('./components/sections/AssignmentPeerReviewAllocation.vue'))
const CredentialWalletOffer = lazy(() => import('./components/sections/CredentialWalletOffer.vue'))
// exam-sitting-overview-section: body section on ExamSittingDetail.
const ExamSittingOverview = lazy(() => import('./components/sections/ExamSittingOverview.vue'))
const ExcuseRequestSeen = lazy(() => import('./components/sections/ExcuseRequestSeen.vue'))
const LearningPlanVersionChanges = lazy(() => import('./components/sections/LearningPlanVersionChanges.vue'))
const PermissionRequestOutcome = lazy(() => import('./components/sections/PermissionRequestOutcome.vue'))
// learner-list-and-page-follow-the-boards T5: the guardian conversation on the pupil's page.
const PupilGuardianConversation = lazy(() => import('./components/sections/PupilGuardianConversation.vue'))
// lqb-c board dialogs: purpose-built create and decision dialogs (G5, G11).
const AccessibilityBarrierDialog = lazy(() => import('./dialogs/AccessibilityBarrierDialog.vue'))
const CohortCreateDialog = lazy(() => import('./dialogs/CohortCreateDialog.vue'))
const ConcernReportDialog = lazy(() => import('./dialogs/ConcernReportDialog.vue'))
const ConferenceReportDialog = lazy(() => import('./dialogs/ConferenceReportDialog.vue'))
const ConfidentialNoteCreateDialog = lazy(() => import('./dialogs/ConfidentialNoteCreateDialog.vue'))
const CredentialMigrationDialog = lazy(() => import('./dialogs/CredentialMigrationDialog.vue'))
const CredentialRevokeDialog = lazy(() => import('./dialogs/CredentialRevokeDialog.vue'))
const DeclineSignUpDialog = lazy(() => import('./dialogs/DeclineSignUpDialog.vue'))
const DossierNoteCreateDialog = lazy(() => import('./dialogs/DossierNoteCreateDialog.vue'))
const EnrolmentWithdrawDialog = lazy(() => import('./dialogs/EnrolmentWithdrawDialog.vue'))
const ExemptionDecisionDialog = lazy(() => import('./dialogs/ExemptionDecisionDialog.vue'))
const GradeEntryCreateDialog = lazy(() => import('./dialogs/GradeEntryCreateDialog.vue'))
const GroupEnrolDialog = lazy(() => import('./dialogs/GroupEnrolDialog.vue'))
const RegulationExemptionDecisionDialog = lazy(() => import('./dialogs/RegulationExemptionDecisionDialog.vue'))
const SelfCheckInDialog = lazy(() => import('./dialogs/SelfCheckInDialog.vue'))
const SubmissionReopenDialog = lazy(() => import('./dialogs/SubmissionReopenDialog.vue'))
const TeacherAvailabilityDialog = lazy(() => import('./dialogs/TeacherAvailabilityDialog.vue'))
const TimetableCalendarFeedDialog = lazy(() => import('./dialogs/TimetableCalendarFeedDialog.vue'))
// admissions-and-subject-choice: the two genuine new custom views this
// change adds — the coordinator's admissions review board (queue of
// intake-completed Applications cross-referenced against their round's
// deadline/kind/capacity) and the interactive vakkenpakket elective picker
// with live electiveRules/capacity feedback; every other Application/
// AdmissionsRound/SubjectChoice screen is a declarative manifest page.
const AdmissionsReviewBoard = lazy(() => import('./views/AdmissionsReviewBoard.vue'))
const AllocateMarkersView = lazy(() => import('./views/AllocateMarkersView.vue'))
// learniq#948: score one open question for every submitted attempt in turn.
const AssessmentScoringView = lazy(() => import('./views/AssessmentScoringView.vue'))
// learniq#947: CohortGradebookView, ExportRequestView,
// LearningPlanEditorView, QtiImportView, SignatureView and
// SubmitWorkView are thin views for the custom pages that named a library
// component directly and so opened as "This page is empty".
// parent-evening-planner: the guardian/self conversation-slot picker and the
// coordinator's manual-override / regenerate board.
const BookConferenceSlotsView = lazy(() => import('./views/BookConferenceSlotsView.vue'))
// bsa-study-progress-guard / competency-framework: these two custom views
// existed but were never added to this registry (a pre-existing gap
// discovered while wiring learning-progress-and-analytics's own new custom
// view below — both routes were unreachable at HEAD; fixed here alongside).
const BsaRiskDashboard = lazy(() => import('./views/BsaRiskDashboard.vue'))
const CheckInPage = lazy(() => import('./views/CheckInPage.vue'))
const CohortGradebookView = lazy(() => import('./views/CohortGradebookView.vue'))
const ConferenceScheduleBoard = lazy(() => import('./views/ConferenceScheduleBoard.vue'))
const ContactHoursReport = lazy(() => import('./views/ContactHoursReport.vue'))
// course-authoring-ux: the two genuine new custom views this change adds —
// the Course/Module/Lesson tree editor and the per-lesson block composer.
// Everything else (CourseTemplate index/detail) is a declarative manifest
// page. Reachable via direct route + the CourseTemplates menu entry, and
// cross-linked to each other (and to LessonPlayer) from within their own
// templates — CnDetailPage's declarative `widgets:[]` array has no escape
// hatch for an app-registered custom component (verified against
// CnDetailPage.vue: registryRendererFor() only resolves catalog widget
// TYPES registered into the library's own dashboardWidgetRegistry, never
// the app-level `registry` prop), so a CourseDetail/LessonDetail button
// into these routes is not achievable declaratively today — the same
// pre-existing gap ItemAuthorView/LessonPlayer/PortfolioBuilder already
// ship with, not one this change introduces.
const CourseBuilder = lazy(() => import('./views/CourseBuilder.vue'))
const CourseCatalogue = lazy(() => import('./views/CourseCatalogue.vue'))
// course-package-import-export: the one genuine new custom view this change
// adds — uploads a Common Cartridge/Moodle course package and renders the
// resulting CoursePackageImportReport's entries table.
const CoursePackageImportView = lazy(() => import('./views/CoursePackageImportView.vue'))
// content-adaptive-next-step-and-preview: Preview as learner from the course page.
const CoursePreviewView = lazy(() => import('./views/CoursePreviewView.vue'))
// course-evaluation: the one genuine new custom view this change adds — a
// coordinator/opleidingscommissie view of a course's CourseQualityScore
// trend over time, response rate, and raw free-text answers.
const CourseQualityReport = lazy(() => import('./views/CourseQualityReport.vue'))
// curriculum-coverage-matrix-view: goals by year with planned and assessed
// marked, plus the gap list per subject and year (read-only CnDataMatrix).
const CurriculumCoverageMatrixView = lazy(() => import('./views/CurriculumCoverageMatrixView.vue'))
// Per-role dashboard route wrappers (group-gated menu items; replaces the
// single role-switcher dashboard).
const DashboardAdmin = lazy(() => import('./views/DashboardAdmin.vue'))
const DashboardStudent = lazy(() => import('./views/DashboardStudent.vue'))
const DashboardTeacher = lazy(() => import('./views/DashboardTeacher.vue'))
const DisplayScreenAddressView = lazy(() => import('./views/DisplayScreenAddressView.vue'))
const ElectiveRosterView = lazy(() => import('./views/ElectiveRosterView.vue'))
const EnrolmentForecastView = lazy(() => import('./views/EnrolmentForecastView.vue'))
// assessment-course-evaluation-answer-page: a campaign's figures for staff.
const EvaluationCampaignResultsView = lazy(() => import('./views/EvaluationCampaignResultsView.vue'))
const ExamCaseDossierView = lazy(() => import('./views/ExamCaseDossierView.vue'))
const ExportRequestView = lazy(() => import('./views/ExportRequestView.vue'))
// learniq#952: record one external training for many learners at once, the
// only caller of ExternalTrainingController (bulk, credential, coverage).
const ExternalTrainingBulkRecordView = lazy(() => import('./views/ExternalTrainingBulkRecordView.vue'))
const FlowDetailSidebar = lazy(() => import('./views/flows/FlowDetailSidebar.vue'))
const GradeImpactDetail = lazy(() => import('./views/GradeImpactDetail.vue'))
// groepsplan: the one genuine new custom view this change adds — resolves
// each GroupPlanSubgroup member learner's active LearningPlan (if any); the
// manifest's equality-only filter DSL cannot express the learnerIds
// array-membership lookup. Every other GroupPlan/GroupPlanSubgroup/
// GroupPlanEvaluation screen is a declarative manifest page.
const GroupPlanSubgroupLearnerContext = lazy(() => import('./views/GroupPlanSubgroupLearnerContext.vue'))
// learning-progress-and-analytics: cohort x period grade-trend heat map —
// the one genuine new custom view this change adds.
const GroupTrendHeatmap = lazy(() => import('./views/GroupTrendHeatmap.vue'))
// timetabling-multi-year-hour-plan: the hour plan grid and the teaching
// activities a school year needs.
const HourPlanActivities = lazy(() => import('./views/HourPlanActivities.vue'))
const HourPlanEditor = lazy(() => import('./views/HourPlanEditor.vue'))
const ItemAnalysisView = lazy(() => import('./views/ItemAnalysisView.vue'))
const ItemAuthorView = lazy(() => import('./views/ItemAuthorView.vue'))
// engagement-gamification: the one genuine new custom view this change adds —
// the opt-in, opt-out-respecting leaderboard ranking (LeaderboardController's
// response); every other engagement object is a declarative manifest page.
const LeaderboardView = lazy(() => import('./views/LeaderboardView.vue'))
// nav-restructure-dashboards (supersedes ADR-044 cards-collapse): the Learning
// and People groups land on domain dashboards instead of tile-grid card pages.
const LearningDashboard = lazy(() => import('./views/LearningDashboard.vue'))
const LearningPlanEditorView = lazy(() => import('./views/LearningPlanEditorView.vue'))
const LearningRecordImportView = lazy(() => import('./views/LearningRecordImportView.vue'))
const LearningRecordShareVerifyView = lazy(() => import('./views/LearningRecordShareVerifyView.vue'))
// accessibility-conformance-statement: the toegankelijkheidsverklaring
// disclosure surface — a purpose-built read surface over the published
// AccessibilityStatement plus its linked AccessibilityLimitation rows
// (mirrors LearniqCompliance's role), reachable by every authenticated user.
const LearniqAccessibilityStatement = lazy(() => import('./views/LearniqAccessibilityStatement.vue'))
// sovereign-ai-guarantee: the AI-processing disclosure surface a school hands
// to its DPO — mirrors LearniqAccessibilityStatement's singleton, no-:id-route
// shape. Composes AiProcessingDisclosureController's server-side read with an
// inline SovereigntyPolicy editor (writes via OpenRegister's generic
// object-create/update endpoint, no bespoke write controller, per ADR-022).
const LearniqAiProcessingDisclosure = lazy(() => import('./views/LearniqAiProcessingDisclosure.vue'))
const LearniqCompliance = lazy(() => import('./views/LearniqCompliance.vue'))
const LearniqDashboards = lazy(() => import('./views/LearniqDashboards.vue'))
const LearniqLearnerHome = lazy(() => import('./views/LearniqLearnerHome.vue'))
const LessonComposer = lazy(() => import('./views/LessonComposer.vue'))
const LessonPlayer = lazy(() => import('./views/LessonPlayer.vue'))
const MarkSubmissionView = lazy(() => import('./views/MarkSubmissionView.vue'))
// personal-timetable: the signed-in user's own week view over Session objects.
const MyElectives = lazy(() => import('./views/MyElectives.vue'))
// assessment-course-evaluation-answer-page: a learner answers their course evaluations.
const MyEvaluationsView = lazy(() => import('./views/MyEvaluationsView.vue'))
const MyKeuzedelen = lazy(() => import('./views/MyKeuzedelen.vue'))
// portable-learning-record: the three genuine new custom views this change
// adds — the learner's aggregate dashboard + export/share actions, the
// coordinator's prior-record upload + live coverage report, and the public
// verification page for a granted share's bundle. Every other
// LearningRecordExport/LearningRecordShare/LearningRecordImport screen is a
// declarative manifest index/detail page.
const MyLearningRecordView = lazy(() => import('./views/MyLearningRecordView.vue'))
const MyTimetable = lazy(() => import('./views/MyTimetable.vue'))
const MyWorkGroups = lazy(() => import('./views/MyWorkGroups.vue'))
const PeerReviewMarkingView = lazy(() => import('./views/PeerReviewMarkingView.vue'))
const PeopleDashboard = lazy(() => import('./views/PeopleDashboard.vue'))
// eportfolio: the learner's evidence-picker portfolio builder and the
// teacher/praktijkopleider/external-assessor read-only review + grading
// surface — the two named custom views the eportfolio spec permits.
const PortfolioBuilder = lazy(() => import('./views/PortfolioBuilder.vue'))
const PortfolioReviewView = lazy(() => import('./views/PortfolioReviewView.vue'))
const ProctoringReviewQueue = lazy(() => import('./views/ProctoringReviewQueue.vue'))
// pupil-dossier-notes: the one genuine new custom view this change adds —
// the chronological DossierNote/BehaviourIncident/WellbeingCheckIn +
// LearningPlan/SupportRequest/DeliberationRecord merge for one learner.
const PupilDossierTimelineView = lazy(() => import('./views/PupilDossierTimelineView.vue'))
const QtiImportView = lazy(() => import('./views/QtiImportView.vue'))
// report-card-composer: the rapportvergadering cohort-wide review grid
// (mirrors GradebookView's "no manifest page can render a cohort grid"
// precedent) — the ComposeReportPeriodModal dialog it hosts is imported
// directly by the view itself, not registered here (a plain component, same
// as procest's src/dialogs/*.vue shape, not a routed page).
const RapportvergaderingReviewView = lazy(() => import('./views/RapportvergaderingReviewView.vue'))
const RegulationDetailPage = lazy(() => import('./views/RegulationDetailPage.vue'))
const ReissueCertificatesView = lazy(() => import('./views/ReissueCertificatesView.vue'))
const RollCallView = lazy(() => import('./views/RollCallView.vue'))
const RolloverWizard = lazy(() => import('./views/RolloverWizard.vue'))
// timetabling-room-utilisation: the room use report under Reports.
const RoomUtilisationReport = lazy(() => import('./views/RoomUtilisationReport.vue'))
const SelfAssessmentView = lazy(() => import('./views/SelfAssessmentView.vue'))
const SignatureView = lazy(() => import('./views/SignatureView.vue'))
const SkillsGapDashboard = lazy(() => import('./views/SkillsGapDashboard.vue'))
// timetabling-standby-slots: the standby planning grid.
const StandbyPlanning = lazy(() => import('./views/StandbyPlanning.vue'))
const SubjectChoicePicker = lazy(() => import('./views/SubjectChoicePicker.vue'))
const SubmitWorkView = lazy(() => import('./views/SubmitWorkView.vue'))
const TakeAssessmentView = lazy(() => import('./views/TakeAssessmentView.vue'))
// timetabling-and-substitution: the one genuine new routed custom view this
// change adds — the scheduling-coordinator's TimetableConflict review queue.
// SubstitutionModal.vue is a plain dialog imported directly by MyTimetable.vue
// (mirrors ComposeReportPeriodModal's shape), not registered here. Room,
// TimetableConflict, and ExamAccommodation index/detail pages are declarative
// manifest pages.
const TimetableConflictQueue = lazy(() => import('./views/TimetableConflictQueue.vue'))
// timetabling-visibility-rules: other timetables within the school's policy.
const TimetableLookup = lazy(() => import('./views/TimetableLookup.vue'))

/**
 * Wrap a Vue component into the v2 registry shape required by CnAppRoot's
 * `registry` prop (`kind: "page"` is the discriminator CnPageRenderer keys
 * page dispatch off — `kind: "widget"`/`"modal"`/`"form-field"`/
 * `"cell-renderer"` entries with the same name are NOT used for page
 * dispatch).
 *
 * @param {object} component Vue component options.
 *
 * @return {object} A `{ kind: "page", component }` registry entry.
 */
function page(component) {
	return { kind: 'page', component }
}

export default {
	// --- Flows (ADR-110 Decision 4). Only the SIDEBAR is an app component;
	//     the list and the canvas are the shared `index` (with
	//     config.entitySource 'flows') and `flow` manifest page types.
	//     CnFlowSidebar has to mount in the NC app sidebar for the canvas
	//     to keep full width. ---
	FlowDetailSidebar: page(FlowDetailSidebar),
	CourseOpenMaterials: page(CourseOpenMaterials),

	// learniq#947
	RollCallView: page(RollCallView),
	// The lesson page's "Open self check-in" header action.
	SelfCheckInDialog: {
		kind: 'modal',
		component: SelfCheckInDialog,
		propsSchema: { type: 'object', properties: { sessionId: { type: 'string' } }, required: ['sessionId'] },
	},
	// The "Reject" row action on Aanmeldverzoeken.
	DeclineSignUpDialog: {
		kind: 'modal',
		component: DeclineSignUpDialog,
		propsSchema: { type: 'object', properties: { objectId: { type: 'string' } }, required: ['objectId'] },
	},
	AccessibilityBarrierDialog: {
		kind: 'modal',
		component: AccessibilityBarrierDialog,
		propsSchema: { type: 'object', properties: { surface: { type: 'string' } } },
	},
	CohortCreateDialog: {
		kind: 'modal',
		component: CohortCreateDialog,
		propsSchema: { type: 'object', properties: {} },
	},
	ConcernReportDialog: {
		kind: 'modal',
		component: ConcernReportDialog,
		propsSchema: { type: 'object', properties: { learnerId: { type: 'string' }, audience: { type: 'string' } } },
	},
	ConferenceReportDialog: {
		kind: 'modal',
		component: ConferenceReportDialog,
		propsSchema: { type: 'object', properties: { conferenceSlotId: { type: 'string' }, learnerId: { type: 'string' } } },
	},
	ConfidentialNoteCreateDialog: {
		kind: 'modal',
		component: ConfidentialNoteCreateDialog,
		propsSchema: { type: 'object', properties: {} },
	},
	CredentialMigrationDialog: {
		kind: 'modal',
		component: CredentialMigrationDialog,
		propsSchema: { type: 'object', properties: {} },
	},
	CredentialRevokeDialog: {
		kind: 'modal',
		component: CredentialRevokeDialog,
		propsSchema: { type: 'object', properties: { objectId: { type: 'string' } }, required: ['objectId'] },
	},
	DossierNoteCreateDialog: {
		kind: 'modal',
		component: DossierNoteCreateDialog,
		propsSchema: { type: 'object', properties: { learnerId: { type: 'string' } } },
	},
	EnrolmentWithdrawDialog: {
		kind: 'modal',
		component: EnrolmentWithdrawDialog,
		propsSchema: { type: 'object', properties: { objectId: { type: 'string' } }, required: ['objectId'] },
	},
	ExemptionDecisionDialog: {
		kind: 'modal',
		component: ExemptionDecisionDialog,
		propsSchema: { type: 'object', properties: { objectId: { type: 'string' } }, required: ['objectId'] },
	},
	GradeEntryCreateDialog: {
		kind: 'modal',
		component: GradeEntryCreateDialog,
		propsSchema: { type: 'object', properties: { learnerId: { type: 'string' } } },
	},
	GroupEnrolDialog: {
		kind: 'modal',
		component: GroupEnrolDialog,
		propsSchema: { type: 'object', properties: { objectId: { type: 'string' } }, required: ['objectId'] },
	},
	RegulationExemptionDecisionDialog: {
		kind: 'modal',
		component: RegulationExemptionDecisionDialog,
		propsSchema: { type: 'object', properties: { objectId: { type: 'string' } }, required: ['objectId'] },
	},
	SubmissionReopenDialog: {
		kind: 'modal',
		component: SubmissionReopenDialog,
		propsSchema: { type: 'object', properties: { objectId: { type: 'string' } }, required: ['objectId'] },
	},
	TeacherAvailabilityDialog: {
		kind: 'modal',
		component: TeacherAvailabilityDialog,
		propsSchema: { type: 'object', properties: { conferenceRoundId: { type: 'string' } }, required: ['conferenceRoundId'] },
	},
	TimetableCalendarFeedDialog: {
		kind: 'modal',
		component: TimetableCalendarFeedDialog,
		propsSchema: { type: 'object', properties: {} },
	},
	CheckInPage: page(CheckInPage),
	CourseCatalogue: page(CourseCatalogue),
	CohortGradebookView: page(CohortGradebookView),
	ExportRequestView: page(ExportRequestView),
	LearningPlanEditorView: page(LearningPlanEditorView),
	QtiImportView: page(QtiImportView),
	SignatureView: page(SignatureView),
	StandbyPlanning: page(StandbyPlanning),
	TimetableLookup: page(TimetableLookup),
	SubmitWorkView: page(SubmitWorkView),

	AdmissionsReviewBoard: page(AdmissionsReviewBoard),
	AssessmentScoringView: page(AssessmentScoringView),
	BookConferenceSlotsView: page(BookConferenceSlotsView),
	BsaRiskDashboard: page(BsaRiskDashboard),
	ConferenceScheduleBoard: page(ConferenceScheduleBoard),
	ContactHoursReport: page(ContactHoursReport),
	CourseBuilder: page(CourseBuilder),
	CoursePackageImportView: page(CoursePackageImportView),
	DisplayScreenAddressView: page(DisplayScreenAddressView),
	ElectiveRosterView: page(ElectiveRosterView),
	EnrolmentForecastView: page(EnrolmentForecastView),
	EvaluationCampaignResultsView: page(EvaluationCampaignResultsView),
	MyEvaluationsView: page(MyEvaluationsView),
	CourseQualityReport: page(CourseQualityReport),
	CurriculumCoverageMatrixView: page(CurriculumCoverageMatrixView),
	DashboardAdmin: page(DashboardAdmin),
	DashboardTeacher: page(DashboardTeacher),
	DashboardStudent: page(DashboardStudent),
	ExamCaseDossierView: page(ExamCaseDossierView),
	ExternalTrainingBulkRecordView: page(ExternalTrainingBulkRecordView),
	GradeImpactDetail: page(GradeImpactDetail),
	GroupPlanSubgroupLearnerContext: page(GroupPlanSubgroupLearnerContext),
	GroupTrendHeatmap: page(GroupTrendHeatmap),
	HourPlanActivities: page(HourPlanActivities),
	HourPlanEditor: page(HourPlanEditor),
	RoomUtilisationReport: page(RoomUtilisationReport),
	ItemAnalysisView: page(ItemAnalysisView),
	ItemAuthorView: page(ItemAuthorView),
	LeaderboardView: page(LeaderboardView),
	LearningDashboard: page(LearningDashboard),
	LearningRecordImportView: page(LearningRecordImportView),
	LearningRecordShareVerifyView: page(LearningRecordShareVerifyView),
	LessonComposer: page(LessonComposer),
	LessonPlayer: page(LessonPlayer),
	MarkSubmissionView: page(MarkSubmissionView),
	ReissueCertificatesView: page(ReissueCertificatesView),
	CoursePreviewView: page(CoursePreviewView),
	MyWorkGroups: page(MyWorkGroups),
	AllocateMarkersView: page(AllocateMarkersView),
	MyLearningRecordView: page(MyLearningRecordView),
	MyElectives: page(MyElectives),
	MyKeuzedelen: page(MyKeuzedelen),
	MyTimetable: page(MyTimetable),
	PeerReviewMarkingView: page(PeerReviewMarkingView),
	PeopleDashboard: page(PeopleDashboard),
	PortfolioBuilder: page(PortfolioBuilder),
	PortfolioReviewView: page(PortfolioReviewView),
	ProctoringReviewQueue: page(ProctoringReviewQueue),
	PupilDossierTimelineView: page(PupilDossierTimelineView),
	RapportvergaderingReviewView: page(RapportvergaderingReviewView),
	RegulationDetailPage: page(RegulationDetailPage),
	RolloverWizard: page(RolloverWizard),
	LearniqAccessibilityStatement: page(LearniqAccessibilityStatement),
	LearniqAiProcessingDisclosure: page(LearniqAiProcessingDisclosure),
	LearniqCompliance: page(LearniqCompliance),
	LearniqDashboards: page(LearniqDashboards),
	LearniqLearnerHome: page(LearniqLearnerHome),
	SelfAssessmentView: page(SelfAssessmentView),
	SkillsGapDashboard: page(SkillsGapDashboard),
	SubjectChoicePicker: page(SubjectChoicePicker),
	TakeAssessmentView: page(TakeAssessmentView),
	TimetableConflictQueue: page(TimetableConflictQueue),

	// --- Body sections (manifest `config.bodyWidgets`), resolved by
	//     CnBodySections. Not grid widgets, so not counted by the
	//     custom-widget ratchet. ---
	AssignmentHandInStatus: {
		kind: 'section',
		component: AssignmentHandInStatus,
		_note: 'Hand-in status on AssignmentDetail: the cohort roster minus the learners who handed in, split into started and not started, overdue after dueAt. Staff only; self-fetches assignment, cohort(s), submissions and learner names.',
	},
	PermissionRequestOutcome: {
		kind: 'section',
		component: PermissionRequestOutcome,
		_note: 'Answers on PermissionRequestDetail: the learners the request asks, split into not answered, answered yes and answered no, by name, with whether silence counts as no. Staff only; self-fetches the request, its permission responses and learner names.',
	},
	ExamSittingOverview: {
		kind: 'section',
		component: ExamSittingOverview,
		_note: 'Extra time and invigilators on ExamSittingDetail: each accommodated learner with the extra time, the end time and a separate room, the invigilator places, and the colleagues free for the whole sitting with an Ask button that writes a pending invigilator-assignment through OpenRegister. Self-fetches the exam schedule overview and available-invigilators routes; hidden for a caller they refuse.',
	},
	PupilGuardianConversation: {
		kind: 'section',
		component: PupilGuardianConversation,
		_note: 'The conversation with the guardians on LearnerProfileDetail: the newest messages the reader takes part in, read through portaliq\'s staff messaging by /api/pupils/{learnerId}/conversation in CnConversationThread, with a reply box for a participant.',
	},
	ExcuseRequestSeen: {
		kind: 'section',
		component: ExcuseRequestSeen,
		_note: 'The seen line on ExcuseRequestDetail: opening the report posts to /api/attendance/excuse-requests/{id}/seen, which stamps a group teacher\'s first look (never the lifecycle), and shows who saw it and when. Empty until someone has seen it, and for a reader the server refuses.',
	},
	CredentialWalletOffer: {
		kind: 'section',
		component: CredentialWalletOffer,
		_note: 'The holder\'s wallet block on CredentialDetail: the open offer as a QR code with its link, the claim date, or a sentence. Only the holder (learnerUserId) sees it.',
	},
	LearningPlanVersionChanges: {
		kind: 'section',
		component: LearningPlanVersionChanges,
		_note: 'What changed on LearningPlanDetail against the version the plan replaces (supersedesId): goals and support measures added, removed or changed. Hidden on a first version; reads the earlier version through OpenRegister.',
	},
	AssignmentPeerReviewAllocation: {
		kind: 'section',
		component: AssignmentPeerReviewAllocation,
		_note: 'Peer review on AssignmentDetail: states the strategy and reviewers per submission and, unless allocation is manual, posts to /api/peer-review/{id}/allocate and reports the counts. Staff only, and only when peerReviewEnabled.',
	},
}
