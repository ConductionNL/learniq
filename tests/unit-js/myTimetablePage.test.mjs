// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// My timetable on /my-timetable is a declared dashboard page (learniq#4634),
// not a routed custom component. The week, its controls and its session
// actions are one registered widget, and the old MyTimetable view is gone.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/my-learning.json'), 'utf8'))
const page = fragment.pages.find((p) => p.id === 'MyTimetable')
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')
const widget = readFileSync(resolve(root, 'src/views/widgets/MyTimetableWeekWidget.vue'), 'utf8')

test('MyTimetable is a dashboard page on /my-timetable, not a custom page', () => {
	assert.equal(page.route, '/my-timetable')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined)
	assert.equal(page.title, 'My timetable')
})

test('the page mounts the week widget across the full width', () => {
	const { widgets, layout } = page.config
	assert.deepEqual(widgets.map((w) => [w.id, w.type]), [['my-timetable-week', 'MyTimetableWeekWidget']])
	const cell = layout.find((l) => l.widgetId === 'my-timetable-week')
	assert.deepEqual([cell.gridX, cell.gridWidth], [0, 12])
})

test('the week widget is registered and the old page component is gone', () => {
	assert.match(registry, /MyTimetableWeekWidget: \{\s*kind: 'widget'/)
	assert.ok(!existsSync(resolve(root, 'src/views/MyTimetable.vue')))
	assert.ok(!/\bMyTimetable: page\(/.test(registry))
})

test('every function of the old page is still reachable in the widget', () => {
	// Whose timetable, week navigation, the views, the calendar feed, the week grid,
	// and the session actions: join, add a note, manage (cancel or substitute).
	for (const hook of [
		'timetable-scopes',
		'timetable-this-week',
		'timetable-options',
		'calendar-feed-open',
		'timetable-week-grid',
		'session-join',
	]) {
		assert.ok(widget.includes(`data-testid="${hook}"`), `missing ${hook}`)
	}
	for (const fn of ['shiftWeek(-1)', 'shiftWeek(1)', 'notingSession = session', 'manage(session)', 'openSession(']) {
		assert.ok(widget.includes(fn), `missing ${fn}`)
	}
	assert.match(widget, /<SubstitutionModal/)
	assert.match(widget, /<CnSecretAddressCard/)
	assert.match(widget, /<LessonNoteDialog/)
})

test('the widget keeps the changes card and the week card, without a page root of its own', () => {
	const markup = widget.slice(0, widget.indexOf('\n<script'))
	assert.equal((markup.match(/<CnDetailCard\b/g) ?? []).length, 2)
	assert.ok(!markup.includes('lq-board-page'))
	assert.ok(!markup.includes('<CnPageHeader'))
})

test('the lesson-hour grid is still headed "Week timetable" (living scenario: a school opens on the week as lesson hours)', () => {
	const markup = widget.slice(0, widget.indexOf('\n<script'))
	assert.match(markup, /v-if="mode === 'grid'" class="my-timetable__heading"/)
	assert.ok(markup.includes("{{ t('learniq', 'Week timetable') }}"))
})
