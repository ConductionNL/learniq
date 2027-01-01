// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The per-role dashboard pages and the start page are configuration:
// declared dashboard pages over registered widgets, with no page component.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/changes/custom-page-cleanup/specs/dashboard/spec.md

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const pages = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/dashboard.json'), 'utf8'),
).pages
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')

const golden = JSON.parse(
	readFileSync(resolve(root, 'tests/unit-js/fixtures/dashboardConfigs.json'), 'utf8'),
)

test('the teacher dashboard is a declared dashboard page with the grid its component built', () => {
	const page = pages.find((candidate) => candidate.id === 'DashboardTeacher')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined, 'it mounts no component')
	assert.deepEqual(page.config.layout.slice(0, golden.teacher.layout.length), golden.teacher.layout)
	const expected = {
		'kpi-engagement-score': ['TeacherEngagementTileWidget', { tile: 'score' }],
		'kpi-engagement-flags': ['TeacherEngagementTileWidget', { tile: 'flags' }],
		'teacher-courses': ['TeacherListWidget', { list: 'courses' }],
		'teacher-assignments': ['TeacherListWidget', { list: 'assignments' }],
		'teacher-sessions': ['TeacherListWidget', { list: 'sessions' }],
		'teacher-cohorts': ['TeacherListWidget', { list: 'cohorts' }],
		'teacher-course-day-parts': ['TeacherListWidget', { list: 'course-day-parts' }],
	}
	golden.teacher.widgets.forEach((widget, index) => {
		const declared = page.config.widgets[index]
		const [type, content] = expected[widget.id]
		assert.deepEqual(declared, { id: widget.id, title: widget.title, type, content }, widget.id)
	})
	assert.match(registry, /TeacherEngagementTileWidget: \{/)
	assert.match(registry, /TeacherListWidget: \{/)
	const admin = pages.find((candidate) => candidate.id === 'DashboardAdmin')
	for (const id of ['planner-today', 'administration-today']) {
		assert.deepEqual(
			page.config.widgets.find((widget) => widget.id === id),
			admin.config.widgets.find((widget) => widget.id === id),
			`${id} works as on the admin page`,
		)
	}
})

test('the learner dashboard is a declared dashboard page with the tiles and grid its component built', () => {
	const page = pages.find((candidate) => candidate.id === 'DashboardStudent')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined, 'it mounts no component')
	assert.deepEqual(page.config.layout, golden.student.layout)
	const [training, points] = page.config.widgets
	assert.deepEqual(training, { id: 'my-mandatory-training', title: 'My mandatory training', type: 'MyMandatoryTrainingWidget' })
	assert.deepEqual(points, golden.student.widgets[1])
	assert.match(registry, /MyMandatoryTrainingWidget: \{/, 'the training widget is registered')
})

test('the admin dashboard is a declared dashboard page with the tiles and grid its component built', () => {
	const page = pages.find((candidate) => candidate.id === 'DashboardAdmin')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined, 'it mounts no component')
	assert.deepEqual(page.config.layout.slice(0, golden.admin.layout.length), golden.admin.layout)
	const lists = { 'manage-courses': 'ManageCoursesWidget', 'manage-cohorts': 'ManageCohortsWidget', 'manage-programmes': 'ManageProgrammesWidget' }
	golden.admin.widgets.forEach((widget, index) => {
		const declared = page.config.widgets[index]
		if (widget.type === 'stat') {
			assert.deepEqual(declared, widget, `${widget.id} is the same stat tile`)
			return
		}
		assert.deepEqual(declared, { id: widget.id, title: widget.title, type: lists[widget.id] })
		assert.match(registry, new RegExp(`${lists[widget.id]}: \\{`), `${lists[widget.id]} is registered`)
	})
})

test('the admin page shows the planner and administration cards only to a reader their endpoint answers', () => {
	const { config } = pages.find((candidate) => candidate.id === 'DashboardAdmin')
	const planner = config.widgets.find((widget) => widget.id === 'planner-today')
	const administration = config.widgets.find((widget) => widget.id === 'administration-today')
	assert.equal(planner.type, 'PlannerTodayWidget')
	assert.deepEqual(planner.visibleWhen, { endpoint: '/apps/learniq/api/course-days/today', field: 'today', op: 'notEmpty' })
	assert.equal(administration.type, 'AdministrationTodayWidget')
	const url = '/apps/learniq/api/exam-registrations/today'
	assert.deepEqual(
		administration.visibleWhen.any.map((part) => [part.endpoint, part.field, part.op]),
		[[url, 'first', 'notEmpty'], [url, 'toIssue', 'notEmpty'], [url, 'expiring.rows', 'notEmpty'], [url, 'comingExams', 'notEmpty']],
		'the four parts hasAnything() checks',
	)
	assert.equal(config.gridFloat, false, 'a hidden card leaves no gap')
	for (const id of ['planner-today', 'administration-today']) {
		const cell = config.layout.find((item) => item.widgetId === id)
		assert.equal(cell.gridWidth, 12, `${id} spans the grid`)
	}
	assert.match(registry, /PlannerTodayWidget: \{/)
	assert.match(registry, /AdministrationTodayWidget: \{/)
})

test('the admin page keeps the role lines of the old subtitle, and its greeting', () => {
	const { config } = pages.find((candidate) => candidate.id === 'DashboardAdmin')
	assert.equal(config.greeting, 'date')
	assert.equal(config.title, 'Today')
	assert.deepEqual(Object.keys(config.descriptionByRole).sort(), ['confidential-counsellor', 'hr', 'team-lead'])
	assert.deepEqual(config.descriptionSchool, { register: 'learniq', schema: 'school', without: { hr: 'HR employee · school-wide, all locations' } })
})

test('the learner page keeps the role lines of the old subtitle, and its greeting', () => {
	const { config } = pages.find((candidate) => candidate.id === 'DashboardStudent')
	assert.equal(config.greeting, 'date')
	assert.deepEqual(Object.keys(config.descriptionByRole).sort(), ['confidential-counsellor', 'hr', 'team-lead'])
	assert.match(config.descriptionByRole.hr, /\{school\}/)
	assert.deepEqual(config.descriptionSchool, { register: 'learniq', schema: 'school', without: { hr: 'HR employee · school-wide, all locations' } })
})

test('the pass-through wrapper components and their registry entries are gone', () => {
	for (const id of ['DashboardAdmin', 'DashboardTeacher', 'DashboardStudent']) {
		assert.equal(existsSync(resolve(root, `src/views/${id}.vue`)), false, id)
		assert.doesNotMatch(registry, new RegExp(`\\b${id}\\b`), `${id} in the registry`)
	}
})

test('the start page at / is a declared dashboard page and the role component is gone', () => {
	const landing = pages.find((candidate) => candidate.id === 'Dashboard')
	assert.equal(landing.route, '/')
	assert.equal(landing.type, 'dashboard')
	assert.equal(landing.component, undefined, 'it mounts no component')
	assert.equal(existsSync(resolve(root, 'src/views/LearniqDashboards.vue')), false)
	assert.doesNotMatch(registry, /LearniqDashboards/)
})

test('the two Today cards read their own endpoint only when the page gives them no answer', () => {
	const cards = {
		PlannerTodayWidget: '/apps/learniq/api/course-days/today',
		AdministrationTodayWidget: '/apps/learniq/api/exam-registrations/today',
	}
	for (const [name, url] of Object.entries(cards)) {
		const source = readFileSync(resolve(root, `src/views/widgets/${name}.vue`), 'utf8')
		assert.ok(source.includes(`mixins: [todayAnswer('${url}')]`), `${name} reads ${url} through the shared mixin`)
		assert.doesNotMatch(source, /\(this\.today[,)]/, `${name} renders from the combined answer`)
	}
})

test('the Today mixin prefers the page\'s answer and reads its endpoint only without one', () => {
	// The mixin imports @nextcloud/axios, which needs a browser window, so
	// this checks its source rather than importing it under node.
	const source = readFileSync(resolve(root, 'src/mixins/todayAnswer.js'), 'utf8')
	assert.match(source, /return this\.today \?\? this\.loaded/)
	assert.match(source, /if \(this\.today === null\) \{\s*this\.load\(\)/)
	assert.match(source, /catch \{\s*this\.loaded = null/, 'a refusal leaves the card empty')
})

test('the landing page shows the reader\'s default view only, with the grids of the role pages', () => {
	const page = pages.find((candidate) => candidate.id === 'Dashboard')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.route, '/')
	assert.equal(page.component, undefined, 'it mounts no component')
	const roles = { admin: 'DashboardAdmin', teacher: 'DashboardTeacher', student: 'DashboardStudent' }
	assert.deepEqual(page.config.views.map((view) => view.id), Object.keys(roles))
	for (const view of page.config.views) {
		const rolePage = pages.find((candidate) => candidate.id === roles[view.id])
		assert.deepEqual(view.widgets, rolePage.config.widgets, `${view.id} widgets`)
		assert.deepEqual(view.layout, rolePage.config.layout, `${view.id} layout`)
		assert.deepEqual(view.visibleWhen, { endpoint: '/apps/learniq/api/dashboard-roles', field: 'default', op: 'eq', value: view.id }, `${view.id} shows only as the default`)
	}
	assert.equal(page.config.title, 'Today')
	assert.equal(page.config.greeting, 'date')
})
