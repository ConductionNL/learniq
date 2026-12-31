// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The widget and layout declarations the role dashboards and the people
// dashboard hand to CnDashboardPage, pinned as they are built: every tile,
// its source and its place on the grid. The clock is frozen, so the
// "sessions to mark" filter reads the same day every run.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { mock, test } from 'node:test'
import { instanceOf, loadSfc } from './support/loadSfc.mjs'

const golden = JSON.parse(
	readFileSync(new URL('./fixtures/dashboardConfigs.json', import.meta.url), 'utf8'),
)

/**
 * The declarations of both dashboards, built on a fixed day.
 *
 * @return {Promise<object>} The declarations by name.
 */
const peopleGolden = JSON.parse(
	readFileSync(new URL('./fixtures/peopleDashboard.json', import.meta.url), 'utf8'),
)
const learningGolden = JSON.parse(
	readFileSync(new URL('./fixtures/learningDashboard.json', import.meta.url), 'utf8'),
)

async function buildAll() {
	mock.timers.enable({ apis: ['Date'], now: new Date('2026-03-04T10:00:00Z') })
	try {
		const roles = await loadSfc('src/views/LearniqDashboards.vue')
		const schoolWide = instanceOf(roles)
		const scoped = instanceOf(roles, {
			scope: { cohortIds: ['c1'], courseIds: ['k1'], learnerIds: ['p1', 'p2'], programmeIds: [] },
			scopePending: false,
		})
		const pending = instanceOf(roles, { scope: null, scopePending: true })
		const complianceView = instanceOf(await loadSfc('src/views/LearniqCompliance.vue'))
		return JSON.parse(
			JSON.stringify({
				admin: schoolWide.adminConfig,
				teacher: schoolWide.teacherConfig,
				teacherScoped: scoped.teacherConfig,
				teacherPending: pending.teacherConfig,
				student: schoolWide.studentConfig,
				complianceWidgets: complianceView.widgets,
				complianceLayout: complianceView.layout,
			}),
		)
	} finally {
		mock.timers.reset()
	}
}

test('the dashboards declare the same tiles, sources and grid as before', async () => {
	assert.deepEqual(await buildAll(), golden)
})

// @spec openspec/specs/dashboard/spec.md#scenario-people-dashboard-renders-one-cndashboardpage-with-people-kpis
test('the People dashboard page declares the tiles and grid its component built', () => {
	// The People dashboard was a component until learniq#4154; its tiles and
	// grid, pinned below as that component built them, now live in the manifest.
	const fragment = JSON.parse(
		readFileSync(new URL('../../src/manifest.d/people.json', import.meta.url), 'utf8'),
	)
	const config = fragment.pages.find((page) => page.id === 'PeopleDashboard').config
	assert.deepEqual(
		config.widgets.filter((widget) => widget.type === 'stat'),
		peopleGolden.widgets.filter((widget) => widget.type === 'stat'),
	)
	assert.deepEqual(config.layout, peopleGolden.layout)
	assert.deepEqual(
		config.widgets.map((widget) => widget.id),
		peopleGolden.widgets.map((widget) => widget.id),
	)
})

// @spec openspec/specs/dashboard/spec.md#scenario-learning-dashboard-renders-one-cndashboardpage-with-learning-kpis
test('the Learning dashboard page declares the tiles and grid its component built', () => {
	// The Learning dashboard was a component until learniq#4154; its course
	// count and grid, pinned below as that component built them, now live in
	// the manifest, and each of its six lists is an object-table on that grid.
	const fragment = JSON.parse(
		readFileSync(new URL('../../src/manifest.d/learning.json', import.meta.url), 'utf8'),
	)
	const page = fragment.pages.find((entry) => entry.id === 'LearningDashboard')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined)
	const config = page.config
	assert.deepEqual(
		config.widgets.filter((widget) => widget.type === 'stat'),
		learningGolden.widgets.filter((widget) => widget.type === 'stat'),
	)
	assert.deepEqual(config.layout, learningGolden.layout)
	assert.deepEqual(
		config.widgets.map((widget) => widget.id),
		learningGolden.widgets.map((widget) => widget.id),
	)
	const lists = config.widgets.filter((widget) => widget.type === 'object-table')
	assert.equal(lists.length, 6)
	assert.deepEqual(
		lists.map((widget) => widget.content.viewAllRoute.name),
		['Courses', 'Programmes', 'Assignments', 'Assessments', 'LearningPlans', 'GradeEntries'],
	)
	for (const widget of lists) {
		assert.equal(widget.content.source.limit, 6, widget.id)
	}
})

test('each build hands out fresh layout objects', async () => {
	for (const file of ['src/views/LearniqCompliance.vue']) {
		const view = await loadSfc(file)
		const first = instanceOf(view).layout
		first[0].gridX = 99
		assert.equal(instanceOf(view).layout[0].gridX, 0, file)
	}
})
