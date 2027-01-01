// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The structure profile (openspec/changes/archive/2026-11-21-simple-structure-profile): two menus
// built from one manifest, the simple one by default.
//
// 🔴 BOTH MENUS ARE BUILT, NOT READ. Every check below builds the manifest
// with the library's own buildManifest() and evaluates each `visibleIf` with
// the library's own evaluator, per role, the way src/main.js and CnAppNav do.
// A check that read the layout file would pass while a group swallowed an
// entry or a gate hid it.
//
// What this file holds still:
//   1. the full profile is EXACTLY the plain manifest build (nothing moved);
//   2. both profiles hold the same pages;
//   3. the simple menu is flat, captioned and at most ten entries per role;
//   4. a gate written in the simple file only narrows, never widens;
//   5. NO-LOSS, per role: every page the full menu offers a role is one step
//      away in the simple one, or is named in KNOWN_UNLINKED below. That list
//      is exact in both directions, so it cannot grow or shrink unnoticed.
//
// Run by `npm run check:structure-profile`, which `check:specs` (a CI
// frontend check) calls.
//
// @spec openspec/specs/navigation/spec.md

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { passesContextPredicates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/visibleIfContext.js'
import {
	loadMenuStructure,
	saveMenuStructure,
} from '../../src/services/menuStructureSetting.js'
import { applyReportCardGates } from '../../src/utils/reportCardGates.js'
import {
	applyPageDefaults,
	applyPageOverlay,
	buildProfiledManifest,
	navTheming,
	resolveStructureProfile,
	STRUCTURE_FULL,
	STRUCTURE_SETTING,
	STRUCTURE_SIMPLE,
} from '../../src/utils/structureProfile.js'
import { buildWorkspaceRuntime } from '../../src/utils/workspaceRuntime.js'

const root = new URL('../../', import.meta.url)
const readText = (path) => readFileSync(new URL(path, root), 'utf8')
const readJson = (path) => JSON.parse(readText(path))

const BASE = readJson('src/manifest.json')
const FULL = readJson('src/menu-layout.json')
const SIMPLE = readJson('src/menu-layout.simple.json')
const FRAGMENTS = readdirSync(new URL('src/manifest.d/', root))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src/manifest.d/' + name))

/** Every role DashboardRoleService::resolvePrimaryRole() can emit. */
const ROLES = [
	'admin',
	'compliance-officer',
	'hr',
	'administration-manager',
	'team-lead',
	'coordinator',
	'instructor',
	'confidential-counsellor',
	'guardian',
	'learner',
]

/** An install that never chose a segment: every segment gate passes. */
const NEVER = { segment: 'corporate', chosen: null }
/** The states after an admin chose a segment in the wizard. */
const CHOSEN = ['corporate', 'training', 'po', 'vo', 'mbo', 'he'].map((code) => ({
	segment: code,
	chosen: code,
}))

/**
 * The dashboard views a role may open, as DashboardRoleService::resolveViews()
 * answers them.
 *
 * @param {string} role The primary role.
 * @return {Array<string>} The views.
 */
function viewsOf(role) {
	if (role === 'admin') {
		return ['admin', 'teacher', 'student']
	}
	const views = []
	if (['hr', 'compliance-officer'].includes(role)) {
		views.push('admin')
	}
	if (
		[
			'administration-manager',
			'team-lead',
			'coordinator',
			'instructor',
		].includes(role)
	) {
		views.push('teacher')
	}
	views.push('student')
	return views
}

/**
 * Build one profile for one signed-in user, as src/main.js does.
 *
 * @param {object} layout The profile file.
 * @param {string} role The primary role.
 * @param {{segment: string, chosen: (string|null)}} state The workspace state.
 * @param {{counsellor?: boolean, manager?: boolean}} flags The two per-user flags.
 * @return {object} The built manifest, Reports cards filtered.
 */
function build(layout, role, state = NEVER, flags = {}) {
	const base = structuredClone(BASE)
	const views = viewsOf(role)
	base.runtime = {
		user: {
			primaryRole: role,
			canAdminDashboard: views.includes('admin'),
			canTeachDashboard: views.includes('teacher'),
			canLearnDashboard: views.includes('student'),
			isConfidentialCounsellor:
				role === 'confidential-counsellor' || flags.counsellor === true,
			managesLearners: flags.manager === true,
		},
		workspace: buildWorkspaceRuntime(undefined, state.segment, state.chosen),
	}
	return applyReportCardGates(
		buildProfiledManifest({
			buildManifest,
			base,
			fragments: structuredClone(FRAGMENTS),
			profileFile: structuredClone(layout),
			passes: passesContextPredicates,
		}),
	)
}

/** An overlay that adds header actions to a page, not links. */
function isActionOverlay(overlay) {
	return (
		!!overlay.configAppend
		&& Object.keys(overlay.configAppend).every((key) => key === 'headerActions')
	)
}
/** The overlays that only append links: header links on lists, cards on Reports. */
const LINK_OVERLAYS = SIMPLE.pages.filter(
	(overlay) => overlay.configAppend && !isActionOverlay(overlay),
)
/** The overlays that add a header action (Report a concern on the pupil). */
const ACTION_OVERLAYS = SIMPLE.pages.filter(isActionOverlay)
/** The overlay that turns the page at `/` into the Today dashboard. */
const TODAY = SIMPLE.pages.find(
	(overlay) => overlay.id === 'Dashboard' && overlay.page,
)
/**
 * One view of the Today role choice: its layout and the widgets it places.
 *
 * @param {string} id The view id.
 * @return {{widgets: Array<object>, layout: Array<object>}} The view.
 */
function todayView(id) {
	const layout = TODAY.config.views.find((view) => view.id === id).layout
	const placed = new Set(layout.map((item) => item.widgetId))
	return { widgets: TODAY.config.widgets.filter((widget) => placed.has(widget.id)), layout }
}
/** The head's view of Today: the first card and her tiles right under it (board vaartveld/LqRoleC). */
const SCHOOL = todayView('school')
/** The Docent view of Today: the grid LqDashboard draws. */
const TEACHER = todayView('teacher')
/** The Mentor view of Today: the signals of the pupils the reader mentors. */
const MENTOR = todayView('mentor')
/** The BPV-begeleider view of Today: her students, visits and hours (bpv-coach-today-and-placement-board T5). */
const BPV = todayView('bpv')
/** The roles that get Report a concern as a button on their start page. */
const CONCERN_ROLES = ['learner', 'guardian']
/** The roles the Today dashboard is for. */
const TODAY_ROLES = ['instructor', 'coordinator', 'administration-manager', 'team-lead', 'admin']

function flat(items) {
	return items.flatMap((item) => [item, ...flat(item.children || [])])
}
const sectionOf = (item) => item.section ?? 'main'
const isCaption = (item) => item.type === 'caption'
function shown(manifest) {
	return flat(manifest.menu).filter((item) =>
		passesContextPredicates(item.visibleIf, manifest.runtime),
	)
}
function mainOf(manifest) {
	return shown(manifest).filter(
		(item) => sectionOf(item) === 'main' && !isCaption(item),
	)
}

/**
 * Pages a custom dashboard links from lists its own component declares. The
 * manifest cannot see them, so they are named here and checked against the
 * component source in a test below.
 */
const COMPONENT_LINKS = {}

/**
 * The route name behind a widget's `route`, which is a name or `{ name, query }`.
 *
 * @param {(string|object|undefined)} route The route.
 * @return {(string|undefined)} The route name.
 */
function routeName(route) {
	return typeof route === 'string' ? route : route?.name
}

/**
 * The First today rules each primary role on Today reads, as
 * lib/Service/Today/FirstTodayRules::roleFor() and inView() resolve them: a
 * teacher is the group or the subject teacher by school kind and reads the
 * mentor's rules in the Mentor view.
 */
const FIRST_TODAY_RULES = {
	instructor: [
		'register-not-filled', 'bookings-to-confirm', 'nearing-limit',
		'lesson-register-open', 'missing-hand-ins',
		'unauthorised-absence', 'mentor-talks-closing',
		'placement-without-company', 'visit-without-date', 'hours-waiting',
	],
	coordinator: ['plan-ending', 'signal-not-taken-up'],
	'administration-manager': ['leave-past-half', 'over-limit-not-reported', 'registers-not-filled-at-930'],
	'team-lead': ['leave-past-half', 'over-limit-not-reported', 'registers-not-filled-at-930'],
	admin: ['leave-past-half', 'over-limit-not-reported', 'registers-not-filled-at-930'],
	// The exam committee's own Today (exam-committee-today-and-keuzedelen T3), in a school only.
	'compliance-officer': ['objection-past-half', 'results-waiting'],
}

/**
 * The pages the First today card can open for a primary role: the page of
 * each of its rules in lib/Service/Today/first-today-pages.json, which the
 * server answers as `page` and the card's action opens as `@subject.page`.
 *
 * @param {string} role The primary role.
 * @return {Array<string>} The page ids.
 */
function firstTodayPages(role) {
	const pages = readJson('lib/Service/Today/first-today-pages.json')
	return (FIRST_TODAY_RULES[role] || []).map((rule) => {
		assert.equal(typeof pages[rule], 'string', `${rule} has no page`)
		return pages[rule]
	})
}

/**
 * The pages a dashboard's tiles and cards open: a tile's `route` and a
 * banner's action routes.
 *
 * @param {object} page A built page.
 * @return {Array<string>} The route names.
 */
function dashboardLinks(page) {
	const names = []
	for (const widget of page.config?.widgets || []) {
		names.push(routeName(widget.content?.route))
		for (const action of widget.content?.actions || []) {
			names.push(routeName(action.route))
		}
	}
	// A widget's header link on a view of the page ('All assignments' on Marking).
	for (const view of page.config?.views || []) {
		for (const item of view.layout || []) {
			names.push(routeName(item.headerLink?.route))
		}
	}
	return names.filter(Boolean)
}

/**
 * Every page id a signed-in user reaches in at most one step from the menu:
 * the entries they see, plus the cards, header links and lists on the pages
 * those entries open.
 *
 * @param {object} manifest A built manifest with `runtime`.
 * @return {Set<string>} The page ids.
 */
function reachable(manifest) {
	const reach = new Set(
		shown(manifest)
			.map((item) => item.route)
			.filter(Boolean),
	)
	for (const route of [...reach]) {
		const page = manifest.pages.find((candidate) => candidate.id === route)
		if (!page) {
			continue
		}
		for (const widget of page.config?.widgets || []) {
			for (const entry of widget.content?.entries || []) {
				if (passesContextPredicates(entry.visibleIf, manifest.runtime)) {
					reach.add(entry.route)
				}
			}
		}
		// Reports cards were filtered by applyReportCardGates() in build().
		for (const card of page.config?.cards || []) {
			reach.add(card.route)
		}
		for (const action of page.config?.headerActions || []) {
			if (action.handler === 'navigate' && action.route) {
				reach.add(action.route)
			}
			if (action.type === 'open-page' && action.target) {
				reach.add(action.target)
			}
		}
		for (const name of dashboardLinks(page)) {
			reach.add(name)
		}
		// A declared list's "View all" opens its index page (PeopleDashboard).
		for (const widget of page.config?.widgets || []) {
			const viewAll = routeName(widget.content?.viewAllRoute)
			if (widget.type === 'object-table' && viewAll) {
				reach.add(viewAll)
			}
		}
		for (const linked of COMPONENT_LINKS[route]?.pages || []) {
			reach.add(linked)
		}
	}
	return reach
}

/**
 * The full-menu entries a role sees whose page the simple profile does not
 * put within one step for that role.
 *
 * @param {string} role The primary role.
 * @return {Array<string>} Their ids, sorted.
 */
function unlinkedFor(role) {
	const full = build(FULL, role)
	const reach = reachable(build(SIMPLE, role))
	return shown(full)
		.filter((item) => item.route && !reach.has(item.route))
		.map((item) => item.id)
		.sort()
}

/**
 * WHAT THE SIMPLE MENU DOES NOT LINK YET, per role.
 *
 * Each id is an entry of the full menu that this role sees there and that no
 * simple menu entry, card, header link or list puts within one step. The
 * pages are still routable and the full menu still offers them; what is
 * missing is a door in the simple one. They wait for the link-cards hub page
 * (three hubs would empty this list: planning, admissions, my learning).
 *
 * The list is EXACT. An entry that becomes linked must be taken out here, and
 * a new unlinked entry must be put in, or the test fails. That is the point:
 * the list is the record of what a role loses, and it may not drift.
 */
/**
 * Report a concern left the simple menu for an action on the pupil's page
 * (Ruben, 7 October 2026). Its page keeps its address, but no simple entry
 * links it any more, so every role that saw it in the full menu loses that
 * door. A pupil or a guardian has no pupil page of someone else to start
 * from: their way in is the address /report-a-concern alone.
 */
const CONCERN = ['ReportConcernMenu']
const PLANNING = [
	'ElectiveOffersMenu',
	'ExamSittingsMenu',
	'InvigilatorAssignmentsMenu',
	'InvigilatorAvailabilityMenu',
]
/**
 * The teaching doors an administrator and the administration lose: the boards
 * draw their sidebar as hr's (specs/navigation, "The sidebar shows the items
 * drawn for the signed-in role"), so Lessons, Grades, Progress and Timetables
 * are no longer in their simple menu.
 */
const TEACHING = [
	'Assessments',
	'CareTeamOverviewMenu',
	'Courses',
	'Curriculum',
	'Grades',
	'GroupLearning',
	'GroupProgress',
	'ImportedCoursesMenu',
	'LearningPlans',
	'ReportCardsMenu',
	'TimetablesMenu',
]
/**
 * The session lists of today and this week were opened by the Lessons today
 * and Lessons this week counters on Today. Board vaartveld/LqToday draws To
 * mark and Reported absent in their place (4 December 2026), so a role whose
 * simple menu has no Lessons loses those two doors; My lessons today and the
 * week timetable stay.
 */
const SESSION_LISTS = ['SessionsThisWeekMenu', 'SessionsTodayMenu']
const KNOWN_UNLINKED = {
	admin: [
		...CONCERN,
		...SESSION_LISTS,
		// ExamSittings is linked from the compliance landing (exam-committee-today-and-keuzedelen T3).
		...PLANNING.filter((id) => id !== 'ExamSittingsMenu'),
		...TEACHING,
		'AdmissionsReviewBoardMenu',
		'BehaviourIncidentsMenu',
		'BookConferenceSlotsMenu',
		'CheckInMenu',
		'ConferenceScheduleBoardMenu',
		'CourseDaysMenu',
		'CourseParticipantsMenu',
		'InvoicesNeedingAttentionMenu',
		'DossierNotesMenu',
		'ExamAccommodationsMenu',
		'ExamRegistrationsMenu',
		'FirstAidIncidentsMenu',
		'GradeCorrectionsMenu',
		'GroupPlans',
		'HourPlanActivitiesMenu',
		'ImportExportToolsMenu',
		'MyElectivesMenu',
		'MyEvaluationsMenu',
		'MyWorkGroupsMenu',
		'PermissionRequestsMenu',
		// The compliance copy of the proctoring page: admin is in every role gate (dashboard spec).
		'ProctoringReviewComplianceMenu',
		'ProctoringReviewMenu',
		'RegulationExemptionsMenu',
		'SchoolActivitiesMenu',
		'SchoolAdviezenMenu',
		'SchoolEventsMenu',
		'StandbyPlanningMenu',
		'SubjectChoicePickerMenu',
		'SubjectChoicesMenu',
		'SupportRequests',
		'TeacherAvailabilitiesMenu',
		'TimetableConflictQueueMenu',
		'TrajectoriesMenu',
		'WellbeingCheckInsMenu',
	],
	'compliance-officer': [
		...CONCERN,
		'AbsenceReportsComplianceMenu',
		'DashboardAdmin',
		'DashboardStudent',
		'ProctoringReviewComplianceMenu',
	],
	hr: [...CONCERN, 'DashboardAdmin', 'DashboardStudent'],
	'administration-manager': [
		...CONCERN,
		...SESSION_LISTS,
		...PLANNING,
		...TEACHING,
		'AdmissionsReviewBoardMenu',
		'ConferenceScheduleBoardMenu',
		'CourseDaysMenu',
		'CourseParticipantsMenu',
		'InvoicesNeedingAttentionMenu',
		'DossierReviewsMenu',
		'ExamAccommodationsMenu',
		'ExamRegistrationsMenu',
		'ExchangeJobsMenu',
		'ExchangeRejectionsMenu',
		'GradeCorrectionsMenu',
		'GroupPlans',
		'ImportExportToolsMenu',
		'PermissionRequestsMenu',
		'SchoolAdviezenMenu',
		'SchoolEventsMenu',
		'StandbyPlanningMenu',
		'SubjectChoicesMenu',
		'SupportRequests',
		'TeacherAvailabilitiesMenu',
		'TeldatumChecksMenu',
		'TrajectoriesMenu',
	],
	'team-lead': [
		...CONCERN,
		...PLANNING,
		'ConferenceScheduleBoardMenu',
		'GradeCorrectionsMenu',
		'PermissionRequestsMenu',
		'SchoolActivitiesMenu',
		'SchoolEventsMenu',
		// Opened from his Today (board vaartveld/LqRoleC): Lessons cancelled today.
		'SessionsTodayMenu',
	],
	coordinator: [
		...CONCERN,
		...PLANNING,
		'AdmissionsReviewBoardMenu',
		'CatalogueMenu',
		'CourseDaysMenu',
		'CourseParticipantsMenu',
		'ExamAccommodationsMenu',
		'ExamRegistrationsMenu',
		'GroupPeople',
		'HourPlanActivitiesMenu',
		'MyLearningRecordMenu',
		'PermissionRequestsMenu',
		'SchoolActivitiesMenu',
		'SchoolAdviezenMenu',
		'SchoolEventsMenu',
		'StandbyPlanningMenu',
		'SubjectChoicePickerMenu',
		'SubjectChoicesMenu',
		'TeacherAvailabilitiesMenu',
		'TimetableConflictQueueMenu',
	],
	instructor: [
		...CONCERN,
		...PLANNING,
		'CatalogueMenu',
		'GroupPeople',
		'HourPlanActivitiesMenu',
		'MyLearningRecordMenu',
		'PermissionRequestsMenu',
		'ProctoringReviewMenu',
		'SchoolActivitiesMenu',
		'SubjectChoicesMenu',
		'TeacherAvailabilitiesMenu',
		'TimetablesMenu',
	],
	'confidential-counsellor': [...CONCERN, 'DashboardStudent'],
	guardian: [...CONCERN, 'DashboardStudent'],
	learner: [
		...CONCERN,
		'BookConferenceSlotsMenu',
		'DashboardStudent',
		'TimetablesMenu',
	],
}

/** The simple main menu, in order, captions included. */
const SIMPLE_MAIN_ORDER = [
	'Dashboard',
	'GroupMyLearning',
	'GroupsSimple',
	'TeachingCaption',
	'MyTimetableMenu',
	'TimetablesMenu',
	'GroupLearning',
	'GradesSimple',
	'CatalogueMenu',
	'MyLearningRecordMenu',
	'CheckInMenu',
	'MyWorkGroupsMenu',
	'MyEvaluationsMenu',
	'MyElectivesMenu',
	'SubjectChoicePickerSimple',
	'BookConversationSimple',
	'LearnersCaption',
	'LearnersSimple',
	'AttendanceSimple',
	'GroupProgress',
	'CareSimple',
	'GroupPeople',
	'GroupCompliance',
	'TeamLeadSignUpRequestsMenu',
	'ManagerSignUpRequestsMenu',
	'RegulationExemptionsMenu',
	'RequestExemptionMenu',
	'ConfidentialNotesMenu',
	'ConcernReportsMenu',
]

/** What each role sees in the simple main menu on an install that never chose a segment. */
const SIMPLE_MAIN_BY_ROLE = {
	instructor: [
		'Dashboard',
		'GroupMyLearning',
		'GroupsSimple',
		'MyTimetableMenu',
		'GroupLearning',
		'GradesSimple',
		'LearnersSimple',
		'AttendanceSimple',
		'GroupProgress',
		'CareSimple',
	],
	coordinator: [
		'Dashboard',
		'GroupMyLearning',
		'GroupsSimple',
		'MyTimetableMenu',
		'TimetablesMenu',
		'GroupLearning',
		'LearnersSimple',
		'AttendanceSimple',
		'GroupProgress',
		'CareSimple',
	],
	'administration-manager': [
		'Dashboard',
		'GroupMyLearning',
		'MyTimetableMenu',
		'CatalogueMenu',
		'MyLearningRecordMenu',
		'LearnersSimple',
		'AttendanceSimple',
		'GroupPeople',
	],
	learner: [
		'Dashboard',
		'GroupMyLearning',
		'MyTimetableMenu',
		'CatalogueMenu',
		'MyLearningRecordMenu',
		'CheckInMenu',
		'MyWorkGroupsMenu',
		'MyEvaluationsMenu',
		'MyElectivesMenu',
		'SubjectChoicePickerSimple',
	],
	guardian: [
		'Dashboard',
		'GroupMyLearning',
		'MyTimetableMenu',
		'MyLearningRecordMenu',
		'SubjectChoicePickerSimple',
		'BookConversationSimple',
	],
	admin: [
		'Dashboard',
		'GroupMyLearning',
		'MyTimetableMenu',
		'CatalogueMenu',
		'MyLearningRecordMenu',
		'LearnersSimple',
		'AttendanceSimple',
		'GroupPeople',
		'GroupCompliance',
		'TeamLeadSignUpRequestsMenu',
	],
}

/** The one page that gains a menu entry it never had. Everything else mirrors the full menu. */
const NEW_DOORS = ['Cohorts']

// @spec openspec/specs/navigation/spec.md#scenario-the-full-structure-is-unchanged
test('the full profile is exactly the plain manifest build', () => {
	const plain = buildManifest(
		structuredClone(BASE),
		structuredClone(FRAGMENTS),
		structuredClone(FULL),
	)
	const profiled = buildProfiledManifest({
		buildManifest,
		base: structuredClone(BASE),
		fragments: structuredClone(FRAGMENTS),
		profileFile: structuredClone(FULL),
	})
	// The one difference: every index page that did not choose keeps the
	// plain header row it had before nextcloud-vue 2.62.0 gave every header a
	// sort and filter control (menu-layout.json pageDefaults).
	assert.deepEqual(profiled, applyPageDefaults(plain, FULL.pageDefaults))
	assert.deepEqual(FULL.pageDefaults, { index: { headerFilters: false } })
	assert.equal(SIMPLE.pageDefaults, undefined)
	for (const page of plain.pages) {
		const now = profiled.pages.find((item) => item.id === page.id)
		const held =
			page.type === 'index' && page.config?.headerFilters === undefined
		assert.deepEqual(
			now,
			held
				? { ...page, config: { ...page.config, headerFilters: false } }
				: page,
			page.id,
		)
	}

	// The measured size of today's menu. A change here is a change to the
	// full menu, which this profile work must never make.
	const entries = flat(plain.menu)
	const count = (section) =>
		entries.filter((item) => sectionOf(item) === section).length
	// 111 since proctoring-flag-review-page added the Proctoring review entry
	// under Learning and its twin under Compliance; 112 with Course days
	// (training-provider-course-days); 113 since permission-slips added the
	// Permission slips entry at the top level, beside the School calendar;
	// 114 with Leave to decide under People (leave-requests-decided-by-the-school);
	// 115 with Participants (training-provider-course-days T7); 116 since
	// ai-disclosure-for-every-user added the AI processing disclosure to the
	// footer for every signed-in user (footer 2 -> 3).
	// 117 with Exam registrations (exam-registration-and-certificate-issue);
	// 118 since school-activities-staff-side added Activities at the top
	// level, beside the School calendar and Permission slips; 119 with
	// Invoices needing attention (academy-invoices-on-the-portal T3).
	assert.equal(entries.length, 119)
	// 29 top-level items: the AI disclosure and Activities are two of them.
	assert.equal(plain.menu.length, 29)
	// 106 in main: Course days, Permission slips, Leave to decide and
	// Participants each added one; 108 with Exam registrations and Activities;
	// 109 with Invoices needing attention. Footer 4 and settings 6 since
	// Features & roadmap stays in the footer (ADR-114 Decision 1).
	assert.deepEqual(
		[count('main'), count('footer'), count('settings')],
		[109, 4, 6],
	)
	// 347 since the four unreached pages (BulkEnrol, CohortTimetable,
	// MarkAttendanceView, SubmitExcuseModal) became actions; 348 with
	// SignUpRequests (Aanmeldverzoeken); 349 with MyGrades (LqLearnerGrades); 348 once
	// MyGrades became the learner lens of GradeEntries; 349 with
	// AttendanceNearingLimit (attendance-warns-before-the-threshold); 350 with
	// CourseDays (training-provider-course-days); 352 with the permission-slips
	// list and detail; 353 with GroupPupils (learner-list-and-page-follow-the-boards, LqList);
	// 355 with LeaveRequests and LeaveRequestDetail (leave-requests-decided-by-the-school);
	// 356 with company visits (bpv-coach-today-and-placement-board; its placement
	// board is a view mode of BpvPlacements, not a page); 358 with
	// CourseParticipants and CourseParticipantDetail (training-provider-course-days T7).
	// One more with ExamRegistrations (exam-registration-and-certificate-issue);
	// 361 with SchoolActivities (school-activities-staff-side); 363 with
	// ExamObjections and ExamObjectionDetail (exam-committee-today-and-keuzedelen T3);
	// 364 with InvoicesNeedingAttention (academy-invoices-on-the-portal T3);
	// 363 once the screen address page became a dialog (secret-address-card).
	assert.equal(plain.pages.length, 363)
})

test('menu-layout.json holds no profile key, so the full profile cannot gain an overlay', () => {
	assert.equal(FULL.menu, undefined)
	assert.equal(FULL.pages, undefined)
})

// @spec openspec/specs/navigation/spec.md#scenario-every-page-keeps-its-route
// @spec openspec/specs/navigation/spec.md#scenario-an-overlay-only-appends
test('both profiles hold the same pages, and an overlay only appends', () => {
	// Compared without the full profile's pageDefaults, which hold back a
	// library default the simple profile takes (tested above).
	const full = build({ ...FULL, pageDefaults: undefined }, 'admin')
	const simple = build(SIMPLE, 'admin')
	assert.deepEqual(
		simple.pages.map((page) => page.id),
		full.pages.map((page) => page.id),
	)
	const overlaid = new Set(
		[...LINK_OVERLAYS, ...ACTION_OVERLAYS].map((overlay) => overlay.id),
	)
	for (const [index, page] of full.pages.entries()) {
		const twin = simple.pages[index]
		if (page.id === TODAY.id) {
			// The Today dashboard changes the page's kind for the roles it is
			// for. Its own tests are further down; the address must not move.
			assert.equal(twin.route, page.route)
			continue
		}
		if (!overlaid.has(page.id)) {
			assert.deepEqual(twin, page, `${page.id} differs with no overlay`)
			continue
		}
		assert.equal(twin.route, page.route)
		assert.equal(twin.type, page.type)
		for (const key of Object.keys(twin.config)) {
			const before = page.config[key]
			const after = twin.config[key]
			if (Array.isArray(after) && after.length !== (before || []).length) {
				assert.deepEqual(
					after.slice(0, (before || []).length),
					before || [],
					`${page.id}.${key}: an overlay changed an existing item`,
				)
			} else {
				assert.deepEqual(after, before, `${page.id}.${key} changed`)
			}
		}
	}
})

test('every overlay names a page, and every link in it names a page', () => {
	const full = build(FULL, 'admin')
	const pageIds = new Set(full.pages.map((page) => page.id))
	for (const overlay of LINK_OVERLAYS) {
		const page = full.pages.find((candidate) => candidate.id === overlay.id)
		assert.ok(page, `overlay names no page: ${overlay.id}`)
		assert.deepEqual(Object.keys(overlay).sort(), ['configAppend', 'id'])
		for (const [key, items] of Object.entries(overlay.configAppend)) {
			const existing = new Set((page.config[key] || []).map((item) => item.id))
			for (const item of items) {
				assert.ok(pageIds.has(item.route), `${overlay.id}: ${item.route}`)
				assert.ok(
					!existing.has(item.id),
					`${overlay.id}: id ${item.id} taken`,
				)
				assert.ok(item.label && item.icon, `${overlay.id}: ${item.id}`)
				if (key === 'headerActions') {
					assert.equal(item.handler, 'navigate')
					assert.equal(page.type, 'index', `${overlay.id} is not a list`)
				}
				if (key === 'cards') {
					assert.ok(
						Object.hasOwn(page.config.categories, item.category),
						`${overlay.id}: category ${item.category}`,
					)
					assert.ok(item.description, `${overlay.id}: ${item.id}`)
				}
			}
		}
	}
})

test('the simple profile has no relocations key, and repeats what the full one retires', () => {
	// Any relocations object, even an empty one, makes the library drop the
	// captions: they have no route, href, action or children.
	assert.equal(Object.hasOwn(SIMPLE, 'relocations'), false)
	for (const id of FULL.removals) {
		assert.ok(SIMPLE.removals.includes(id), `removal not repeated: ${id}`)
	}
	for (const id of FULL.settingsSection) {
		assert.ok(SIMPLE.settingsSection.includes(id), `settings: ${id}`)
	}
})

test('the simple menu is flat, in order, and under two captions', () => {
	const simple = build(SIMPLE, 'admin')
	for (const item of simple.menu) {
		assert.ok(
			!Array.isArray(item.children) || item.children.length === 0,
			`${item.id} still has children`,
		)
	}
	const main = simple.menu
		.filter((item) => sectionOf(item) === 'main')
		.sort((a, b) => a.order - b.order)
	assert.deepEqual(
		main.map((item) => item.id),
		SIMPLE_MAIN_ORDER,
	)
	assert.deepEqual(
		main.filter(isCaption).map((item) => item.label),
		// LqDashboard: Today, My learning and Groups sit at the top with no
		// caption above them; the captions read Onderwijs and Leerlingen.
		['Learning', 'Learners'],
	)
	const orders = main.map((item) => item.order)
	assert.equal(new Set(orders).size, orders.length, 'two entries share an order')
})

// @spec openspec/specs/navigation/spec.md#scenario-a-teacher-sees-the-top-block-and-two-groups
// @spec openspec/specs/navigation/spec.md#scenario-the-teachers-onderwijs-group-has-no-sub-items
// @spec openspec/specs/navigation/spec.md#scenario-the-teachers-leerlingen-group-has-no-sub-items
// @spec openspec/specs/navigation/spec.md#scenario-a-teachers-sidebar-holds-ten-items-in-three-blocks
// @spec openspec/specs/navigation/spec.md#scenario-a-teacher-sees-the-teachers-ten
test('each role sees its own menu', () => {
	for (const [role, expected] of Object.entries(SIMPLE_MAIN_BY_ROLE)) {
		const ids = mainOf(build(SIMPLE, role))
			.sort((a, b) => a.order - b.order)
			.map((item) => item.id)
		assert.deepEqual(ids, expected, role)
	}
})

test('a team lead finds Export course package in the settings foldout of the simple menu', () => {
	// course-management 'A team lead opens the export screen': in the simple
	// profile the course-package tools live in the settings foldout (gear),
	// not in the main menu, so a team lead's main menu stays short.
	const settingsIds = (role) => shown(build(SIMPLE, role))
		.filter((item) => sectionOf(item) === 'settings' && !isCaption(item))
		.map((item) => item.id)
	assert.ok(settingsIds('team-lead').includes('CoursePackageExportMenu'), 'team-lead')
	assert.ok(settingsIds('instructor').includes('CoursePackageExportMenu'), 'instructor')
	assert.ok(!mainOf(build(SIMPLE, 'team-lead')).some((item) => item.id === 'CoursePackageExportMenu'))
	assert.ok(!settingsIds('learner').includes('CoursePackageExportMenu'), 'learner')
})

// @spec openspec/specs/navigation/spec.md#scenario-no-role-goes-over-the-ceiling-in-any-segment
test('no role gets more than ten main entries, an administrator twelve, a flag two more', () => {
	for (const state of [NEVER, ...CHOSEN]) {
		for (const role of ROLES) {
			const ceiling = role === 'admin' ? 12 : 10
			const where = `${role} in ${state.chosen ?? 'no segment chosen'}`
			const plain = mainOf(build(SIMPLE, role, state)).length
			assert.ok(plain <= ceiling, `${where}: ${plain}`)
			assert.ok(
				plain >= 4,
				`${where}: only ${plain}, the menu is nearly empty`,
			)
			for (const flags of [{ counsellor: true }, { manager: true }]) {
				const flagged = mainOf(build(SIMPLE, role, state, flags)).length
				assert.ok(
					flagged <= ceiling + 2,
					`${where} ${JSON.stringify(flags)}`,
				)
			}
		}
	}
})

test('every simple entry has a label, a registered icon and a page', () => {
	const simple = build(SIMPLE, 'admin')
	const pageIds = new Set(simple.pages.map((page) => page.id))
	const icons = readText('src/icons.js')
	const registered = (name) => new RegExp(`^\\s*${name},$`, 'm').test(icons)
	for (const item of simple.menu) {
		assert.ok(item.label, `${item.id} has no label`)
		if (isCaption(item)) {
			assert.equal(item.route, undefined)
			continue
		}
		assert.ok(item.icon && registered(item.icon), `${item.id}: ${item.icon}`)
		assert.ok(
			item.href || pageIds.has(item.route),
			`${item.id} opens no page: ${item.route}`,
		)
	}
	for (const overlay of LINK_OVERLAYS) {
		for (const items of Object.values(overlay.configAppend)) {
			for (const item of items) {
				assert.ok(registered(item.icon), `${overlay.id}: ${item.icon}`)
			}
		}
	}
})

test('a gate in the simple file names only roles the resolver can emit', () => {
	// The role => group map is declared on the resolver's contract since the kernel split.
	const resolver = readText('lib/Service/DashboardRoleService.php') + readText('lib/Kernel/Contracts/DashboardRoleServiceInterface.php')
	const known = new Set(['admin', 'learner'])
	const block = resolver.match(/GROUP_BACKED_ROLES\s*=\s*\[([\s\S]*?)\];/)
	assert.ok(block, 'GROUP_BACKED_ROLES not found')
	for (const match of block[1].matchAll(/'([a-z-]+)'\s*=>/g)) {
		known.add(match[1])
	}
	assert.deepEqual([...known].sort(), [...ROLES].sort())
	for (const item of SIMPLE.menu) {
		const gate = item.visibleIf?.['user.primaryRole']
		for (const role of [...(gate?.in || []), ...(gate?.notIn || [])]) {
			assert.ok(known.has(role), `${item.id} names unknown role ${role}`)
		}
	}
})

// @spec openspec/specs/navigation/spec.md#scenario-the-simple-menu-never-widens-a-gate
test('the simple menu never shows a role a page the full menu does not show it', () => {
	for (const state of [NEVER, ...CHOSEN]) {
		for (const role of ROLES) {
			for (const flags of [{}, { counsellor: true }, { manager: true }]) {
				const offered = new Set(
					shown(build(FULL, role, state, flags))
						.map((item) => item.route)
						.filter(Boolean),
				)
				for (const item of shown(build(SIMPLE, role, state, flags))) {
					if (!item.route || NEW_DOORS.includes(item.route)) {
						continue
					}
					assert.ok(
						offered.has(item.route),
						`${item.id} shows ${item.route} to ${role} (${state.chosen}), the full menu does not`,
					)
				}
			}
		}
	}
})

test('the new door opens for the roles that already had the pages next to it', () => {
	// Cohorts had no menu entry. It borrows the gate of Learning, the entry
	// its lists sit under in the full menu, narrowed to the roles whose
	// sidebar the boards draw with Groepen.
	const entry = SIMPLE.menu.find((item) => item.id === 'GroupsSimple')
	assert.deepEqual(entry.visibleIf['user.primaryRole'].in, [
		'instructor',
		'coordinator',
	])
})

test('no entry and no link opens a page that needs something in its address', () => {
	// A route with a parameter cannot be opened from a menu: vue-router
	// refuses to build the address and the click does nothing. Submissions
	// (`/assignments/:assignmentId/submissions`) is why this test exists.
	const simple = build(SIMPLE, 'admin')
	const routeOf = (id) => simple.pages.find((page) => page.id === id)?.route
	const targets = simple.menu
		.filter((item) => item.route)
		.map((item) => item.route)
	for (const overlay of LINK_OVERLAYS) {
		for (const items of Object.values(overlay.configAppend)) {
			targets.push(...items.map((item) => item.route))
		}
	}
	assert.ok(targets.length > 40)
	for (const target of targets) {
		assert.ok(
			typeof routeOf(target) === 'string' && !routeOf(target).includes(':'),
			`${target} opens ${routeOf(target)}`,
		)
	}
})

// @spec openspec/specs/navigation/spec.md#scenario-an-unlinked-entry-is-named
test('nothing the full menu offers a role is lost without being named', () => {
	for (const role of ROLES) {
		assert.deepEqual(
			unlinkedFor(role),
			[...KNOWN_UNLINKED[role]].sort(),
			`unlinked entries for ${role} differ from KNOWN_UNLINKED`,
		)
	}
})

test('the lists a custom dashboard is credited with are in its component', () => {
	const full = build(FULL, 'admin')
	for (const [pageId, { file, pages }] of Object.entries(COMPONENT_LINKS)) {
		const source = readText(file)
		for (const linked of pages) {
			const page = full.pages.find((candidate) => candidate.id === linked)
			assert.ok(page, `${pageId} is credited with no such page: ${linked}`)
			assert.ok(
				source.includes(`indexRoute="${page.route}"`),
				`${file} does not link ${page.route}`,
			)
		}
	}
})

test('every string of the simple profile has a Dutch one', () => {
	// en.json is a partial catalogue here: an English source string is its
	// own fallback. Dutch is the strict locale (check:l10n), so Dutch is what
	// a new string must have.
	const dutch = readJson('l10n/source/nl.json').translations
	const strings = []
	for (const item of SIMPLE.menu) {
		if (item.label) {
			strings.push(item.label)
		}
	}
	for (const overlay of LINK_OVERLAYS) {
		for (const items of Object.values(overlay.configAppend)) {
			for (const item of items) {
				strings.push(item.label)
				if (item.description) {
					strings.push(item.description)
				}
			}
		}
	}
	strings.push(TODAY.page.title)
	for (const action of TODAY.config.headerActions) {
		strings.push(action.label)
	}
	for (const widget of TEACHER.widgets) {
		const content = widget.content
		strings.push(widget.title)
		for (const key of ['label', 'kicker', 'title', 'reason', 'emptyText']) {
			if (content[key]) {
				strings.push(content[key])
			}
		}
		for (const item of [
			...(content.actions || []),
			...(content.entries || []),
		]) {
			strings.push(item.label)
			if (item.description) {
				strings.push(item.description)
			}
		}
	}
	const section = readText('src/views/settings/MenuStructureSection.vue')
	for (const match of section.matchAll(/'learniq',\s*'((?:[^'\\]|\\.)+)'/g)) {
		strings.push(match[1])
	}
	assert.ok(strings.length > 30)
	for (const text of strings) {
		assert.ok(
			typeof dutch[text] === 'string' && dutch[text].trim() !== '',
			`nl.json misses: ${text}`,
		)
	}
})

/**
 * The schema a widget source names, from the register.
 *
 * @param {string} name The schema key or slug, as a page or widget writes it.
 * @return {object} The schema.
 */
function schemaOf(name) {
	const schemas = readJson('lib/Settings/learniq_register.json').components.schemas
	const wanted = name.toLowerCase()
	const found = Object.entries(schemas).find(
		([key, schema]) =>
			key.toLowerCase() === wanted
			|| String(schema.slug).toLowerCase() === wanted,
	)
	assert.ok(found, `no schema ${name}`)
	return found[1]
}

/**
 * A filter as an address carries it: `{ a: { gte: x } }` becomes `a[gte]=x`.
 *
 * @param {object} filter A widget filter.
 * @return {object} The flat map of strings.
 */
function asQuery(filter) {
	const query = {}
	for (const [field, value] of Object.entries(filter)) {
		if (value !== null && typeof value === 'object') {
			for (const [op, operand] of Object.entries(value)) {
				query[`${field}[${op}]`] = String(operand)
			}
		} else {
			query[field] = String(value)
		}
	}
	return query
}

/** Every widget of the Today dashboard that counts records, with its filter and where it leads. */
function todayCounts() {
	const counts = []
	for (const widget of TEACHER.widgets) {
		// A tile that reads an endpoint (To mark, Reported absent) counts no records.
		if (widget.type === 'stat' && widget.content.source) {
			counts.push({
				id: widget.id,
				source: widget.content.source,
				routes: [widget.content.route],
			})
		}
		// The First today rule card reads /api/today/first, not a count.
		if (widget.type === 'banner' && widget.content.visibleWhen.source) {
			counts.push({
				id: widget.id,
				source: widget.content.visibleWhen.source,
				routes: widget.content.actions.map((action) => action.route),
			})
		}
	}
	return counts
}

/**
 * The Today config a role is served: a view's `visibleIf` is a build-time gate
 * (structureProfile.gateViewsOfPage), so it never reaches the library; a view
 * the role fails is gone with the widgets only it placed (the BPV coach view
 * for a team lead, decision 24 Dec 03:14Z on learniq#3596).
 *
 * @param {string} role The primary role.
 * @return {object} The expected page config.
 */
function todayConfigFor(role) {
	const config = structuredClone(TODAY.config)
	const kept = []
	const gone = []
	for (const { visibleIf, ...view } of config.views) {
		const roles = visibleIf?.['user.primaryRole']?.in
		;(visibleIf === undefined || roles.includes(role) ? kept : gone).push(view)
	}
	const placed = new Set(kept.flatMap((view) => view.layout.map((item) => item.widgetId)))
	const dropped = new Set(
		gone.flatMap((view) => view.layout.map((item) => item.widgetId)).filter((id) => !placed.has(id)),
	)
	config.views = kept
	config.widgets = config.widgets.filter((widget) => !dropped.has(widget.id))
	return config
}

test('the BPV coach view is gated to the roles the BPV menu items are for', () => {
	const bpv = TODAY.config.views.find((view) => view.id === 'bpv')
	assert.deepEqual(bpv.visibleIf, {
		'user.primaryRole': { in: ['instructor', 'coordinator', 'administration-manager', 'admin'] },
	})
	const lead = build(SIMPLE, 'team-lead').pages.find((page) => page.id === 'Dashboard')
	assert.equal(lead.config.views.some((view) => view.id === 'bpv'), false)
	assert.equal(lead.config.widgets.some((widget) => widget.id === 'bpv-visits-week'), false)
	assert.ok(lead.config.widgets.some((widget) => widget.id === 'today-dashboards'), 'shared widgets stay')
	const teacher = build(SIMPLE, 'instructor').pages.find((page) => page.id === 'Dashboard')
	const own = teacher.config.views.find((view) => view.id === 'bpv')
	assert.ok(own, 'an instructor keeps the coach view')
	assert.equal(Object.hasOwn(own, 'visibleIf'), false, 'the gate never reaches the library')
})

// @spec openspec/specs/dashboard/spec.md#scenario-a-learner-keeps-the-role-dashboard
// @spec openspec/specs/dashboard/spec.md#scenario-the-full-structure-is-unchanged
// @spec openspec/specs/navigation/spec.md#scenario-app-root-lands-on-vandaag
// @spec openspec/specs/navigation/spec.md#scenario-the-links-exist-in-the-simple-structure-only
// @spec openspec/specs/dashboard/spec.md#scenario-an-administrator-opens-learniq-on-the-simple-structure-and-lands-on-today
test('the page at / is the Today dashboard for the teaching roles, in the simple structure only', () => {
	const manifestPage = build(FULL, 'admin').pages.find(
		(page) => page.id === 'Dashboard',
	)
	assert.equal(manifestPage.type, 'custom')
	assert.deepEqual(TODAY.when, { 'user.primaryRole': { in: TODAY_ROLES } })
	for (const role of ROLES) {
		const page = build(SIMPLE, role).pages.find(
			(candidate) => candidate.id === 'Dashboard',
		)
		const full = build(FULL, role).pages.find(
			(candidate) => candidate.id === 'Dashboard',
		)
		assert.deepEqual(
			full,
			manifestPage,
			`the full structure changed for ${role}`,
		)
		assert.equal(page.route, '/')
		if (TODAY_ROLES.includes(role)) {
			assert.equal(page.type, 'dashboard', role)
			assert.equal(page.title, 'Today')
			assert.equal(Object.hasOwn(page, 'component'), false)
			assert.deepEqual(page.config, todayConfigFor(role))
		} else if (CONCERN_ROLES.includes(role)) {
			// Pupils and guardians keep their role dashboard, with one button
			// in its header: Report a concern (Ruben, 7 October 2026).
			const { headerActions, ...config } = page.config
			const { config: _config, ...rest } = page
			const before =
				Object.keys(config).length > 0 ? { ...rest, config } : rest
			assert.deepEqual(before, manifestPage, `${role} lost the role dashboard`)
			assert.deepEqual(
				headerActions.map((action) => action.id),
				['report-a-concern'],
				role,
			)
		} else {
			assert.deepEqual(page, manifestPage, `${role} lost the role dashboard`)
		}
	}
})

// @spec openspec/specs/dashboard/spec.md#scenario-a-condition-nobody-can-judge-leaves-the-page-alone
test('an overlay with a condition is skipped when nothing can judge the condition', () => {
	const built = buildProfiledManifest({
		buildManifest,
		base: structuredClone(BASE),
		fragments: structuredClone(FRAGMENTS),
		profileFile: structuredClone(SIMPLE),
	})
	assert.equal(built.pages.find((page) => page.id === 'Dashboard').type, 'custom')
})

test('the Today dashboard holds library widgets only, each laid out once, none overlapping', () => {
	const catalog = readText(
		'node_modules/@conduction/nextcloud-vue/src/utils/libraryWidgetKeys.js',
	)
	const ids = TEACHER.widgets.map((widget) => widget.id)
	assert.equal(new Set(ids).size, ids.length)
	for (const widget of TEACHER.widgets) {
		assert.notEqual(widget.type, 'custom', `${widget.id} is a custom widget`)
		assert.ok(
			catalog.includes(`'${widget.type}'`),
			`${widget.id}: ${widget.type}`,
		)
	}
	assert.deepEqual(
		TEACHER.layout.map((item) => item.widgetId).sort(),
		[...ids].sort(),
	)
	const taken = new Set()
	for (const item of TEACHER.layout) {
		assert.ok(item.gridX + item.gridWidth <= 12, `${item.widgetId} is too wide`)
		for (let x = item.gridX; x < item.gridX + item.gridWidth; x++) {
			for (let y = item.gridY; y < item.gridY + item.gridHeight; y++) {
				assert.ok(
					!taken.has(`${x},${y}`),
					`${item.widgetId} overlaps at ${x},${y}`,
				)
				taken.add(`${x},${y}`)
			}
		}
	}
})

test('the Other dashboards card has one frame and one title', () => {
	// The card grid wraps itself in a titled card. Left alone it reads
	// "Other dashboards / Actions / Explore / Actions".
	const grid = TEACHER.widgets.find(
		(widget) => widget.type === 'nav-card-grid',
	)
	const placed = TEACHER.layout.find((item) => item.widgetId === grid.id)
	assert.equal(grid.content.title, grid.title)
	assert.equal(placed.showTitle, false)
	assert.equal(placed.showActions, false)
})

test('a tile label is at most eighteen characters', () => {
	const tiles = TEACHER.widgets.filter((widget) => widget.type === 'stat')
	assert.equal(tiles.length, 2)
	for (const tile of tiles) {
		assert.ok(tile.content.label.length <= 18, tile.content.label)
		assert.equal(tile.title, tile.content.label)
	}
})

// @spec openspec/specs/dashboard/spec.md#scenario-a-tile-and-its-list-agree
test('every number on Today uses the filter of the list it opens', () => {
	const pages = build(FULL, 'admin').pages
	const counts = todayCounts()
	assert.equal(counts.length, 1)
	for (const { id, source, routes } of counts) {
		const properties = schemaOf(source.schema).properties
		for (const field of Object.keys(source.filter)) {
			assert.ok(Object.hasOwn(properties, field), `${id}: no field ${field}`)
		}
		assert.ok(routes.length > 0, `${id} opens nothing`)
		for (const route of routes) {
			const page = pages.find((candidate) => candidate.id === routeName(route))
			assert.ok(page, `${id} opens no page`)
			assert.equal(page.type, 'index', `${id} does not open a list`)
			assert.ok(!page.route.includes(':'), `${id}: ${page.route}`)
			assert.equal(page.config.register, source.register, id)
			assert.equal(
				schemaOf(page.config.schema).slug,
				schemaOf(source.schema).slug,
				`${id} counts another schema than its list shows`,
			)
			// A bare string is read as a PATH by the tile, not as a page name:
			// `SessionsToday` opened `/apps/learniq/SessionsToday`.
			assert.equal(typeof route, 'object', `${id}: route must be { name }`)
			assert.equal(typeof route.name, 'string', id)
			if (route.query === undefined) {
				// No filter in the address: the list must carry the same one itself.
				// The same filter, whichever way each side writes an operator:
				// a tile nests it (the count flattens it itself), a list must
				// write it flat (see the address test below).
				assert.deepEqual(
					asQuery(page.config.filter),
					asQuery(source.filter),
					id,
				)
			} else {
				assert.equal(
					page.config.filter,
					undefined,
					`${id}: the list adds a filter`,
				)
				assert.deepEqual(route.query, asQuery(source.filter), id)
			}
		}
	}
})

// @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-two-tiles
test('the two side tiles read the endpoints of the lists under them, as LqToday draws them', () => {
	// Board vaartveld/LqToday: 'Na te kijken 31 / 19 kwamen vandaag binnen'
	// and 'Afwezig gemeld 3 / van 102 leerlingen'. The line under the number
	// is worded by the server (arrivedLine, pupilsLine), so one and zero read right.
	const tile = (id) => TEACHER.widgets.find((widget) => widget.id === id)
	const expected = {
		'today-to-mark': ['/apps/learniq/api/today/review', 'toMark', '{arrivedLine}', 'today-review'],
		'today-reported-absent': ['/apps/learniq/api/today/absent', 'absent', '{pupilsLine}', 'today-absent'],
	}
	for (const [id, [url, valueField, caption, list]] of Object.entries(expected)) {
		const content = tile(id).content
		assert.equal(content.endpointSource.url, url, id)
		assert.equal(content.valueField, valueField, id)
		assert.equal(content.caption, caption, id)
		assert.equal(content.source, undefined, id)
		assert.equal(tile(list).content.endpointSource.url, url, `${id} reads another answer than ${list}`)
	}
	const php = (file) => readText(`lib/Service/Today/${file}`)
	assert.ok(php('ReviewToday.php').includes("'arrivedLine'"))
	assert.ok(php('AbsentToday.php').includes("'pupilsLine'"))
})

test('the First today card counts with a flat filter', () => {
	// The library's count source writes a nested operator as JSON, and
	// OpenRegister answers that with a 500. A card's filter stays flat.
	const card = TEACHER.widgets.find((widget) => widget.type === 'banner')
	for (const value of Object.values(card.content.visibleWhen.source.filter)) {
		assert.notEqual(typeof value, 'object')
	}
	assert.deepEqual(
		[card.content.visibleWhen.op, card.content.visibleWhen.value],
		['gt', 0],
	)
	const lifecycle = schemaOf('attendance-flag').properties.lifecycle.enum
	assert.ok(lifecycle.includes(card.content.visibleWhen.source.filter.lifecycle))
})

test('the First today card is not collapsed before its condition is read', () => {
	// nextcloud-vue CnDashboardPage.isCollapsedWidget: a banner whose text is
	// empty gives up its cell BEFORE `visibleWhen` is looked at. Since 2.65.0
	// an attention card's `title` counts as its text (widgetDisplayConfig);
	// 2.60.0 read `text` alone, and a banner's `lead` counts before the
	// title. This mirrors that rule (it lives in a .vue
	// file node cannot import) and pins the source text, so the mirror fails
	// when the library changes the rule.
	const page = readText(
		'node_modules/@conduction/nextcloud-vue/src/components/CnDashboardPage/CnDashboardPage.vue',
	)
	assert.match(
		page,
		/if \(this\.isBannerDef\(def\) && text === ''\) \{\s*return true/,
		'the library changed its collapse rule; read it again',
	)
	assert.match(
		page,
		/const title = layout === 'attention' \? \(content\.title \|\| props\.title \|\| ''\) : ''/,
	)
	assert.match(
		page,
		/text: content\.text \|\| props\.text \|\| content\.lead \|\| props\.lead \|\| title \|\| ''/,
	)
	for (const widget of TEACHER.widgets) {
		if (widget.type !== 'banner') {
			continue
		}
		const layout = widget.content.layout || widget.props?.layout || ''
		const title =
			layout === 'attention'
				? widget.content.title || widget.props?.title || ''
				: ''
		const text =
			widget.content.text
			|| widget.props?.text
			|| widget.content.lead
			|| widget.props?.lead
			|| title
			|| ''
		assert.notEqual(text, '', `${widget.id} has no text and would never show`)
		assert.equal(widget.content.text, widget.content.title)
	}
})

/**
 * The few browser globals the library's utility modules touch at module load.
 *
 * @return {void}
 */
function browserGlobals() {
	const memory = () => {
		const map = new Map()
		return {
			getItem: (key) => map.get(key) ?? null,
			setItem: (key, value) => map.set(key, String(value)),
			removeItem: (key) => map.delete(key),
		}
	}
	const head = { getAttribute: () => null, dataset: {} }
	globalThis.window ??= globalThis
	globalThis.localStorage ??= memory()
	globalThis.sessionStorage ??= memory()
	globalThis.location ??= { pathname: '/index.php/apps/learniq/' }
	globalThis.addEventListener ??= () => {}
	globalThis.document ??= {
		head,
		documentElement: { getAttribute: () => 'en', dataset: {} },
		getElementsByTagName: () => [head],
		querySelector: () => null,
		getElementById: () => null,
		createElement: () => ({}),
		addEventListener: () => {},
	}
}

/**
 * The library's own visibleWhen functions.
 *
 * @return {Promise<object>} The module.
 */
async function libraryVisibleWhen() {
	browserGlobals()
	return import('../../node_modules/@conduction/nextcloud-vue/src/utils/visibleWhen.js')
}

// @spec openspec/specs/dashboard/spec.md#scenario-nothing-open-no-card
test('the First today card shows for open flags and hides for none, by the library own rule', async () => {
	const { compareVisibleWhen, readVisibleWhenValue } = await libraryVisibleWhen()
	const card = TEACHER.widgets.find((widget) => widget.type === 'banner')
	const condition = card.content.visibleWhen
	const realFetch = globalThis.fetch
	const asked = []
	const answerWith = (total) => {
		globalThis.fetch = async (url) => {
			asked.push(String(url))
			return {
				ok: true,
				status: 200,
				json: async () => ({ results: total > 0 ? [1] : [], total }),
			}
		}
	}
	try {
		answerWith(3)
		const open = await readVisibleWhenValue(condition, {})
		assert.equal(open, 3)
		assert.equal(compareVisibleWhen(open, condition.op, condition.value), true)

		answerWith(0)
		const none = await readVisibleWhenValue(condition, {})
		assert.equal(none, 0)
		assert.equal(compareVisibleWhen(none, condition.op, condition.value), false)
	} finally {
		globalThis.fetch = realFetch
	}
	// The address the count is read from: the flat filter, as written.
	assert.equal(asked.length, 2)
	assert.ok(
		asked[0].endsWith(
			'/apps/openregister/api/objects/learniq/attendance-flag?lifecycle=open&_limit=1',
		),
		asked[0],
	)
})

test('no address a Today number asks or opens carries an operator as JSON', async () => {
	// nextcloud-vue 2.60.0 writes a NESTED operator in a list filter as JSON
	// (`startsAt={"gte":…}`), and OpenRegister answers that with a 500: the
	// list then reads "No items found" under a tile that says 1 (seen live,
	// 5 October 2026, on /sessions/week). A flat key (`startsAt[gte]`) goes out
	// as written. So every list a Today number opens is serialised here with
	// the library's own functions, and so is every count.
	browserGlobals()
	const utils = '../../node_modules/@conduction/nextcloud-vue/src/utils/'
	const { resolveFilterMap, resolveQueryFilters } = await import(
		`${utils}routeFilters.js`
	)
	const { buildQueryString } = await import(`${utils}headers.js`)
	const { flattenAggFilter } = await import(`${utils}fetchAggregate.js`)
	const { resolveFilterTokens } = await import(`${utils}resolveFilterTokens.js`)
	const pages = build(FULL, 'admin').pages
	const hasJson = (text) => /[{}]|%7B|%7D/i.test(text)

	// The control: since nextcloud-vue 2.65.0 the library writes a nested
	// operator flat (`a[gte]=…`), so the sweep below guards against that
	// fix regressing rather than against the 2.60.0 behaviour.
	const nested = buildQueryString(
		resolveFilterMap({ a: { gte: '@today' } }, {}, {}),
	)
	assert.ok(!hasJson(nested), `the library writes JSON again: ${nested}`)
	assert.ok(decodeURIComponent(nested).includes('a[gte]'), nested)

	let lists = 0
	for (const { id, source, routes } of todayCounts()) {
		for (const route of routes) {
			const page = pages.find((candidate) => candidate.id === routeName(route))
			const address = buildQueryString({
				...resolveQueryFilters(route.query || {}, {}),
				...resolveFilterMap(page.config.filter || {}, {}, {}),
			})
			assert.ok(!hasJson(address), `${id} opens ${page.route}${address}`)
			// And it still filters on every field the count filters on.
			for (const field of Object.keys(source.filter)) {
				assert.ok(
					decodeURIComponent(address).includes(`${field}`),
					`${id}: ${field} is not in ${address}`,
				)
			}
			lists++
		}
		const isCard =
			TEACHER.widgets.find((w) => w.id === id).type === 'banner'
		if (isCard) {
			const asked = buildQueryString(resolveFilterTokens(source.filter, {}))
			assert.ok(!hasJson(asked), `${id} asks ${asked}`)
		} else {
			const params = {}
			flattenAggFilter(params, source.filter, {})
			for (const [key, value] of Object.entries(params)) {
				assert.notEqual(typeof value, 'object', `${id}: ${key}`)
				assert.match(
					key,
					/^filter\[[A-Za-z_]+\](\[[a-z]+\])?$/,
					`${id}: ${key}`,
				)
			}
		}
	}
	// The First today card's one action; the two side tiles read endpoints.
	assert.equal(lists, 1)
})

test('every widget type on Today is one the installed library build registers', () => {
	// The dashboard page resolves a type in this order: the app's registry,
	// the library's dashboard catalog (registerDashboardWidget), then
	// BUILT_IN_WIDGETS. A type in none of them renders "Widget not available".
	// The catalog is read from the BUILD the app bundles (dist/esm), not from
	// the source tree or a list of names, and the registration module must be
	// on the package's sideEffects list or a bundler may drop it.
	const lib = 'node_modules/@conduction/nextcloud-vue/'
	const registered = new Set()
	const walk = (dir) => {
		for (const entry of readdirSync(new URL(dir, root), {
			withFileTypes: true,
		})) {
			if (entry.isDirectory()) {
				walk(`${dir}${entry.name}/`)
			} else if (entry.name.endsWith('.js')) {
				const source = readText(dir + entry.name)
				for (const match of source.matchAll(
					/registerDashboardWidget\(\s*['"]([a-z-]+)['"]/g,
				)) {
					registered.add(match[1])
				}
			}
		}
	}
	walk(`${lib}dist/esm/components/`)
	assert.ok(registered.size > 30, `only ${registered.size} catalog widgets found`)

	const builtInSource = readText(
		`${lib}dist/esm/components/CnWidgetGrid/builtInWidgets.js`,
	)
	const builtIn = builtInSource.match(/const BUILT_IN_WIDGETS = \{([\s\S]*?)\n\}/)
	assert.ok(builtIn, 'BUILT_IN_WIDGETS not found in the build')
	const builtInKeys = new Set(
		[...builtIn[1].matchAll(/^\s*['"]?([a-z-]+)['"]?\s*:/gm)].map((m) => m[1]),
	)

	const appRegistry = readText('src/registry.js')
	for (const widget of TEACHER.widgets) {
		assert.ok(
			!new RegExp(`^\\s*['"]?${widget.type}['"]?\\s*:`, 'm').test(appRegistry),
			`${widget.type} is overridden by the app registry`,
		)
		assert.ok(
			registered.has(widget.type) || builtInKeys.has(widget.type),
			`${widget.id}: no renderer for type ${widget.type} in the installed build`,
		)
	}
	// The two that only exist since 2.60.0, by name, in the catalog itself.
	assert.ok(registered.has('week-strip'))
	assert.ok(registered.has('header'))
	// The bundler names the compiled parts CnHeaderWidget.vue2.js or
	// CnHeaderWidget2.vue.js depending on the release; read them all.
	const headerDir = `${lib}dist/esm/components/CnHeaderWidget/`
	const greeting = readdirSync(new URL(headerDir, root))
		.filter((file) => /^CnHeaderWidget.*\.js$/.test(file))
		.map((file) => readText(`${headerDir}${file}`))
		.join('\n')
	assert.ok(greeting.includes('greetingText'), 'this build has no greeting header')

	const pkg = readJson(`${lib}package.json`)
	assert.ok(
		pkg.sideEffects.includes('**/CnWidgetGrid/registerDashboardWidgets.js'),
	)
	const [major, minor] = pkg.version.split('.').map(Number)
	assert.ok(
		major === 2 && minor >= 60,
		`installed nextcloud-vue is ${pkg.version}`,
	)
	const range = readJson('package.json').dependencies['@conduction/nextcloud-vue']
	const floor = range.match(/^\^?2\.(\d+)\./)
	assert.ok(
		floor && Number(floor[1]) >= 60,
		`the declared range ${range} allows a build without these widgets`,
	)
	assert.match(
		readText('src/main.js'),
		/^registerBuiltinDashboardWidgets\(\)$/m,
		'main.js no longer registers the catalog',
	)
})

// @spec openspec/specs/dashboard/spec.md#scenario-the-links-follow-the-role
test('Today links no page the full menu keeps from a role it is for', () => {
	for (const role of TODAY_ROLES) {
		const offered = reachable(build(FULL, role))
		const simple = build(SIMPLE, role)
		const page = simple.pages.find((candidate) => candidate.id === 'Dashboard')
		const links = [
			...dashboardLinks(page).flatMap((link) =>
				link === '@subject.page' ? firstTodayPages(role) : [link],
			),
			...page.config.headerActions.map((action) => action.target),
		]
		for (const widget of page.config.widgets) {
			for (const entry of widget.content?.entries || []) {
				if (passesContextPredicates(entry.visibleIf, simple.runtime)) {
					links.push(entry.route)
				}
			}
		}
		assert.ok(links.length >= 7, `${role}: ${links.length} links`)
		for (const link of links) {
			assert.ok(offered.has(link), `${role} gets a link to ${link}`)
		}
	}
})

/**
 * The role tiles each primary role on Today reads, mirroring
 * lib/Service/Today/TodayTiles::TILES through FirstTodayRules::roleFor():
 * an instructor is the group teacher (po) or the subject teacher (vo, mbo),
 * and the mentor in the Mentor view.
 */
const TODAY_TILES = {
	'group-teacher': ['registers-not-filled', 'parent-reports-waiting', 'conference-times'],
	'subject-teacher': ['registers-not-filled', 'submissions-to-mark', 'parent-reports-waiting'],
	mentor: ['present-today', 'pupils-with-signal', 'talks-planned', 'class-average'],
	'care-coordinator': ['plans-ending'],
	head: ['registers-filled-per-group', 'lessons-cancelled-today', 'insufficient-per-year', 'leave-to-decide'],
	// TodayTiles::TILES_BY_SCHOOL_KIND: the head in secondary education (board vaartveld/LqRoleC, teamleider).
	'head (vo)': ['pupils-present-today', 'unexcused-hours-this-week', 'lessons-cancelled-today', 'insufficient-per-year'],
}
const TILE_ROLES = {
	instructor: ['group-teacher', 'subject-teacher', 'mentor'],
	coordinator: ['care-coordinator'],
	'administration-manager': ['head', 'head (vo)'],
	'team-lead': ['head', 'head (vo)'],
	admin: ['head', 'head (vo)'],
}

test('each Today view draws the reader\'s own role tiles from /api/today/counts', () => {
	// today-first-per-school-role T4: one stat-grid per view reads the counts
	// once; a cell shows only while its tile is in the answer, so a role
	// draws its own tiles in the order TodayTiles::TILES gives them.
	for (const [view, endpoint, roles] of [
		[TEACHER, '/apps/learniq/api/today/counts', ['group-teacher', 'subject-teacher', 'care-coordinator', 'head', 'head (vo)']],
		[MENTOR, '/apps/learniq/api/today/counts?view=mentor', ['mentor']],
	]) {
		const grids = view.widgets.filter((widget) => widget.type === 'stat-grid')
		assert.equal(grids.length, 1)
		const [grid] = grids
		assert.deepEqual(grid.visibleWhen, { endpoint, field: 'tiles', op: 'notEmpty' })
		assert.equal(grid.content.endpointSource.url, endpoint)
		const keys = grid.content.cells.map((cell) => cell.key)
		for (const role of roles) {
			const drawn = keys.filter((key) => TODAY_TILES[role].includes(key))
			assert.deepEqual(drawn, TODAY_TILES[role], `${role} draws its tiles in order`)
		}
		for (const cell of grid.content.cells) {
			const camel = cell.key.replace(/-([a-z])/g, (whole, letter) => letter.toUpperCase())
			assert.equal(cell.valueField, `byTile.${camel}.count`)
			assert.deepEqual(cell.visibleWhen, { endpoint, field: `byTile.${camel}.count`, op: 'gte', value: 0 })
			assert.equal(typeof routeName(cell.route), 'string', `${cell.key} opens a list`)
			for (const token of (cell.caption || '').match(/\{[^}]*\}/g) || []) {
				assert.match(token, /^\{byTile\.[A-Za-z0-9_.]+\}$/, `${cell.key}: ${token}`)
			}
		}
		assert.ok(view.layout.some((item) => item.widgetId === grid.id))
	}
})

test('a role tile opens only a page the full menu offers the roles it is for', () => {
	const cells = TODAY.config.widgets
		.filter((widget) => widget.type === 'stat-grid')
		.flatMap((widget) => widget.content.cells)
	for (const role of TODAY_ROLES) {
		const offered = reachable(build(FULL, role))
		const mine = new Set(TILE_ROLES[role].flatMap((tileRole) => TODAY_TILES[tileRole]))
		for (const cell of cells.filter((candidate) => mine.has(candidate.key))) {
			assert.ok(offered.has(routeName(cell.route)), `${role} gets a tile to ${routeName(cell.route)}`)
		}
	}
})

test('each Today view has one First today card, read from the server once', () => {
	// today-first-per-school-role T1: the card is the first rule of the
	// reader's own role, so the page asks /api/today/first once and draws
	// what it answers; a role never gets another role's card.
	for (const [view, endpoint] of [
		[TEACHER, '/apps/learniq/api/today/first'],
		[MENTOR, '/apps/learniq/api/today/first?view=mentor'],
		[BPV, '/apps/learniq/api/today/first?view=bpv'],
	]) {
		const cards = view.widgets.filter(
			(widget) => widget.type === 'banner' && widget.content.kicker === 'First today',
		)
		assert.equal(cards.length, 1)
		const [card] = cards
		assert.deepEqual(card.content.visibleWhen, { endpoint, field: 'title', op: 'notEmpty' })
		assert.equal(card.content.title, '{subject.title}')
		assert.equal(card.content.reason, '{subject.reason}')
		assert.deepEqual(card.content.actions.map((action) => action.route), [{ name: '@subject.page' }])
	}
	// Every page the server can answer is a page of the manifest.
	const ids = new Set(build(FULL, 'admin').pages.map((page) => page.id))
	const pages = readJson('lib/Service/Today/first-today-pages.json')
	for (const [rule, page] of Object.entries(pages)) {
		if (!rule.startsWith('$')) {
			assert.ok(ids.has(page), `${rule} opens ${page}, which is no page`)
		}
	}
	// The mirror of the rule list covers every rule that has a page.
	const mirrored = new Set(Object.values(FIRST_TODAY_RULES).flat())
	for (const rule of Object.keys(pages).filter((key) => !key.startsWith('$'))) {
		assert.ok(mirrored.has(rule), `${rule} is read by no role on Today`)
	}
})

test('the Today page is a valid page of the installed manifest schema', () => {
	const require = createRequire(import.meta.url)
	const Ajv = require('ajv/dist/2020').default || require('ajv/dist/2020')
	const schema = readJson(
		'node_modules/@conduction/nextcloud-vue/src/schemas/app-manifest-v2.schema.json',
	)
	const validate = new Ajv({ allErrors: true, strict: false }).compile(schema)
	const page = {
		id: 'Dashboard',
		route: '/',
		type: TODAY.page.type,
		title: TODAY.page.title,
		config: todayConfigFor('instructor'),
	}
	// The control: the manifest itself is valid, so a failure below is the page.
	assert.equal(validate(structuredClone(BASE)), true)
	const withToday = { ...structuredClone(BASE), pages: [page], menu: [] }
	assert.equal(
		validate(withToday),
		true,
		JSON.stringify(validate.errors?.slice(0, 5)),
	)
})

/** The exam committee's Today: the Dashboard overlay for compliance officers in a school. */
const EXAM_TODAY = SIMPLE.pages.find(
	(overlay) => overlay.id === 'Dashboard' && overlay.page && overlay.when?.['user.primaryRole']?.in?.includes('compliance-officer'),
)

test('the exam committee gets its own Today in a school, and keeps the role dashboard elsewhere', () => {
	// exam-committee-today-and-keuzedelen T3 (LqRoleC).
	const school = { segment: 'mbo', chosen: 'mbo' }
	const inSchool = build(SIMPLE, 'compliance-officer', school).pages.find((page) => page.id === 'Dashboard')
	assert.equal(inSchool.type, 'dashboard')
	assert.equal(inSchool.config.widgets.length, 4)
	const inCompany = build(SIMPLE, 'compliance-officer', NEVER).pages.find((page) => page.id === 'Dashboard')
	assert.notEqual(inCompany.config?.widgets?.[0]?.id, 'exam-first-rule')
	// A teacher in a school keeps the teachers' Today.
	const teacher = build(SIMPLE, 'instructor', school).pages.find((page) => page.id === 'Dashboard')
	assert.ok(teacher.config.widgets.some((widget) => widget.id === 'today-first-rule'))
	assert.ok(!teacher.config.widgets.some((widget) => widget.id === 'exam-first-rule'))
})

test('the exam committee\'s Today reads its server lists and links only pages the full menu offers it', () => {
	const widgets = Object.fromEntries(EXAM_TODAY.config.widgets.map((widget) => [widget.id, widget]))
	assert.deepEqual(widgets['exam-first-rule'].content.visibleWhen, { endpoint: '/apps/learniq/api/today/first', field: 'title', op: 'notEmpty' })
	assert.deepEqual(widgets['exam-results-per-sitting'].content.endpointSource, { url: '/apps/learniq/api/today/exam-committee', responsePath: 'sittings' })
	assert.deepEqual(widgets['exam-agenda'].content.endpointSource, { url: '/apps/learniq/api/today/exam-committee', responsePath: 'agenda' })
	assert.deepEqual(widgets['exam-coming-sittings'].content.filter, { lifecycle: 'planned', startsAt: { gte: '@today' } })
	const placed = new Set(EXAM_TODAY.config.layout.map((item) => item.widgetId))
	assert.deepEqual([...placed].sort(), Object.keys(widgets).sort())
	for (const state of [{ segment: 'vo', chosen: 'vo' }, { segment: 'mbo', chosen: 'mbo' }, { segment: 'he', chosen: 'he' }]) {
		const offered = reachable(build(FULL, 'compliance-officer', state))
		const links = [
			...firstTodayPages('compliance-officer'),
			...EXAM_TODAY.config.layout.map((item) => item.headerLink?.route).filter(Boolean),
		]
		for (const link of links) {
			assert.ok(offered.has(link), `${state.segment}: the committee gets a link to ${link}`)
		}
	}
	for (const widget of Object.values(widgets)) {
		if (widget.content.rowRoute) {
			assert.ok(build(FULL, 'admin').pages.some((page) => page.id === widget.content.rowRoute), widget.content.rowRoute)
		}
	}
	// The overlay is a valid page of the installed manifest schema.
	const require = createRequire(import.meta.url)
	const Ajv = require('ajv/dist/2020').default || require('ajv/dist/2020')
	const validate = new Ajv({ allErrors: true, strict: false }).compile(
		readJson('node_modules/@conduction/nextcloud-vue/src/schemas/app-manifest-v2.schema.json'),
	)
	const page = { id: 'Dashboard', route: '/', type: EXAM_TODAY.page.type, title: EXAM_TODAY.page.title, config: EXAM_TODAY.config }
	assert.equal(validate({ ...structuredClone(BASE), pages: [page], menu: [] }), true, JSON.stringify(validate.errors?.slice(0, 5)))
	// Every string has a Dutch one.
	const dutch = readJson('l10n/source/nl.json').translations
	const strings = [EXAM_TODAY.page.title]
	for (const widget of Object.values(widgets)) {
		strings.push(widget.title)
		for (const key of ['emptyText', 'kicker']) {
			if (widget.content[key]) {
				strings.push(widget.content[key])
			}
		}
		for (const trailing of widget.content.trailing || []) {
			strings.push(trailing)
		}
	}
	for (const item of EXAM_TODAY.config.layout) {
		if (item.headerLink) {
			strings.push(item.headerLink.label)
		}
	}
	for (const text of strings) {
		assert.ok(dutch[text], `no Dutch for ${text}`)
	}
})

test('only the word full selects the full structure', () => {
	for (const raw of ['', undefined, null, 'simple', 'Full', 'ful', 1, true]) {
		assert.equal(resolveStructureProfile(raw), STRUCTURE_SIMPLE)
	}
	assert.equal(resolveStructureProfile('full'), STRUCTURE_FULL)
	assert.equal(STRUCTURE_SETTING, 'menu_structure')
})

test('an overlay leaves the page it was given untouched', () => {
	const page = { id: 'P', config: { headerActions: [{ id: 'a' }] } }
	const out = applyPageOverlay(page, {
		id: 'P',
		configAppend: { headerActions: [{ id: 'b' }] },
	})
	assert.deepEqual(
		out.config.headerActions.map((item) => item.id),
		['a', 'b'],
	)
	assert.deepEqual(page.config.headerActions, [{ id: 'a' }])
})

// @spec openspec/specs/navigation/spec.md#scenario-a-save-the-server-did-not-keep-is-not-reported-as-saved
test('the admin section reads the stored structure and refuses a save that stored nothing', async () => {
	const calls = []
	const http = {
		get: async (url) => {
			calls.push(['get', url])
			return { data: { menu_structure: 'full' } }
		},
		put: async (url, body) => {
			calls.push(['put', url, body])
			return {
				data: {
					success: true,
					config: { menu_structure: body.menu_structure },
				},
			}
		},
	}
	assert.equal(await loadMenuStructure(http, '/s'), 'full')
	assert.equal(
		await loadMenuStructure({ get: async () => ({ data: {} }) }, '/s'),
		'simple',
	)
	assert.equal(await saveMenuStructure(http, '/s', 'full'), 'full')
	assert.deepEqual(calls[1], ['put', '/s', { menu_structure: 'full' }])

	// The endpoint answers success for a key it does not know. That must not
	// read as a save.
	const deaf = { put: async () => ({ data: { success: true, config: {} } }) }
	await assert.rejects(() => saveMenuStructure(deaf, '/s', 'full'))
})

// The navigation of the simple profile: a brand block and one primary button
// (LqDashboard, AppSidebar). The school's name and logo are the instance's
// theming capabilities, read at boot; the app names no school.
const THEMING = { name: 'Gemeente Zuiddrecht', logo: '/apps/theming/image/logo?v=1' }

function buildNav(
	layout,
	role,
	theming = THEMING,
	passes = passesContextPredicates,
) {
	const base = structuredClone(BASE)
	base.runtime = { user: { primaryRole: role }, workspace: {} }
	return buildProfiledManifest({
		buildManifest,
		base,
		fragments: structuredClone(FRAGMENTS),
		profileFile: structuredClone(layout),
		passes,
		theming,
	}).nav
}

// @spec openspec/specs/navigation/spec.md#scenario-the-brand-block-names-the-instance
test('the simple navigation opens with the brand block, named after the instance', () => {
	assert.deepEqual(buildNav(SIMPLE, 'instructor').brand, {
		name: 'learniq',
		caption: 'Gemeente Zuiddrecht',
		logo: '/apps/theming/image/logo?v=1',
	})
	assert.ok(!/Zuiddrecht|Gemeente|school/i.test(JSON.stringify(SIMPLE.nav.brand)))
})

// @spec openspec/specs/navigation/spec.md#scenario-the-instance-has-no-theming-answer
test('a theming value the instance does not answer stays empty, never a guess', () => {
	assert.deepEqual(buildNav(SIMPLE, 'instructor', null).brand, {
		name: 'learniq',
		caption: '',
		logo: '',
	})
	assert.equal(buildNav(SIMPLE, 'instructor', { name: 'X' }).brand.logo, '')
})

// @spec openspec/specs/navigation/spec.md#scenario-the-button-follows-the-role
test('the primary button opens the register of today, for the Today roles only', () => {
	for (const role of TODAY_ROLES) {
		const action = buildNav(SIMPLE, role).primaryAction
		assert.deepEqual(
			action,
			{
				label: 'Fill in attendance',
				icon: 'ClipboardCheckOutline',
				route: 'RollCall',
				// Drawn as the board's solid button (nextcloud-vue 2.64.0).
				solid: true,
			},
			role,
		)
		const page = build(SIMPLE, role).pages.find(
			(candidate) => candidate.id === action.route,
		)
		assert.ok(page && !page.route.includes(':'), role)
	}
	for (const role of ROLES.filter((role) => !TODAY_ROLES.includes(role))) {
		assert.equal(buildNav(SIMPLE, role).primaryAction, undefined, role)
	}
	// Nothing to judge the gate with: no button, the safe side.
	assert.equal(
		buildNav(SIMPLE, 'instructor', THEMING, null).primaryAction,
		undefined,
	)
	assert.ok(readText('src/icons.js').includes('ClipboardCheckOutline'))
	assert.equal(
		readJson('l10n/source/nl.json').translations['Fill in attendance'],
		'Aanwezigheid invullen',
	)
})

test('the full profile has no brand and no button, and main.js reads the theming capabilities', () => {
	assert.equal(FULL.nav, undefined)
	assert.deepEqual(build(FULL, 'instructor').nav, BASE.nav)
	assert.ok(readText('src/main.js').includes('navTheming(getCapabilities())'))
})

test('both profiles keep the page search, a second way to every page (WCAG 2.4.5)', () => {
	assert.equal(BASE.nav.pageSearch, true)
	assert.equal(build(FULL, 'instructor').nav.pageSearch, true)
	assert.equal(build(SIMPLE, 'instructor').nav.pageSearch, true)
})

// @spec openspec/specs/dashboard/spec.md#scenario-the-columns-hold-what-the-board-draws
test('Today sits in two columns as the board draws it', () => {
	const placed = (id) => TEACHER.layout.find((item) => item.widgetId === id)
	// LqDashboard has no week strip: the main column is the lessons of today
	// and the signals in my groups.
	const main = ['today-lessons', 'today-signals']
	for (const id of main) {
		assert.equal(placed(id).gridX, 0, id)
		assert.equal(placed(id).gridWidth, 8, id)
	}
	// Row 3: the greeting on the ground is one row high (LqDashboard).
	assert.equal(placed(main[0]).gridY, 3)
	for (let at = 1; at < main.length; at++) {
		assert.ok(placed(main[at]).gridY > placed(main[at - 1]).gridY, main[at])
	}
	const tiles = TEACHER.widgets.filter((widget) => widget.type === 'stat')
	for (const tile of tiles) {
		const item = placed(tile.id)
		// Side by side atop the side column, as LqToday draws its tiles. The
		// horizontal card cut its label to "Assignm" at two columns (seen
		// live, 6 October 2026); the stacked tile puts the label on a line of
		// its own above the number, so two columns hold it.
		assert.equal(tile.content.layout, 'stacked', tile.id)
		assert.ok(item.gridX === 8 || item.gridX === 10, tile.id)
		assert.equal(item.gridWidth, 2, tile.id)
	}
	const tileRows = tiles.map((tile) => placed(tile.id).gridY)
	assert.deepEqual(tileRows, [3, 3])
	// Absent in my lessons sits right under the two tiles (board vaartveld/LqToday).
	assert.equal(placed('today-absent').gridY, 5)
	assert.equal(placed('today-absent').gridX, 8)
	const grid = placed('today-dashboards')
	assert.equal(grid.gridWidth, 12)
	assert.ok(
		grid.gridY
			>= Math.max(
				...TEACHER.layout
					.filter((item) => item.id !== grid.id)
					.map((item) => item.gridY + item.gridHeight),
			),
	)
})

test('My lessons today reads her own lessons and fills a register in place', () => {
	const lessons = TEACHER.widgets.find((widget) => widget.id === 'today-lessons')
	assert.equal(lessons.type, 'record-list')
	assert.equal(lessons.content.endpointSource.url, '/apps/learniq/api/today/lessons')
	assert.equal(lessons.content.endpointSource.responsePath, 'lessons')
	// Only a lesson to fill in carries the action, and it opens the roll call the row names.
	assert.equal(lessons.content.rowAction.type, 'navigate')
	assert.equal(lessons.content.rowAction.label, '')
	assert.deepEqual(lessons.content.rowAction.labels, { field: 'state', map: { open: 'Fill in' } })
	assert.equal(lessons.content.rowAction.target, '@object.fillPath')
	const routes = readFileSync(new URL('../../appinfo/routes.php', import.meta.url), 'utf8')
	assert.match(routes, /'todayFirst#lessons', 'url' => '\/api\/today\/lessons'/)
})

// @spec openspec/specs/dashboard/spec.md#scenario-the-two-lists-open-what-they-show
test('the two lists on Today open what they show', () => {
	const pages = build(SIMPLE, 'instructor').pages
	const pageOf = (name) => pages.find((candidate) => candidate.id === name)
	const lists = TEACHER.widgets.filter(
		(widget) => widget.type === 'object-table',
	)
	// Three since attendance-warns-before-the-threshold added Nearly 16 hours;
	// two since My lessons today reads the teacher's own lessons from an
	// endpoint (board vaartveld/LqToday).
	assert.equal(lists.length, 2)
	for (const list of lists) {
		const { source, columns, rowRoute, viewAllRoute } = list.content
		const schema = schemaOf(source.schema)
		for (const field of [
			...Object.keys(source.filter),
			...columns.map((column) => column.key),
		]) {
			assert.ok(
				Object.hasOwn(schema.properties, field),
				`${list.id}: no field ${field}`,
			)
		}
		// A read model with nothing beyond its list (the summary) opens no row.
		if (rowRoute !== undefined) {
			const detail = pageOf(rowRoute)
			assert.equal(detail.type, 'detail', list.id)
			assert.ok(detail.route.endsWith('/:id'), list.id)
			assert.equal(schemaOf(detail.config.schema).slug, schema.slug, list.id)
		}
		const index = pageOf(viewAllRoute.name)
		assert.equal(index.type, 'index', list.id)
		assert.ok(!index.route.includes(':'), list.id)
		assert.equal(schemaOf(index.config.schema).slug, schema.slug, list.id)
		// The same filter: in the address, or carried by the list itself.
		assert.deepEqual(
			asQuery({
				...(index.config.filter || {}),
				...(viewAllRoute.query || {}),
			}),
			asQuery(source.filter),
			list.id,
		)
		assert.equal(list.content.hideHeader, true, list.id)
		assert.ok(list.content.emptyText, list.id)
	}
	// The flags list is the attention card's own count, opened the same way.
	const flags = lists.find((list) => list.id === 'today-signals')
	const card = TEACHER.widgets.find((widget) => widget.type === 'banner')
	assert.deepEqual(
		flags.content.source.filter,
		card.content.visibleWhen.source.filter,
	)
	assert.equal(flags.content.viewAllRoute.name, card.content.actions[0].route.name)
})

// @spec openspec/specs/navigation/spec.md#scenario-the-brand-block-shows-the-emblem-not-the-wordmark
test('the brand block shows the emblem, not the whole wordmark, when the set ships one', () => {
	// The board's brand block holds the shield only; the theming logo is the
	// full wordmark, which then stood twice beside the app name (seen live on
	// decidiq, 6 October 2026).
	assert.equal(SIMPLE.nav.brand.logo, '@theming.emblem|@theming.logo')
	const brand = buildNav(
		SIMPLE,
		'instructor',
		navTheming({
			theming: THEMING,
			nldesign: { logos: { emblem: '/apps/thematiq/img/emblem.svg' } },
		}),
	).brand
	assert.equal(brand.logo, '/apps/thematiq/img/emblem.svg')
	assert.equal(brand.caption, 'Gemeente Zuiddrecht')
})

test('the brand block falls back to the theming logo without an emblem, and is empty without either', () => {
	const fallback = buildNav(
		SIMPLE,
		'instructor',
		navTheming({ theming: THEMING, nldesign: { logos: {} } }),
	).brand
	assert.equal(fallback.logo, '/apps/theming/image/logo?v=1')
	const neither = buildNav(
		SIMPLE,
		'instructor',
		navTheming({ theming: { name: 'X' } }),
	).brand
	assert.equal(neither.logo, '')
})

test('navTheming reads the emblem from thematiq, and an empty string when there is none', () => {
	assert.equal(
		navTheming({ nldesign: { logos: { emblem: '/e.svg' } } }).emblem,
		'/e.svg',
	)
	assert.equal(navTheming({ theming: THEMING }).emblem, '')
	assert.equal(navTheming({ nldesign: { logos: { emblem: 42 } } }).emblem, '')
	assert.deepEqual(navTheming(null), { emblem: '' })
	assert.equal(navTheming({ theming: THEMING }).name, 'Gemeente Zuiddrecht')
})

test('Today opens with the page header, as on the board, and the navigation ends in Settings and Help', () => {
	// LqDashboard: the page header names the page with its h1 and the date
	// under it, and carries Today's register; no greeting widget repeats it.
	assert.notEqual(TODAY.config.showHeader, false)
	assert.equal(TODAY.config.greeting, 'date')
	assert.equal(TODAY.config.description, undefined)
	assert.equal(TODAY.config.showWidgetActions, false)
	assert.equal(
		TEACHER.widgets.some((widget) => widget.type === 'header'),
		false,
	)
	assert.equal(
		TEACHER.layout.some((item) => item.widgetId === 'today-greeting'),
		false,
	)
	const register = TODAY.config.headerActions.find(
		(action) => action.id === 'open-roll-call',
	)
	assert.equal(SIMPLE.nav.primaryAction.route, register.target)
	for (const tile of TEACHER.widgets.filter(
		(widget) => widget.type === 'stat',
	)) {
		assert.equal(tile.content.layout, 'stacked', tile.id)
	}
	// Report a concern left the footer for the pupil's page (Ruben, 7 October
	// 2026): the footer is Settings and Help, as the board draws it.
	assert.deepEqual(SIMPLE.nav.footer, ['settings', 'help'])
	assert.equal(SIMPLE.nav.help.href, 'https://learniq.conduction.nl')
	assert.equal(FULL.nav, undefined)
})

test('Report a concern is an action on the pupil page, the same form pre-filled with the pupil, and its page stays', () => {
	const full = build(FULL, 'admin')
	const simple = build(SIMPLE, 'admin')
	const reportPage = full.pages.find((page) => page.id === 'ReportConcern')
	// The form the menu entry opened: the Report a concern page lists and
	// creates concern-report objects in the learniq register.
	assert.deepEqual(
		{ register: reportPage.config.register, schema: reportPage.config.schema },
		{ register: 'learniq', schema: 'concern-report' },
	)
	const pupil = simple.pages.find((page) => page.id === 'LearnerProfileDetail')
	const action = pupil.config.headerActions.find(
		(item) => item.id === 'report-a-concern',
	)
	// The board's Zorg melden dialog, which writes a concern-report.
	assert.equal(action.type, 'open-modal')
	assert.equal(action.target, 'ConcernReportDialog')
	// Pre-filled with the pupil whose page it is.
	assert.deepEqual(action.props, { learnerId: '@objectId' })
	// The page keeps its address in both profiles; the full menu keeps the
	// entry, and the full pupil page does not offer it.
	assert.ok(
		simple.pages.some(
			(page) =>
				page.id === 'ReportConcern' && page.route === '/report-a-concern',
		),
	)
	assert.ok(flat(full.menu).some((item) => item.id === 'ReportConcernMenu'))
	assert.ok(!flat(simple.menu).some((item) => item.id === 'ReportConcernMenu'))
	const fullPupil = full.pages.find((page) => page.id === 'LearnerProfileDetail')
	assert.ok(!(fullPupil.config.headerActions ?? []).some((item) => item.id === 'report-a-concern'))
	assert.deepEqual(Object.keys(ACTION_OVERLAYS[0]).sort(), ['configAppend', 'id'])
})

// @spec openspec/specs/confidential-counsel/spec.md#scenario-a-pupils-own-report-asks-no-pupil
test('the pupil field on a concern report is optional and opens nothing to anyone else', () => {
	const schema = schemaOf('concern-report')
	const field = schema.properties.learnerId
	assert.equal(field.format, 'uuid')
	assert.equal(field.$ref, 'LearnerProfile')
	assert.ok(
		!schema.required.includes('learnerId'),
		"a pupil's own report has no pupil field",
	)
	assert.equal(schema.version, '0.2.0')
	// Read stays with the counsellors and the person who filed it; the new
	// field changes no rule and carries no property-level read of its own.
	assert.deepEqual(schema.authorization.read, [
		'confidential-counsellors',
		{ group: 'authenticated', match: { reporterId: '$userId' } },
	])
	assert.equal(field.authorization, undefined)
	// Nothing points back: the learner profile does not list reports.
	const learner = schemaOf('learner-profile')
	assert.ok(!JSON.stringify(learner).includes('ConcernReport'))
	// Dutch label and help text.
	const dutch = readJson('l10n/source/nl.json').translations
	assert.equal(dutch[field.title], 'Leerling')
	assert.ok(dutch[field.description])
	// The pupil's own form asks no pupil: the Report a concern page and the
	// start-page button leave the field out.
	const page = build(FULL, 'learner').pages.find(
		(item) => item.id === 'ReportConcern',
	)
	assert.deepEqual(page.config.excludeFields, ['learnerId'])
})

test('pupils and guardians get Report a concern as a button on their start page, nobody else does', () => {
	for (const role of ROLES) {
		const page = build(SIMPLE, role).pages.find(
			(item) => item.id === 'Dashboard',
		)
		const ids = (page.config?.headerActions || []).map((action) => action.id)
		if (CONCERN_ROLES.includes(role)) {
			assert.deepEqual(ids, ['report-a-concern'], role)
			const action = page.config.headerActions[0]
			assert.equal(action.schema, 'concern-report')
			assert.deepEqual(action.excludeFields, ['learnerId'])
			assert.equal(action.props, undefined)
		} else {
			assert.ok(!ids.includes('report-a-concern'), role)
		}
		const full = build(FULL, role).pages.find((item) => item.id === 'Dashboard')
		assert.equal(full.config?.headerActions, undefined, role)
	}
	// The start page hands the buttons to its dashboard.
	const source = readText('src/views/LearniqDashboards.vue')
	assert.match(source, /:headerActions="headerActions"/)
})

/**
 * The foldout of one role in the order CnAppNav draws it: the settings
 * section by order, then the footer entries a declared footer leaves out.
 *
 * @param {string} role The primary role.
 * @return {Array<string>} Labels, captions prefixed with `#`.
 */
function foldoutOf(role) {
	const items = shown(build(SIMPLE, role)).sort((a, b) => a.order - b.order)
	const label = (item) => (isCaption(item) ? '#' : '') + item.label
	return [
		...items.filter((item) => sectionOf(item) === 'settings'),
		...items.filter((item) => sectionOf(item) === 'footer'),
	].map(label)
}

// @spec openspec/specs/navigation/spec.md#scenario-features--roadmap-renders-in-the-foldout
test('the foldout groups as the board draws it: roadmap and marketplace under About the app', () => {
	const fold = foldoutOf('admin')
	const about = fold.indexOf('#About the app')
	assert.deepEqual(fold.slice(0, 4), ['#Reports and automation', 'Reports', 'Flows', 'xAPI statements'])
	assert.equal(fold[4], '#Set up the app')
	assert.ok(fold.indexOf('School-year rollover') > 4 && fold.indexOf('School-year rollover') < about)
	assert.deepEqual(fold.slice(about, about + 3), ['#About the app', 'Marketplace', 'Features & roadmap'])
	assert.deepEqual(SIMPLE.nav.footer, ['settings', 'help'])
	// ADR-114 Decision 1: the full layout leaves Features & roadmap in the footer.
	assert.ok(!FULL.settingsSection.includes('FeaturesRoadmapMenu'))
})

// @spec openspec/specs/data-exchange/spec.md#scenario-other-roles-do-not-see-uitwisselingen
test('Exchanges is one admin-only foldout entry that opens the jobs and links the gate pages', () => {
	for (const layout of [FULL, SIMPLE]) {
		assert.ok(layout.settingsSection.includes('DataExchange'))
		assert.ok(!layout.settingsSection.includes('ImportExportToolsMenu'))
	}
	assert.ok(SIMPLE.removals.includes('ImportExportToolsMenu'))
	for (const role of ROLES) {
		const entry = shown(build(SIMPLE, role)).find((item) => item.id === 'DataExchange')
		assert.equal(!!entry, role === 'admin', role)
		assert.equal(entry?.section ?? 'settings', 'settings', role)
	}
	const jobs = build(SIMPLE, 'admin').pages.find((page) => page.id === 'ExchangeJobs')
	assert.equal(jobs.route, '/data-exchange/jobs')
	assert.deepEqual(
		jobs.config.headerActions.map((action) => action.route),
		['ExchangeRejections', 'TeldatumChecks', 'DossierReviews'],
	)
})

// @spec openspec/specs/navigation/spec.md#scenario-a-learner-has-no-leerlingen-group
test('learners and guardians get no Learners caption', () => {
	for (const role of ['learner', 'guardian']) {
		const captions = shown(build(SIMPLE, role)).filter(isCaption).map((item) => item.id)
		assert.ok(!captions.includes('LearnersCaption'), role)
		assert.ok(captions.includes('TeachingCaption'), role)
	}
})

// @spec openspec/specs/dashboard/spec.md#scenario-a-teacher-switches-today-to-the-mentor-view
// @spec openspec/specs/dashboard/spec.md#scenario-mevrouw-kramer-as-mentor
// @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansen-opens-today
test('Today offers the role choice Docent | Mentor as the board draws it', () => {
	assert.deepEqual(
		TODAY.config.views.map((view) => [view.id, view.label]),
		[['school', 'School today'], ['teacher', 'Teacher'], ['mentor', 'Mentor'], ['bpv', 'BPV coach']],
	)
	// A view that is not offered is skipped, so a teacher still opens on Teacher.
	assert.equal(TODAY.config.defaultView, 'school')
	assert.deepEqual(TODAY.config.layout, [])
	const placed = new Set([...SCHOOL.layout, ...TEACHER.layout, ...MENTOR.layout, ...BPV.layout].map((item) => item.widgetId))
	for (const widget of TODAY.config.widgets) {
		assert.ok(placed.has(widget.id), `${widget.id} is placed in no view`)
	}
})

// @spec openspec/specs/dashboard/spec.md#scenario-jeroen-smit-opens-today
test('a head gets the School today view, the first card with her tiles right under it, and no Teacher view', () => {
	// Board vaartveld/LqRoleC: the teamleider's Today has no view switch and
	// no teacher widgets; the head's four tiles sit right under the first card.
	const counts = '/apps/learniq/api/today/counts'
	const condition = (id) => TODAY.config.views.find((view) => view.id === id).visibleWhen
	assert.deepEqual(condition('school'), { endpoint: counts, field: 'role', op: 'eq', value: 'head' })
	assert.deepEqual(condition('teacher'), { endpoint: counts, field: 'role', op: 'neq', value: 'head' })
	const rows = [...SCHOOL.layout].sort((a, b) => a.gridY - b.gridY).map((item) => [item.widgetId, item.gridX, item.gridWidth])
	assert.deepEqual(rows, [
		['today-first-rule', 0, 12],
		['today-role-tiles', 0, 12],
		['today-per-year', 0, 8],
		['today-dropped', 8, 4],
		['today-leave', 8, 4],
		['today-to-report', 0, 8],
		['today-school-talks', 8, 4],
		['today-dashboards', 0, 12],
	])
	// Te melden bij leerplicht: one row per pupil, her lesson hours at its end, beside Lesuitval vandaag.
	const report = TODAY.config.widgets.find((widget) => widget.id === 'today-to-report')
	assert.deepEqual(report.content.endpointSource, { url: '/apps/learniq/api/today/to-report', responsePath: 'rows' })
	assert.equal(report.content.trailing, '{hours}')
	const reportItem = SCHOOL.layout.find((item) => item.widgetId === 'today-to-report')
	const droppedItem = SCHOOL.layout.find((item) => item.widgetId === 'today-dropped')
	// Afwezigheid en resultaten per leerjaar: the first card of the left column, a table of five columns.
	const perYear = TODAY.config.widgets.find((widget) => widget.id === 'today-per-year')
	assert.deepEqual(perYear.content.endpointSource, { url: '/apps/learniq/api/today/per-year', responsePath: 'rows' })
	assert.equal(perYear.content.presentation, 'table')
	assert.deepEqual(perYear.content.columns.map((column) => column.value), ['{year}', '{present}', '{unexcused}', '{average}', '{insufficient}'])
	const perYearItem = SCHOOL.layout.find((item) => item.widgetId === 'today-per-year')
	assert.equal(perYearItem.gridY, droppedItem.gridY)
	assert.equal(reportItem.gridY, perYearItem.gridY + perYearItem.gridHeight)
	assert.equal(reportItem.headerLink.route, 'AttendanceRecords')
	// Lesuitval vandaag: one row per teacher, the lesson hours at its end.
	const dropped = TODAY.config.widgets.find((widget) => widget.id === 'today-dropped')
	assert.deepEqual(dropped.content.endpointSource, { url: '/apps/learniq/api/today/dropped', responsePath: 'rows' })
	assert.equal(dropped.content.trailing, '{hours}')
	// Verlofaanvragen: the requests that wait for a decision, each opening its request.
	const leave = TODAY.config.widgets.find((widget) => widget.id === 'today-leave')
	assert.deepEqual(leave.content.endpointSource, { url: '/apps/learniq/api/today/leave', responsePath: 'rows' })
	// The board's teal pill '2 nieuw', read from the answer's translated count.
	assert.deepEqual(leave.content.headerPillFrom, { path: 'pill', variant: 'teal' })
	assert.equal(leave.content.headerCount, undefined)
	assert.equal(leave.content.rowAction.target, '@object.openPath')
	// Mentorgesprekken: the planned count over the school with a bar, under Verlofaanvragen; the days and the
	// booking deadline read from the same answer.
	const talks = TODAY.config.widgets.find((widget) => widget.id === 'today-school-talks')
	assert.deepEqual(talks.content.endpointSource, { url: '/apps/learniq/api/today/school-talks', responsePath: 'rows' })
	assert.deepEqual(talks.content.bar, { valueField: 'planned', maxField: 'total' })
	assert.deepEqual(talks.content.footnote, { path: 'closing', text: '{value}' })
	const leaveItem = SCHOOL.layout.find((item) => item.widgetId === 'today-leave')
	const talksItem = SCHOOL.layout.find((item) => item.widgetId === 'today-school-talks')
	assert.equal(talksItem.gridY, leaveItem.gridY + leaveItem.gridHeight)
	const first = SCHOOL.layout.find((item) => item.widgetId === 'today-first-rule')
	const tiles = SCHOOL.layout.find((item) => item.widgetId === 'today-role-tiles')
	assert.equal(tiles.gridY, first.gridY + first.gridHeight)
})

test('the BPV view is offered to a school coach and counts only her own placements', () => {
	// bpv-coach-today-and-placement-board T5 (LqRoleB): her First today, her
	// visits of the week as day columns, her students per phase.
	const view = TODAY.config.views.find((candidate) => candidate.id === 'bpv')
	const mine = { schoolCoachId: '@me' }
	assert.deepEqual(view.visibleWhen, {
		source: { register: 'learniq', schema: 'bpv-placement', filter: mine },
		op: 'gt',
		value: 0,
	})
	const week = BPV.widgets.find((widget) => widget.type === 'week-strip')
	assert.equal(week.content.source.schema, 'bpv-visit')
	assert.deepEqual(week.content.source.filter, { ...mine, lifecycle: 'planned' })
	assert.equal(week.content.dateField, 'plannedAt')
	const phases = BPV.widgets.find((widget) => widget.type === 'stat-grid')
	const register = readJson('lib/Settings/learniq_register.json')
	const order = register.components.schemas.BpvPlacement.properties.phase.enum
	assert.deepEqual(phases.content.cells.map((cell) => cell.key), order)
	for (const cell of phases.content.cells) {
		assert.deepEqual(cell.source, {
			register: 'learniq',
			schema: 'bpv-placement',
			metric: 'count',
			filter: { ...mine, phase: cell.key },
		})
		assert.deepEqual(cell.route, { name: 'BpvPlacements', query: { _view: 'board', phase: cell.key } })
	}
	assert.deepEqual(phases.headerLink.query, { _view: 'board' })
	// Her hours waiting per company, the longest waiting first, from the server.
	const hours = BPV.widgets.find((widget) => widget.type === 'record-list')
	assert.deepEqual(hours.content.endpointSource, { url: '/apps/learniq/api/today/bpv-hours', responsePath: 'companies' })
	assert.equal(hours.content.title, '{company}')
	for (const item of BPV.layout) {
		assert.ok(item.gridX + item.gridWidth <= 12, `${item.widgetId} is too wide`)
	}
	// Every page the view opens is one the full menu offers a teacher.
	const offered = reachable(build(FULL, 'instructor'))
	const links = [
		...phases.content.cells.map((cell) => routeName(cell.route)),
		phases.headerLink.route,
		week.content.moreRoute,
		...BPV.layout.map((item) => item.headerLink?.route).filter(Boolean),
	]
	for (const link of links) {
		assert.ok(offered.has(link), `a teacher gets a link to ${link}`)
	}
})

test('the Mentor view lists the signals in her class per pupil and counts her open attendance flags', () => {
	const mine = { lifecycle: 'open', mentorId: '@me' }
	const list = MENTOR.widgets.find((widget) => widget.id === 'mentor-signals')
	const tile = MENTOR.widgets.find((widget) => widget.type === 'stat')
	// Board vaartveld/LqRoleB 'Signalen in mijn klas': one row per pupil with its kind, read from the server.
	assert.equal(list.type, 'record-list')
	assert.equal(list.content.endpointSource.url, '/apps/learniq/api/today/mentor-signals')
	assert.equal(list.content.pill.field, 'kindLabel')
	assert.deepEqual(tile.content.source.filter, mine)
	assert.deepEqual(tile.content.route, { name: 'AttendanceFlags', query: mine })
	assert.ok(tile.content.label.length <= 18, tile.content.label)
	for (const item of MENTOR.layout) {
		assert.ok(item.gridX + item.gridWidth <= 12, `${item.widgetId} is too wide`)
	}
})

/**
 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-a-student-finds-the-disclosure-in-the-navigation
 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-an-admin-finds-the-same-entry
 */
test('a learner and an admin reach the AI processing disclosure from the menu, in both structures', () => {
	const opensDisclosure = (item) =>
		item.route === 'AiProcessingDisclosure'
		|| item.route?.name === 'AiProcessingDisclosure'
	for (const layout of [SIMPLE, FULL]) {
		const entries = {}
		for (const role of ['learner', 'admin', 'compliance-officer']) {
			const manifest = build(layout, role)
			const hits = shown(manifest).filter(opensDisclosure)
			assert.ok(hits.length > 0, `${role} has no entry to the disclosure`)
			entries[role] = hits.map((item) => item.id).sort()
			assert.ok(
				manifest.pages.some((page) => page.id === 'AiProcessingDisclosure'),
				'the disclosure page exists',
			)
		}
		// The same entry for every one of them; the edit mode is the page's own
		// choice (aiDisclosureText.test.mjs).
		assert.deepEqual(entries.learner, entries.admin)
		assert.deepEqual(entries.learner, entries['compliance-officer'])
	}
})

// @spec openspec/specs/dashboard/spec.md#scenario-no-new-top-level-menu-entry-is-added
test('no menu entry is named for global search, in either profile and for any role', () => {
	const namedForSearch = (item) =>
		[item.id, item.route, item.label, item.name]
			.filter((value) => typeof value === 'string')
			.some((value) => /global[\s_-]?search/i.test(value))

	for (const layout of [FULL, SIMPLE]) {
		for (const role of ROLES) {
			const manifest = build(layout, role)
			const entries = flat(manifest.menu)
			assert.ok(entries.length > 0, `${role} has a menu`)
			assert.deepEqual(
				entries.filter(namedForSearch).map((item) => item.id),
				[],
				`${role} has no menu entry named for global search`,
			)
			// The fast finder lives on the People dashboard page, not in the menu.
			assert.ok(
				!entries.some(
					(item) => item.id === 'GroupPeople' && (item.children || []).some(namedForSearch),
				),
				'GroupPeople has no search child',
			)
		}
	}
})

/**
 * The main sidebar of a role as a reader sees it: Dutch labels in menu order,
 * a caption written as `# <label>`, and whether an entry has sub-items.
 *
 * @param {string} role The primary role.
 * @return {Array<{text: string, hasChildren: boolean}>} The entries.
 */
function dutchSidebar(role) {
	const dutch = readJson('l10n/source/nl.json').translations
	return shown(build(SIMPLE, role))
		.filter((item) => sectionOf(item) === 'main')
		.sort((a, b) => a.order - b.order)
		.map((item) => ({
			text: (isCaption(item) ? '# ' : '') + (dutch[item.label] || item.label),
			hasChildren: Array.isArray(item.children) && item.children.length > 0,
		}))
}

test('a teacher\'s sidebar holds ten items in three blocks, Onderwijs and Leerlingen without sub-items', () => {
	const sidebar = dutchSidebar('instructor')
	assert.deepEqual(sidebar.map((item) => item.text), [
		'Vandaag', 'Mijn leren', 'Groepen',
		'# Onderwijs', 'Mijn rooster', 'Lessen en opdrachten', 'Cijfers',
		'# Leerlingen', 'Leerlingen', 'Aanwezigheid', 'Voortgang', 'Zorg en dossier',
	])
	assert.equal(sidebar.filter((item) => !item.text.startsWith('# ')).length, 10)
	assert.deepEqual(sidebar.filter((item) => item.hasChildren), [], 'no entry shows a disclosure control')
})

test('a coordinator\'s Onderwijs block reads Mijn rooster, Roosters and Lessen en opdrachten', () => {
	const texts = dutchSidebar('coordinator').map((item) => item.text)
	const onderwijs = texts.slice(texts.indexOf('# Onderwijs') + 1, texts.indexOf('# Leerlingen'))
	assert.deepEqual(onderwijs, ['Mijn rooster', 'Roosters', 'Lessen en opdrachten'])
})

// @spec openspec/specs/dashboard/spec.md#scenario-people-dashboard-manage-lists-link-into-the-people-leaves
test('the People dashboard is a declared page whose lists open the people leaves', () => {
	const pages = build(FULL, 'admin').pages
	const pageOf = (name) => pages.find((candidate) => candidate.id === name)
	const people = pageOf('PeopleDashboard')
	assert.equal(people.type, 'dashboard')
	assert.equal(people.component, undefined)
	const widgets = people.config.widgets
	const placed = people.config.layout.map((item) => item.widgetId).sort()
	assert.deepEqual(placed, widgets.map((widget) => widget.id).sort())
	assert.equal(widgets.filter((widget) => widget.type === 'stat').length, 4)
	assert.equal(widgets[0].type, 'GlobalSearchWidget')
	const lists = widgets.filter((widget) => widget.type === 'object-table')
	assert.deepEqual(
		lists.map((list) => list.content.viewAllRoute.name),
		['LearnerProfiles', 'Enrolments', 'AttendanceRecords', 'Credentials'],
	)
	for (const list of lists) {
		const { source, columns, rowRoute, viewAllRoute } = list.content
		const schema = schemaOf(source.schema)
		for (const column of columns) {
			assert.ok(Object.hasOwn(schema.properties, column.key), `${list.id}: no field ${column.key}`)
		}
		for (const relation of source.extend || []) {
			assert.ok(Object.hasOwn(schema.properties, relation), `${list.id}: no relation ${relation}`)
		}
		const detail = pageOf(rowRoute)
		assert.equal(detail.type, 'detail', list.id)
		assert.equal(schemaOf(detail.config.schema).slug, schema.slug, list.id)
		const index = pageOf(viewAllRoute.name)
		assert.equal(index.type, 'index', list.id)
		assert.equal(schemaOf(index.config.schema).slug, schema.slug, list.id)
		assert.equal(list.content.hideHeader, true, list.id)
		assert.ok(list.content.emptyText, list.id)
	}
})

// @spec openspec/specs/navigation/spec.md#scenario-the-set-up-lists-are-in-settings
test('the settings foldout of the simple menu holds what the full one holds, and the set-up lists', () => {
	const settingsIds = (layout) => shown(build(layout, 'admin'))
		.filter((item) => sectionOf(item) === 'settings' && !isCaption(item))
		.map((item) => item.id)
	const simple = settingsIds(SIMPLE)
	for (const id of settingsIds(FULL)) {
		assert.ok(simple.includes(id), `${id} is in settings in the full structure but not in the simple one`)
	}
	for (const id of [
		'CourseTemplatesMenu',
		'ReportPeriodsMenu',
		'RoomsMenu',
		'DisplayScreensMenu',
		'Locations',
		'Schools',
		'Staff',
		'FeeItemsMenu',
		'AdmissionsRoundsMenu',
		'ConferenceRoundsMenu',
		'CoursePackageImportMenu',
		'CoursePackageExportMenu',
		'DataExchange',
	]) {
		assert.ok(simple.includes(id), `${id} is not in the simple settings foldout`)
	}
})

// @spec openspec/specs/navigation/spec.md#scenario-an-administrator-opens-learniq-on-the-simple-structure
test('an administrator is not offered Courses, Assignments, the register of today or Enrolments as menu entries', () => {
	const labels = mainOf(build(SIMPLE, 'admin')).map((item) => item.label)
	for (const label of ['Courses', 'Assignments', 'Enrolments', "Today's register"]) {
		assert.ok(!labels.includes(label), `${label} is a main entry for an administrator`)
	}
})

// @spec openspec/specs/navigation/spec.md#scenario-a-list-that-left-the-menu-is-one-link-away
test('Attendance offers a link to the register of today, and the page it names still has a route', () => {
	const manifest = build(SIMPLE, 'instructor')
	const page = manifest.pages.find((candidate) => candidate.id === 'AttendanceRecords')
	assert.ok(page, 'the Attendance page is still in the manifest')
	const link = (page.config.headerActions || []).find((action) => action.id === 'open-roll-call')
	assert.ok(link, 'the Attendance page has no link to the register of today')
	assert.equal(link.route, 'RollCall')
	const target = manifest.pages.find((candidate) => candidate.id === link.route)
	assert.ok(target?.route, 'the register of today has no address of its own')
	assert.ok(
		!shown(manifest).some((item) => item.route === 'RollCall'),
		'the register of today is back in the menu, so it is not a list that left it',
	)
})

// @spec openspec/specs/dashboard/spec.md#scenario-instructor-sees-teaching--my-learning
test('an instructor opens Today on the teacher view with Docent and Mentor to choose, and keeps My learning', () => {
	const simple = build(SIMPLE, 'instructor')
	const main = mainOf(simple)
	assert.deepEqual([main[0].label, routeName(main[0].route)], ['Today', 'Dashboard'])
	assert.ok(main.some((item) => item.id === 'GroupMyLearning'), 'My learning stays in the menu')
	// The role choice is on the page, not a menu item per role.
	const routes = shown(simple).map((item) => routeName(item.route))
	assert.ok(!routes.includes('DashboardTeacher'))
	const today = simple.pages.find((page) => page.id === 'Dashboard')
	assert.equal(today.type, 'dashboard')
	const views = today.config.views.map((view) => view.id)
	assert.ok(views.includes('teacher') && views.includes('mentor'))
	// The school view is for a head only, so a teacher opens on Teacher.
	const school = today.config.views.find((view) => view.id === 'school')
	assert.deepEqual([school.visibleWhen.field, school.visibleWhen.op, school.visibleWhen.value], ['role', 'eq', 'head'])
	assert.equal(today.config.views.find((view) => view.id === 'teacher').visibleWhen.op, 'neq')
	// In the full structure the Teaching entry opens the teacher dashboard.
	const full = mainOf(build(FULL, 'instructor'))
	const teaching = full.find((item) => item.label === 'Teaching')
	assert.equal(routeName(teaching.route), 'DashboardTeacher')
	assert.ok(full.some((item) => item.id === 'GroupMyLearning'))
})

// @spec openspec/specs/dashboard/spec.md#scenario-learner-sees-only-the-my-learning-item-and-lands-on-it
test('a learner sees Today with no role choice, and Today is the role dashboard that opens on the student view', () => {
	const manifest = build(SIMPLE, 'learner')
	const main = mainOf(manifest)
	// "Today" (Vandaag) is the first entry and opens the page at `/`.
	assert.deepEqual([main[0].label, main[0].route], ['Today', 'Dashboard'])
	assert.equal(readJson('l10n/source/nl.json').translations.Today, 'Vandaag')
	const page = manifest.pages.find((item) => item.id === 'Dashboard')
	assert.equal(page.route, '/')
	// The Today overlay with its role choice is for the teaching roles only.
	assert.ok(!TODAY_ROLES.includes('learner'))
	assert.equal(page.type, 'custom')
	assert.equal(page.component, 'LearniqDashboards')
	assert.equal(page.config.views, undefined)
	assert.equal(page.config.viewsLabel, undefined)
	// No entry opens a teacher or admin dashboard for a learner.
	const routes = shown(manifest).map((item) => routeName(item.route))
	assert.ok(!routes.includes('DashboardTeacher'))
	assert.ok(!routes.includes('DashboardAdmin'))
	// With no role prop the page renders the server's default view, which is
	// `student` for a learner (DashboardRoleServiceTest::testNoGroupResolvesToLearnerStudent).
	assert.equal(page.props?.role, undefined)
	const source = readText('src/views/LearniqDashboards.vue')
	assert.match(source, /loadState\('learniq', 'dashboardRole', 'student'\)/)
})
