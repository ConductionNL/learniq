// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The School detail page and the group page's notes and today's lessons are
// manifest configuration over the library's widgets. These tests pin that
// configuration, so a change that drops a widget, swaps in a bespoke view or
// widens the today filter fails here.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
// @spec openspec/specs/school-structure/spec.md#requirement-frontend-is-declarative-for-school-and-location
// @spec openspec/specs/school-structure/spec.md#requirement-cohortdetail-surfaces-notes-and-a-today-scoped-session-view

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

function readJson(rel) {
	return JSON.parse(readFileSync(new URL(rel, import.meta.url), 'utf8'))
}
const PEOPLE = readJson('../../src/manifest.d/people.json')
const LEARNING = readJson('../../src/manifest.d/learning.json')
const NL = readJson('../../l10n/source/nl.json').translations

const pageIn = (fragment, id) => fragment.pages.find((p) => p.id === id)
const widgetOf = (page, id) => page.config.widgets.find((w) => w.id === id)

// @spec openspec/specs/school-structure/spec.md#scenario-a-coordinator-opens-a-schools-detail-page
test('A coordinator opens a School\'s detail page: data and related widgets with a history tab, no bespoke view', () => {
	const index = pageIn(PEOPLE, 'Schools')
	const detail = pageIn(PEOPLE, 'SchoolDetail')
	assert.equal(index.type, 'index')
	assert.equal(index.config.schema, 'School')
	assert.equal(detail.type, 'detail')
	assert.equal(detail.route, '/schools/:id')
	assert.equal(detail.config.schema, 'School')
	assert.equal(detail.component, undefined, 'the detail page is no custom component')

	assert.deepEqual(detail.config.widgets.map((w) => w.type), ['data', 'related'])
	assert.deepEqual(
		detail.config.layout.map((l) => l.widgetId).sort(),
		detail.config.widgets.map((w) => w.id).sort(),
		'every widget is placed on the grid',
	)
	const tabs = detail.config.sidebar.tabs
	assert.ok(tabs.some((t) => t.widgets.some((w) => w.type === 'audit')), 'the sidebar has the audit history')
})

test('Schools is reached from the People group of the menu', () => {
	const people = PEOPLE.menu.find((m) => m.id === 'GroupPeople')
	const entry = people.children.find((c) => c.id === 'Schools')
	assert.equal(entry.route, 'Schools')
})

// @spec openspec/specs/school-structure/spec.md#scenario-a-coordinator-reads-and-edits-the-groups-notes-from-the-group-page
test('A coordinator reads the group\'s notes on the group page', () => {
	const cohort = pageIn(LEARNING, 'CohortDetail')
	const notes = widgetOf(cohort, 'coh-notes')
	assert.deepEqual(notes.content.fields, [{ as: 'text', path: 'notes' }])
	assert.ok(NL[notes.title], 'the notes title has a Dutch entry')
})

// @spec openspec/specs/school-structure/spec.md#scenario-a-coordinator-sees-only-todays-sessions-for-this-cohort
test('A coordinator sees only today\'s sessions for this cohort', () => {
	const cohort = pageIn(LEARNING, 'CohortDetail')
	const today = widgetOf(cohort, 'coh-sessions-today')
	assert.equal(today.type, 'object-list')
	assert.equal(today.content.schema, 'Session')
	assert.deepEqual(today.content.filter, {
		cohortId: '@objectId',
		startsAt: { gte: '@today', lt: '@today+1d' },
	})
	assert.deepEqual(today.content.sort, { field: 'startsAt', dir: 'asc' })
	assert.ok(NL[today.title] && NL[today.content.emptyText], 'title and empty text have Dutch entries')
})

test('Both widgets are on the group page\'s overview tab', () => {
	const cohort = pageIn(LEARNING, 'CohortDetail')
	const overview = widgetOf(cohort, 'board-tabs').content.tabs.find((t) => t.label === 'Overview')
	assert.ok(overview.widgetIds.includes('coh-notes'))
	assert.ok(overview.widgetIds.includes('coh-sessions-today'))
})
