// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// data-exchange: the exchange pages stay registered and routable, the mapping
// profiles are not a learniq page, and the four pupil, cohort, report-card and
// attendance indexes declare their columns and the explicit mass-action toggles.
// Read from the manifest files as src/main.js merges them.
//
// @spec openspec/specs/data-exchange/spec.md#scenario-data-exchange-jobs-page-remains-routable-via-deep-link
// @spec openspec/specs/data-exchange/spec.md#scenario-mapping-profiles-are-not-a-learniq-page
// @spec openspec/specs/data-exchange/spec.md#scenario-the-four-indexes-expose-their-curated-columns-and-explicit-mass-action-toggles
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson(new URL(name, dir)))
const PAGES = [BASE, ...FRAGMENTS].flatMap((manifest) => manifest.pages || [])
const page = (id) => PAGES.filter((candidate) => candidate.id === id)

test('the exchange jobs page is one index page at its deep-link route', () => {
	const declared = page('ExchangeJobs')
	assert.equal(declared.length, 1)
	assert.equal(declared[0].route, '/data-exchange/jobs')
	assert.equal(declared[0].type, 'index')
	assert.equal(declared[0].config.showAdd, false, 'the list is read only: no add action')
})

test('the parent review pages are registered at their own routes', () => {
	assert.equal(page('DossierReviews')[0].route, '/data-exchange/parent-reviews')
	assert.equal(page('DossierReviewDetail')[0].route, '/data-exchange/parent-reviews/:id')
})

test('no page routes to the mapping profiles, which integriq edits', () => {
	const mapping = PAGES.filter((candidate) => /mapping-profiles?/i.test(candidate.route || ''))
	assert.deepEqual(mapping, [])
})

test('the four indexes declare columns and every mass-action toggle on', () => {
	for (const id of ['LearnerProfiles', 'Cohorts', 'ReportCards', 'AttendanceRecords']) {
		const declared = page(id)
		assert.equal(declared.length, 1, `${id} is declared once`)
		const { columns, actionToggles } = declared[0].config
		assert.ok(Array.isArray(columns) && columns.length > 0, `${id} declares columns`)
		for (const toggle of ['showMassImport', 'showMassExport', 'showMassCopy', 'showMassDelete']) {
			assert.equal(actionToggles[toggle], true, `${id} sets ${toggle}`)
		}
	}
})
