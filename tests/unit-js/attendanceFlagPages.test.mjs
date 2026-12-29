// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The attendance flag pages: the list filters on the lifecycle of a flag and the
// fields of a flag stay read only, on the list and on the detail page.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const manifest = JSON.parse(readFileSync(new URL('../../src/manifest.d/people.json', import.meta.url), 'utf8'))

/**
 * One page of the people manifest fragment.
 *
 * @param {string} id The page id.
 * @return {object} The page.
 */
function page(id) {
	const found = manifest.pages.find((p) => p.id === id)
	assert.ok(found, `page ${id} is declared`)
	return found
}

test('Scenario "Filter on open flags": the Open quick filter selects the open lifecycle only', () => {
	const filters = page('AttendanceFlags').config.quickFilters
	const open = filters.find((f) => f.label === 'Open')
	assert.deepEqual(open.filter, { lifecycle: 'open' })
	// The other lifecycle states each have a filter of their own, and All filters nothing.
	const byLabel = Object.fromEntries(filters.map((f) => [f.label, f.filter]))
	assert.deepEqual(byLabel['In handling'], { lifecycle: 'in-handling' })
	assert.deepEqual(byLabel.Resolved, { lifecycle: 'resolved' })
	assert.deepEqual(byLabel.All, {})
	assert.equal(filters.filter((f) => f.default).length, 1)
})

test('Scenario "The fields stay read only": neither the list nor the detail page edits a flag', () => {
	for (const id of ['AttendanceFlags', 'AttendanceFlagDetail']) {
		const { config } = page(id)
		assert.equal(config.schema, 'attendance-flag', id)
		assert.equal(config.readOnly, true, id)
	}
	// The detail page moves a flag only through lifecycle transitions, never by field edits.
	assert.deepEqual(page('AttendanceFlagDetail').config.lifecycleActions, { field: 'lifecycle' })
})
