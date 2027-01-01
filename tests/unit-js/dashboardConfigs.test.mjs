// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The widget and layout declarations of the People and Learning dashboard
// pages, pinned as their components built them: every tile and its place on
// the grid. The role dashboards are pinned in dashboardRolePages.test.mjs.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const peopleGolden = JSON.parse(
	readFileSync(new URL('./fixtures/peopleDashboard.json', import.meta.url), 'utf8'),
)
const learningGolden = JSON.parse(
	readFileSync(new URL('./fixtures/learningDashboard.json', import.meta.url), 'utf8'),
)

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
