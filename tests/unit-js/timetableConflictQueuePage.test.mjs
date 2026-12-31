// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The timetable conflict queue is a declared index page: it lists open
// conflicts, acknowledges and resolves them as lifecycle transitions, and
// opens the import dialog from its header. Nothing here edits a lesson.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/timetabling/spec.md#requirement-a-coordinator-acknowledges-and-resolves-a-timetable-conflict-by-hand

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8')
const page = JSON.parse(read('src/manifest.d/learning.json')).pages.find((p) => p.id === 'TimetableConflictQueue')
const rowAction = (id) => page.config.actions.find((a) => a.id === id)

test('the queue is an index page on the conflict schema with no component of its own', () => {
	assert.equal(page.type, 'index')
	assert.equal(page.component, undefined)
	assert.equal(page.config.schema, 'timetable-conflict')
	assert.equal(existsSync(new URL('../../src/views/TimetableConflictQueue.vue', import.meta.url)), false)
	assert.doesNotMatch(read('src/registry.js'), /TimetableConflictQueue/)
})

test('open conflicts are the default list and acknowledged ones a second filter', () => {
	const filters = page.config.quickFilters
	assert.deepEqual(filters.map((f) => [f.filter.lifecycle, f.default === true]), [['open', true], ['acknowledged', false]])
})

test('acknowledge applies to open conflicts, resolve to open and acknowledged ones, both as transitions', () => {
	const ack = rowAction('acknowledge-conflict')
	const resolve = rowAction('resolve-conflict')
	for (const [action, name] of [[ack, 'acknowledge'], [resolve, 'resolve']]) {
		assert.equal(action.type, 'api-call')
		assert.equal(action.method, 'POST')
		assert.equal(action.url, '/apps/openregister/api/objects/@objectId/transition')
		assert.deepEqual(action.payload, { action: name })
	}
	assert.deepEqual(ack.visibleWhen, { field: 'lifecycle', op: 'eq', value: 'open' })
	assert.deepEqual(resolve.visibleWhen, { field: 'lifecycle', op: 'in', value: ['open', 'acknowledged'] })
	assert.equal(page.config.actions.length, 2, 'no action edits a lesson')
})

test('the transitions the actions name exist on the conflict schema', () => {
	const register = JSON.parse(read('lib/Settings/learniq_register.json'))
	const transitions = register.components.schemas.TimetableConflict['x-openregister-lifecycle'].transitions
	assert.deepEqual(transitions.acknowledge, { from: 'open', to: 'acknowledged' })
	assert.deepEqual(transitions.resolve.from, ['open', 'acknowledged'])
})

test('the import is a header action that opens the registered dialog', () => {
	const action = page.config.headerActions.find((a) => a.id === 'import-timetable')
	assert.equal(action.type, 'open-modal')
	assert.equal(action.target, 'TimetableImportDialog')
	assert.match(read('src/registry.js'), /TimetableImportDialog: \{\s*kind: 'modal'/)
})

test('the import dialog asks the server for the right and for planninq before it allows an import', () => {
	const dialog = read('src/dialogs/TimetableImportDialog.vue')
	assert.match(dialog, /IMPORT_ACCESS_URL/)
	assert.match(dialog, /:disabled="!source \|\| busy \|\| !ready"/)
	assert.match(dialog, /Install planninq to import a timetable/)
})

test('a finished import tells the page underneath to read its conflicts again', () => {
	const dialog = read('src/dialogs/TimetableImportDialog.vue')
	assert.match(dialog, /import \{ emit \} from '@nextcloud\/event-bus'/)
	const afterPost = dialog.slice(dialog.indexOf('IMPORT_URL), {'))
	const refresh = afterPost.indexOf("emit('cn:page:refresh', {})")
	assert.ok(refresh > 0, 'the dialog emits the page refresh channel')
	assert.ok(refresh < afterPost.indexOf('} catch'), 'and only on the success path, before the catch')
})
