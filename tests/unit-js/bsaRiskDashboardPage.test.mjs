// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The BSA risk dashboard is a manifest index page, not a custom view.
// Run via `node --test tests/unit-js/` (package.json's `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/progress-decisions.json'), 'utf8'),
)
const page = fragment.pages.find((p) => p.id === 'BsaRiskDashboard')

test('the risk dashboard is an index over the progress flags, opened on the open ones', () => {
	assert.equal(page.type, 'index')
	assert.equal(page.route, '/study-progress/risk-dashboard')
	assert.equal(page.config.schema, 'bsa-progress-flag')
	assert.deepEqual(page.config.defaultFilters, { lifecycle: 'open' })
	assert.equal(page.component, undefined)
})

test('the list carries the learner, year and the EC earned against the EC required', () => {
	const keys = page.config.columns.map((c) => (typeof c === 'string' ? c : c.key))
	for (const key of ['learnerId', 'academicYear', 'ectsEarned', 'ectsRequiredAtCheck', 'flaggedAt']) {
		assert.ok(keys.includes(key), `column ${key}`)
	}
})

test('Draft warning opens a new warning with the flag in the address', () => {
	const action = page.config.actions.find((a) => a.id === 'draft-warning')
	assert.equal(action.handler, 'navigate')
	assert.equal(action.route, 'BsaWarningDetail')
	assert.deepEqual(action.params, { id: 'new' })
	assert.deepEqual(action.query, {
		learnerId: '{learnerId}',
		programmeId: '{programmeId}',
		academicYear: '{academicYear}',
		bsaProgressFlagId: '{id}',
	})
	const detail = fragment.pages.find((p) => p.id === 'BsaWarningDetail')
	assert.equal(detail.route, '/study-progress/warnings/:id')
})

test('the custom view and its registry entry are gone', () => {
	assert.equal(existsSync(resolve(root, 'src/views/BsaRiskDashboard.vue')), false)
	assert.ok(!readFileSync(resolve(root, 'src/registry.js'), 'utf8').includes('BsaRiskDashboard'))
})
