/*!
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

import { lazyComponent } from '@conduction/nextcloud-vue/src/utils/lazyComponent.js'

// Every view, section and dialog below loads on first render (lazyComponent),
// so learniq-main.js no longer carries them all: a page pulls only its own.

// open-learning-material: the Lesmateriaal tab of a course.
const CourseOpenMaterials = lazyComponent(
	() => import('./components/openMaterial/CourseOpenMaterials.vue'),
	'CourseOpenMaterials',
)
// assignment-missing-submissions-view: body section on AssignmentDetail.
const AssignmentHandInStatus = lazyComponent(
	() => import('./components/sections/AssignmentHandInStatus.vue'),
	'AssignmentHandInStatus',
)
const AssignmentPeerReviewAllocation = lazyComponent(
	() => import('./components/sections/AssignmentPeerReviewAllocation.vue'),
	'AssignmentPeerReviewAllocation',
)
const ExamCaseDecisions = lazyComponent(
	() => import('./components/sections/ExamCaseDecisions.vue'),
	'ExamCaseDecisions',
)
const CredentialWalletOffer = lazyComponent(
	() => import('./components/sections/CredentialWalletOffer.vue'),
	'CredentialWalletOffer',
)
// exam-sitting-overview-section: body section on ExamSittingDetail.
const ExamSittingOverview = lazyComponent(
	() => import('./components/sections/ExamSittingOverview.vue'),
	'ExamSittingOverview',
)
const ExcuseRequestSeen = lazyComponent(
	() => import('./components/sections/ExcuseRequestSeen.vue'),
	'ExcuseRequestSeen',
)
const LearningPlanVersionChanges = lazyComponent(
	() => import('./components/sections/LearningPlanVersionChanges.vue'),
	'LearningPlanVersionChanges',
)
const PermissionRequestOutcome = lazyComponent(
	() => import('./components/sections/PermissionRequestOutcome.vue'),
	'PermissionRequestOutcome',
)
// learner-list-and-page-follow-the-boards T5: the guardian conversation on the pupil's page.
const PupilGuardianConversation = lazyComponent(
	() => import('./components/sections/PupilGuardianConversation.vue'),
	'PupilGuardianConversation',
)
// lqb-c board dialogs: purpose-built create and decision dialogs (G5, G11).
const AccessibilityBarrierDialog = lazyComponent(
	() => import('./dialogs/AccessibilityBarrierDialog.vue'),
	'AccessibilityBarrierDialog',
)
const CohortCreateDialog = lazyComponent(
	() => import('./dialogs/CohortCreateDialog.vue'),
	'CohortCreateDialog',
)
const ConcernReportDialog = lazyComponent(
	() => import('./dialogs/ConcernReportDialog.vue'),
	'ConcernReportDialog',
)
const ConferenceReportDialog = lazyComponent(
	() => import('./dialogs/ConferenceReportDialog.vue'),
	'ConferenceReportDialog',
)
const ConfidentialNoteCreateDialog = lazyComponent(
	() => import('./dialogs/ConfidentialNoteCreateDialog.vue'),
	'ConfidentialNoteCreateDialog',
)
const CredentialMigrationDialog = lazyComponent(
	() => import('./dialogs/CredentialMigrationDialog.vue'),
	'CredentialMigrationDialog',
)
const CredentialRevokeDialog = lazyComponent(
	() => import('./dialogs/CredentialRevokeDialog.vue'),
	'CredentialRevokeDialog',
)
const DeclineSignUpDialog = lazyComponent(
	() => import('./dialogs/DeclineSignUpDialog.vue'),
	'DeclineSignUpDialog',
)
const DisplayScreenAddressDialog = lazyComponent(
	() => import('./dialogs/DisplayScreenAddressDialog.vue'),
	'DisplayScreenAddressDialog',
)
const DossierNoteCreateDialog = lazyComponent(
	() => import('./dialogs/DossierNoteCreateDialog.vue'),
	'DossierNoteCreateDialog',
)
const EnrolmentWithdrawDialog = lazyComponent(
	() => import('./dialogs/EnrolmentWithdrawDialog.vue'),
	'EnrolmentWithdrawDialog',
)
const ExemptionDecisionDialog = lazyComponent(
	() => import('./dialogs/ExemptionDecisionDialog.vue'),
	'ExemptionDecisionDialog',
)
const GradeEntryCreateDialog = lazyComponent(
	() => import('./dialogs/GradeEntryCreateDialog.vue'),
	'GradeEntryCreateDialog',
)
const GroupEnrolDialog = lazyComponent(
	() => import('./dialogs/GroupEnrolDialog.vue'),
	'GroupEnrolDialog',
)
const RegulationExemptionDecisionDialog = lazyComponent(
	() => import('./dialogs/RegulationExemptionDecisionDialog.vue'),
	'RegulationExemptionDecisionDialog',
)
const SelfCheckInDialog = lazyComponent(
	() => import('./dialogs/SelfCheckInDialog.vue'),
	'SelfCheckInDialog',
)
const SubmissionReopenDialog = lazyComponent(
	() => import('./dialogs/SubmissionReopenDialog.vue'),
	'SubmissionReopenDialog',
)
const TeacherAvailabilityDialog = lazyComponent(
	() => import('./dialogs/TeacherAvailabilityDialog.vue'),
	'TeacherAvailabilityDialog',
)
// admissions-and-subject-choice: the two genuine new custom views this
// change adds — the coordinator's admissions review board (queue of
// intake-completed Applications cross-referenced against their round's
// deadline/kind/capacity) and the interactive vakkenpakket elective picker
// with live electiveRules/capacity feedback; every other Application/
// AdmissionsRound/SubjectChoice screen is a declarative manifest page.
const AdmissionsReviewBoard = lazyComponent(
	() => import('./views/AdmissionsReviewBoard.vue'),
	'AdmissionsReviewBoard',
)
const AllocateMarkersView = lazyComponent(
	() => import('./views/AllocateMarkersView.vue'),
	'AllocateMarkersView',
)
// learniq#948: score one open question for every submitted attempt in turn.
const AssessmentScoringView = lazyComponent(
	() => import('./views/AssessmentScoringView.vue'),
	'AssessmentScoringView',
)
// learniq#947: CohortGradebookView, ExportRequestView,
// LearningPlanEditorView, QtiImportView, SignatureView and
// SubmitWorkView are thin views for the custom pages that named a library
// component directly and so opened as "This page is empty".
// parent-evening-planner: the guardian/self conversation-slot picker and the
// coordinator's manual-override / regenerate board.
const BookConferenceSlotsView = lazyComponent(
	() => import('./views/BookConferenceSlotsView.vue'),
	'BookConferenceSlotsView',
)
// bsa-study-progress-guard / competency-framework: these two custom views
// existed but were never added to this registry (a pre-existing gap
// discovered while wiring learning-progress-and-analytics's own new custom
// view below — both routes were unreachable at HEAD; fixed here alongside).
const BsaRiskDashboard = lazyComponent(
	() => import('./views/BsaRiskDashboard.vue'),
	'BsaRiskDashboard',
)
const CheckInPage = lazyComponent(
	() => import('./views/CheckInPage.vue'),
	'CheckInPage',
)
const CohortGradebookView = lazyComponent(
	() => import('./views/CohortGradebookView.vue'),
	'CohortGradebookView',
)
const ConferenceScheduleBoard = lazyComponent(
	() => import('./views/ConferenceScheduleBoard.vue'),
	'ConferenceScheduleBoard',
)
const ContactHoursReport = lazyComponent(
	() => import('./views/ContactHoursReport.vue'),
	'ContactHoursReport',
)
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
const CourseBuilder = lazyComponent(
	() => import('./views/CourseBuilder.vue'),
	'CourseBuilder',
)
const CourseCatalogue = lazyComponent(
	() => import('./views/CourseCatalogue.vue'),
	'CourseCatalogue',
)
// course-package-import-export: the one genuine new custom view this change
// adds — uploads a Common Cartridge/Moodle course package and renders the
// resulting CoursePackageImportReport's entries table.
const CoursePackageImportView = lazyComponent(
	() => import('./views/CoursePackageImportView.vue'),
	'CoursePackageImportView',
)
// content-adaptive-next-step-and-preview: Preview as learner from the course page.
const CoursePreviewView = lazyComponent(
	() => import('./views/CoursePreviewView.vue'),
	'CoursePreviewView',
)
// course-evaluation: the one genuine new custom view this change adds — a
// coordinator/opleidingscommissie view of a course's CourseQualityScore
// trend over time, response rate, and raw free-text answers.
const CourseQualityReport = lazyComponent(
	() => import('./views/CourseQualityReport.vue'),
	'CourseQualityReport',
)
// curriculum-coverage-matrix-view: goals by year with planned and assessed
// marked, plus the gap list per subject and year (read-only CnDataMatrix).
const CurriculumCoverageMatrixView = lazyComponent(
	() => import('./views/CurriculumCoverageMatrixView.vue'),
	'CurriculumCoverageMatrixView',
)
const EnrolmentForecastView = lazyComponent(
	() => import('./views/EnrolmentForecastView.vue'),
	'EnrolmentForecastView',
)
// assessment-course-evaluation-answer-page: a campaign's figures for staff.
const EvaluationCampaignResultsView = lazyComponent(
	() => import('./views/EvaluationCampaignResultsView.vue'),
	'EvaluationCampaignResultsView',
)
const ExportRequestView = lazyComponent(
	() => import('./views/ExportRequestView.vue'),
	'ExportRequestView',
)
// learniq#952: record one external training for many learners at once, the
// only caller of ExternalTrainingController (bulk, credential, coverage).
const ExternalTrainingBulkRecordView = lazyComponent(
	() => import('./views/ExternalTrainingBulkRecordView.vue'),
	'ExternalTrainingBulkRecordView',
)
const FlowDetailSidebar = lazyComponent(
	() => import('./views/flows/FlowDetailSidebar.vue'),
	'FlowDetailSidebar',
)
const GradeImpactDetail = lazyComponent(
	() => import('./views/GradeImpactDetail.vue'),
	'GradeImpactDetail',
)
// groepsplan: the one genuine new custom view this change adds — resolves
// each GroupPlanSubgroup member learner's active LearningPlan (if any); the
// manifest's equality-only filter DSL cannot express the learnerIds
// array-membership lookup. Every other GroupPlan/GroupPlanSubgroup/
// GroupPlanEvaluation screen is a declarative manifest page.
const GroupPlanSubgroupLearnerContext = lazyComponent(
	() => import('./views/GroupPlanSubgroupLearnerContext.vue'),
	'GroupPlanSubgroupLearnerContext',
)
// learning-progress-and-analytics: cohort x period grade-trend heat map —
// the one genuine new custom view this change adds.
const GroupTrendHeatmap = lazyComponent(
	() => import('./views/GroupTrendHeatmap.vue'),
	'GroupTrendHeatmap',
)
// timetabling-multi-year-hour-plan: the hour plan grid and the teaching
// activities a school year needs.
const HourPlanActivities = lazyComponent(
	() => import('./views/HourPlanActivities.vue'),
	'HourPlanActivities',
)
const HourPlanEditor = lazyComponent(
	() => import('./views/HourPlanEditor.vue'),
	'HourPlanEditor',
)
const ItemAnalysisView = lazyComponent(
	() => import('./views/ItemAnalysisView.vue'),
	'ItemAnalysisView',
)
const ItemAuthorView = lazyComponent(
	() => import('./views/ItemAuthorView.vue'),
	'ItemAuthorView',
)
// engagement-gamification: the one genuine new custom view this change adds —
// the opt-in, opt-out-respecting leaderboard ranking (LeaderboardController's
// response); every other engagement object is a declarative manifest page.
const LeaderboardView = lazyComponent(
	() => import('./views/LeaderboardView.vue'),
	'LeaderboardView',
)
// nav-restructure-dashboards (supersedes ADR-044 cards-collapse): the Learning
// and People groups land on domain dashboards instead of tile-grid card pages.
const LearningPlanEditorView = lazyComponent(
	() => import('./views/LearningPlanEditorView.vue'),
	'LearningPlanEditorView',
)
const LearningRecordImportView = lazyComponent(
	() => import('./views/LearningRecordImportView.vue'),
	'LearningRecordImportView',
)
const LearningRecordShareVerifyView = lazyComponent(
	() => import('./views/LearningRecordShareVerifyView.vue'),
	'LearningRecordShareVerifyView',
)
// accessibility-conformance-statement: the toegankelijkheidsverklaring
// disclosure surface — a purpose-built read surface over the published
// AccessibilityStatement plus its linked AccessibilityLimitation rows
// (mirrors LearniqCompliance's role), reachable by every authenticated user.
const LearniqAccessibilityStatement = lazyComponent(
	() => import('./views/LearniqAccessibilityStatement.vue'),
	'LearniqAccessibilityStatement',
)
// sovereign-ai-guarantee: the AI-processing disclosure surface a school hands
// to its DPO — mirrors LearniqAccessibilityStatement's singleton, no-:id-route
// shape. Composes AiProcessingDisclosureController's server-side read with an
// inline SovereigntyPolicy editor (writes via OpenRegister's generic
// object-create/update endpoint, no bespoke write controller, per ADR-022).
const LearniqAiProcessingDisclosure = lazyComponent(
	() => import('./views/LearniqAiProcessingDisclosure.vue'),
	'LearniqAiProcessingDisclosure',
)
const DepartmentComplianceWidget = lazyComponent(
	() => import('./views/widgets/DepartmentComplianceWidget.vue'),
	'DepartmentComplianceWidget',
)
const RegulationCoverageWidget = lazyComponent(
	() => import('./views/widgets/RegulationCoverageWidget.vue'),
	'RegulationCoverageWidget',
)
const LaunchPadLinkWidget = lazyComponent(
	() => import('./views/widgets/LaunchPadLinkWidget.vue'),
	'LaunchPadLinkWidget',
)
const LearniqDashboards = lazyComponent(
	() => import('./views/LearniqDashboards.vue'),
	'LearniqDashboards',
)
const TeacherEngagementTileWidget = lazyComponent(
	() => import('./views/widgets/TeacherEngagementTileWidget.vue'),
	'TeacherEngagementTileWidget',
)
const TeacherListWidget = lazyComponent(
	() => import('./views/widgets/TeacherListWidget.vue'),
	'TeacherListWidget',
)
const AdministrationTodayWidget = lazyComponent(
	() => import('./views/widgets/AdministrationTodayWidget.vue'),
	'AdministrationTodayWidget',
)
const ManageCohortsWidget = lazyComponent(
	() => import('./views/widgets/ManageCohortsWidget.vue'),
	'ManageCohortsWidget',
)
const ManageCoursesWidget = lazyComponent(
	() => import('./views/widgets/ManageCoursesWidget.vue'),
	'ManageCoursesWidget',
)
const ManageProgrammesWidget = lazyComponent(
	() => import('./views/widgets/ManageProgrammesWidget.vue'),
	'ManageProgrammesWidget',
)
const PlannerTodayWidget = lazyComponent(
	() => import('./views/widgets/PlannerTodayWidget.vue'),
	'PlannerTodayWidget',
)
const MyMandatoryTrainingWidget = lazyComponent(
	() => import('./views/widgets/MyMandatoryTrainingWidget.vue'),
	'MyMandatoryTrainingWidget',
)
const MyProgrammeProgressWidget = lazyComponent(
	() => import('./views/widgets/MyProgrammeProgressWidget.vue'),
	'MyProgrammeProgressWidget',
)
const LessonComposer = lazyComponent(
	() => import('./views/LessonComposer.vue'),
	'LessonComposer',
)
const LessonPlayer = lazyComponent(
	() => import('./views/LessonPlayer.vue'),
	'LessonPlayer',
)
const MarkSubmissionView = lazyComponent(
	() => import('./views/MarkSubmissionView.vue'),
	'MarkSubmissionView',
)
// personal-timetable: the signed-in user's own week view over Session objects.
// assessment-course-evaluation-answer-page: a learner answers their course evaluations.
const MyEvaluationsView = lazyComponent(
	() => import('./views/MyEvaluationsView.vue'),
	'MyEvaluationsView',
)
// portable-learning-record: the three genuine new custom views this change
// adds — the learner's aggregate dashboard + export/share actions, the
// coordinator's prior-record upload + live coverage report, and the public
// verification page for a granted share's bundle. Every other
// LearningRecordExport/LearningRecordShare/LearningRecordImport screen is a
// declarative manifest index/detail page.
const MyLearningRecordView = lazyComponent(
	() => import('./views/MyLearningRecordView.vue'),
	'MyLearningRecordView',
)
const MyTimetable = lazyComponent(
	() => import('./views/MyTimetable.vue'),
	'MyTimetable',
)
const PeerReviewMarkingView = lazyComponent(
	() => import('./views/PeerReviewMarkingView.vue'),
	'PeerReviewMarkingView',
)
const GlobalSearchWidget = lazyComponent(
	() => import('./views/widgets/GlobalSearchWidget.vue'),
	'GlobalSearchWidget',
)
// eportfolio: the learner's evidence-picker portfolio builder and the
// teacher/praktijkopleider/external-assessor read-only review + grading
// surface — the two named custom views the eportfolio spec permits.
const PortfolioBuilder = lazyComponent(
	() => import('./views/PortfolioBuilder.vue'),
	'PortfolioBuilder',
)
const PortfolioReviewView = lazyComponent(
	() => import('./views/PortfolioReviewView.vue'),
	'PortfolioReviewView',
)
const ProctoringReviewQueue = lazyComponent(
	() => import('./views/ProctoringReviewQueue.vue'),
	'ProctoringReviewQueue',
)
// pupil-dossier-notes: the one genuine new custom view this change adds —
// the chronological DossierNote/BehaviourIncident/WellbeingCheckIn +
// LearningPlan/SupportRequest/DeliberationRecord merge for one learner.
const PupilDossierTimelineView = lazyComponent(
	() => import('./views/PupilDossierTimelineView.vue'),
	'PupilDossierTimelineView',
)
const QtiImportView = lazyComponent(
	() => import('./views/QtiImportView.vue'),
	'QtiImportView',
)
// report-card-composer: the rapportvergadering cohort-wide review grid
// (mirrors GradebookView's "no manifest page can render a cohort grid"
// precedent) — the ComposeReportPeriodModal dialog it hosts is imported
// directly by the view itself, not registered here (a plain component, same
// as procest's src/dialogs/*.vue shape, not a routed page).
const RapportvergaderingReviewView = lazyComponent(
	() => import('./views/RapportvergaderingReviewView.vue'),
	'RapportvergaderingReviewView',
)
const ReissueCertificatesView = lazyComponent(
	() => import('./views/ReissueCertificatesView.vue'),
	'ReissueCertificatesView',
)
const RolloverWizard = lazyComponent(
	() => import('./views/RolloverWizard.vue'),
	'RolloverWizard',
)
// timetabling-room-utilisation: the room use report under Reports.
const RoomUtilisationReport = lazyComponent(
	() => import('./views/RoomUtilisationReport.vue'),
	'RoomUtilisationReport',
)
const SelfAssessmentView = lazyComponent(
	() => import('./views/SelfAssessmentView.vue'),
	'SelfAssessmentView',
)
const SignatureView = lazyComponent(
	() => import('./views/SignatureView.vue'),
	'SignatureView',
)
const SkillsGapDashboard = lazyComponent(
	() => import('./views/SkillsGapDashboard.vue'),
	'SkillsGapDashboard',
)
// timetabling-standby-slots: the standby planning grid.
const SubjectChoicePicker = lazyComponent(
	() => import('./views/SubjectChoicePicker.vue'),
	'SubjectChoicePicker',
)
const SubmitWorkView = lazyComponent(
	() => import('./views/SubmitWorkView.vue'),
	'SubmitWorkView',
)
const TakeAssessmentView = lazyComponent(
	() => import('./views/TakeAssessmentView.vue'),
	'TakeAssessmentView',
)
// timetabling-and-substitution: the one genuine new routed custom view this
// change adds — the scheduling-coordinator's TimetableConflict review queue.
// SubstitutionModal.vue is a plain dialog imported directly by MyTimetable.vue
// (mirrors ComposeReportPeriodModal's shape), not registered here. Room,
// TimetableConflict, and ExamAccommodation index/detail pages are declarative
// manifest pages.
const TimetableConflictQueue = lazyComponent(
	() => import('./views/TimetableConflictQueue.vue'),
	'TimetableConflictQueue',
)
// timetabling-visibility-rules: other timetables within the school's policy.
const TimetableLookup = lazyComponent(
	() => import('./views/TimetableLookup.vue'),
	'TimetableLookup',
)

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
	// The lesson page's "Open self check-in" header action.
	SelfCheckInDialog: {
		kind: 'modal',
		component: SelfCheckInDialog,
		propsSchema: {
			type: 'object',
			properties: { sessionId: { type: 'string' } },
			required: ['sessionId'],
		},
	},
	// The display screen's "Address" header action.
	DisplayScreenAddressDialog: {
		kind: 'modal',
		component: DisplayScreenAddressDialog,
		propsSchema: {
			type: 'object',
			properties: { objectId: { type: 'string' } },
			required: ['objectId'],
		},
	},
	// The "Reject" row action on Aanmeldverzoeken.
	DeclineSignUpDialog: {
		kind: 'modal',
		component: DeclineSignUpDialog,
		propsSchema: {
			type: 'object',
			properties: { objectId: { type: 'string' } },
			required: ['objectId'],
		},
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
		propsSchema: {
			type: 'object',
			properties: {
				learnerId: { type: 'string' },
				audience: { type: 'string' },
			},
		},
	},
	ConferenceReportDialog: {
		kind: 'modal',
		component: ConferenceReportDialog,
		propsSchema: {
			type: 'object',
			properties: {
				conferenceSlotId: { type: 'string' },
				learnerId: { type: 'string' },
			},
		},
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
		propsSchema: {
			type: 'object',
			properties: { objectId: { type: 'string' } },
			required: ['objectId'],
		},
	},
	DossierNoteCreateDialog: {
		kind: 'modal',
		component: DossierNoteCreateDialog,
		propsSchema: {
			type: 'object',
			properties: { learnerId: { type: 'string' } },
		},
	},
	EnrolmentWithdrawDialog: {
		kind: 'modal',
		component: EnrolmentWithdrawDialog,
		propsSchema: {
			type: 'object',
			properties: { objectId: { type: 'string' } },
			required: ['objectId'],
		},
	},
	ExemptionDecisionDialog: {
		kind: 'modal',
		component: ExemptionDecisionDialog,
		propsSchema: {
			type: 'object',
			properties: { objectId: { type: 'string' } },
			required: ['objectId'],
		},
	},
	GradeEntryCreateDialog: {
		kind: 'modal',
		component: GradeEntryCreateDialog,
		propsSchema: {
			type: 'object',
			properties: { learnerId: { type: 'string' } },
		},
	},
	GroupEnrolDialog: {
		kind: 'modal',
		component: GroupEnrolDialog,
		propsSchema: {
			type: 'object',
			properties: { objectId: { type: 'string' } },
			required: ['objectId'],
		},
	},
	RegulationExemptionDecisionDialog: {
		kind: 'modal',
		component: RegulationExemptionDecisionDialog,
		propsSchema: {
			type: 'object',
			properties: { objectId: { type: 'string' } },
			required: ['objectId'],
		},
	},
	SubmissionReopenDialog: {
		kind: 'modal',
		component: SubmissionReopenDialog,
		propsSchema: {
			type: 'object',
			properties: { objectId: { type: 'string' } },
			required: ['objectId'],
		},
	},
	TeacherAvailabilityDialog: {
		kind: 'modal',
		component: TeacherAvailabilityDialog,
		propsSchema: {
			type: 'object',
			properties: { conferenceRoundId: { type: 'string' } },
			required: ['conferenceRoundId'],
		},
	},
	CheckInPage: page(CheckInPage),
	CourseCatalogue: page(CourseCatalogue),
	CohortGradebookView: page(CohortGradebookView),
	ExportRequestView: page(ExportRequestView),
	LearningPlanEditorView: page(LearningPlanEditorView),
	QtiImportView: page(QtiImportView),
	SignatureView: page(SignatureView),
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
	EnrolmentForecastView: page(EnrolmentForecastView),
	EvaluationCampaignResultsView: page(EvaluationCampaignResultsView),
	MyEvaluationsView: page(MyEvaluationsView),
	CourseQualityReport: page(CourseQualityReport),
	CurriculumCoverageMatrixView: page(CurriculumCoverageMatrixView),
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
	LearningRecordImportView: page(LearningRecordImportView),
	LearningRecordShareVerifyView: page(LearningRecordShareVerifyView),
	LessonComposer: page(LessonComposer),
	LessonPlayer: page(LessonPlayer),
	MarkSubmissionView: page(MarkSubmissionView),
	ReissueCertificatesView: page(ReissueCertificatesView),
	CoursePreviewView: page(CoursePreviewView),
	AllocateMarkersView: page(AllocateMarkersView),
	MyLearningRecordView: page(MyLearningRecordView),
	MyTimetable: page(MyTimetable),
	PeerReviewMarkingView: page(PeerReviewMarkingView),
	// The People dashboard's fast finder (learniq#4154). It searches several
	// schemas at once and classifies the query, which no built-in widget does.
	// @custom-widget-ratchet exclude the People dashboard became a declared page; its finder is the one part no built-in expresses
	GlobalSearchWidget: {
		kind: 'widget',
		component: GlobalSearchWidget,
		_note: 'Searches learner profiles and cohorts in one box and groups learners, staff and cohorts; object-table and stat read one schema each.',
	},
	PortfolioBuilder: page(PortfolioBuilder),
	PortfolioReviewView: page(PortfolioReviewView),
	ProctoringReviewQueue: page(ProctoringReviewQueue),
	PupilDossierTimelineView: page(PupilDossierTimelineView),
	RapportvergaderingReviewView: page(RapportvergaderingReviewView),
	RolloverWizard: page(RolloverWizard),
	LearniqAccessibilityStatement: page(LearniqAccessibilityStatement),
	LearniqAiProcessingDisclosure: page(LearniqAiProcessingDisclosure),
	// The compliance page's three cards (learniq#4154): the per-department roll-up and the
	// per-rule coverage each read their own endpoint, and the link opens LaunchPad.
	// @custom-widget-ratchet exclude the compliance page became a declared page; its cards read endpoints no built-in expresses
	DepartmentComplianceWidget: {
		kind: 'widget',
		component: DepartmentComplianceWidget,
		_note: 'Compliance per department, rolled up from the learners in each.',
	},
	// @custom-widget-ratchet exclude the compliance page became a declared page; its cards read endpoints no built-in expresses
	RegulationCoverageWidget: {
		kind: 'widget',
		component: RegulationCoverageWidget,
		_note: 'Every active regulation\'s coverage next to each other, filterable by department.',
	},
	// @custom-widget-ratchet exclude the compliance page header action is a button to another app, which no built-in widget expresses
	LaunchPadLinkWidget: {
		kind: 'widget',
		component: LaunchPadLinkWidget,
		_note: 'A button that opens LaunchPad in a new tab for heavier compliance analytics.',
	},
	LearniqDashboards: page(LearniqDashboards),
	// One engagement tile of the teacher dashboard (learniq#4154).
	// @custom-widget-ratchet exclude a group teacher's tile counts only their own pupils, which a declared stat source cannot name
	TeacherEngagementTileWidget: {
		kind: 'widget',
		component: TeacherEngagementTileWidget,
		_note: 'The teacher\'s average engagement score or open engagement flags, counting only a group teacher\'s own pupils.',
	},
	// One list of the teacher dashboard (learniq#4154), for the teacher page once it is declared.
	// @custom-widget-ratchet exclude a group teacher's list narrows to the groups they teach, which no built-in list filter expresses
	TeacherListWidget: {
		kind: 'widget',
		component: TeacherListWidget,
		_note: 'A teacher dashboard list (courses, assignments, sessions to mark or cohorts), narrowed to a group teacher\'s own groups.',
	},
	// The admin dashboard's cards (learniq#4154), declared on the admin dashboard page.
	// @custom-widget-ratchet exclude the admin dashboard became a declared page; this card reads data no built-in widget expresses
	AdministrationTodayWidget: {
		kind: 'widget',
		component: AdministrationTodayWidget,
		_note: 'The administration\'s Today: the registration list that asks for attention, certificates to issue, expiring ones and coming exams.',
	},
	// @custom-widget-ratchet exclude the admin dashboard became a declared page; this card reads data no built-in widget expresses
	ManageCohortsWidget: {
		kind: 'widget',
		component: ManageCohortsWidget,
		_note: 'The cohorts list of the admin dashboard, with a link to the cohorts index.',
	},
	// @custom-widget-ratchet exclude the admin dashboard became a declared page; this card reads data no built-in widget expresses
	ManageCoursesWidget: {
		kind: 'widget',
		component: ManageCoursesWidget,
		_note: 'The courses list of the admin dashboard, with a link to the courses index.',
	},
	// @custom-widget-ratchet exclude the admin dashboard became a declared page; this card reads data no built-in widget expresses
	ManageProgrammesWidget: {
		kind: 'widget',
		component: ManageProgrammesWidget,
		_note: 'The programmes list of the admin dashboard, with a link to the programmes index.',
	},
	// @custom-widget-ratchet exclude the admin dashboard became a declared page; this card reads data no built-in widget expresses
	PlannerTodayWidget: {
		kind: 'widget',
		component: PlannerTodayWidget,
		_note: 'The planner\'s Today: course days that ask for a decision, days to confirm and the coming occupancy.',
	},
	// The learner home's two cards (learniq#4154). Each reads its own endpoint
	// (mandatory obligations, programme progress), which no built-in widget does.
	// @custom-widget-ratchet exclude the learner home became a declared page; its two cards read endpoints no built-in expresses
	MyMandatoryTrainingWidget: {
		kind: 'widget',
		component: MyMandatoryTrainingWidget,
		_note: 'The signed-in learner\'s mandatory training obligations with their deadlines.',
	},
	// @custom-widget-ratchet exclude the learner home became a declared page; its two cards read endpoints no built-in expresses
	MyProgrammeProgressWidget: {
		kind: 'widget',
		component: MyProgrammeProgressWidget,
		_note: 'Progress through each programme the learner is enrolled in; mandatory courses counted, optional ones apart.',
	},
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
		_note: "The conversation with the guardians on LearnerProfileDetail: the newest messages the reader takes part in, read through portaliq's staff messaging by /api/pupils/{learnerId}/conversation in CnConversationThread, with a reply box for a participant.",
	},
	ExcuseRequestSeen: {
		kind: 'section',
		component: ExcuseRequestSeen,
		_note: "The seen line on ExcuseRequestDetail: opening the report posts to /api/attendance/excuse-requests/{id}/seen, which stamps a group teacher's first look (never the lifecycle), and shows who saw it and when. Empty until someone has seen it, and for a reader the server refuses.",
	},
	ExamCaseDecisions: {
		kind: 'section',
		component: ExamCaseDecisions,
		_note: 'The decision forms on ExemptionCaseDetail and FraudCaseDetail: start the assessment, grant or reject with a rationale, schedule and hold the hearing, decide with a verdict and sanction, dismiss, and withdraw an exemption request. The forms render for the exam board only; withdrawing is open to staff too.',
	},
	CredentialWalletOffer: {
		kind: 'section',
		component: CredentialWalletOffer,
		_note: "The holder's wallet block on CredentialDetail: the open offer as a QR code with its link, the claim date, or a sentence. Only the holder (learnerUserId) sees it.",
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
