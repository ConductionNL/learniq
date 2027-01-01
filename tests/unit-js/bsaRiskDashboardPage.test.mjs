// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The BSA risk dashboard is the open flags index, not a custom view.
// Run via `node --test tests/unit-js/` (package.json's `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (path) => readFileSync(resolve(root, path), 'utf8')
const fragment = JSON.parse(read('src/manifest.d/progress-decisions.json'))
const page = fragment.pages.find((p) => p.id === 'BsaProgressFlags')

test('the flags index opens on the open flags and is the only index over them', () => {
	assert.equal(page.type, 'index')
	assert.equal(page.config.schema, 'bsa-progress-flag')
	assert.deepEqual(page.config.defaultFilters, { lifecycle: 'open' })
	assert.equal(fragment.pages.filter((p) => p.type === 'index' && p.config?.schema === 'bsa-progress-flag').length, 1)
	assert.equal(fragment.pages.some((p) => p.id === 'BsaRiskDashboard'), false)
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
	assert.equal(fragment.pages.find((p) => p.id === 'BsaWarningDetail').route, '/study-progress/warnings/:id')
})

test('no entry names the removed page and the custom view is gone', () => {
	for (const file of ['src/manifest.json', 'src/manifest.d/progress.json', 'src/manifest.d/progress-decisions.json']) {
		assert.ok(!read(file).includes('"route": "BsaRiskDashboard"'), file)
	}
	assert.equal(existsSync(resolve(root, 'src/views/BsaRiskDashboard.vue')), false)
	assert.ok(!read('src/registry.js').includes('BsaRiskDashboard'))
})
