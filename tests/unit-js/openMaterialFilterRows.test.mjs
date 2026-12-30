// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// open-learning-material, "Options stay visible while a filter is on": with a
// level ticked the other levels and KlasCement still list with their counts,
// and a licence that is switched off keeps its row so it can be ticked again.
// Pinned through facetRows and toggledValues, which build the filter rows and
// the new list after a click. That the panel shows the rows, and the 210 to
// 201 change of the result total, are not asserted here.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { facetRows, toggledValues } from '../../src/services/openMaterial.js'

const FACETS = {
	'lom.educational.context': [
		{ value: 'VO', count: 210 },
		{ value: 'PO', count: 4012 },
		{ value: 'BVE', count: 96 },
	],
	'meta.repository.id': [
		{ value: 'wikiwijsmaken', count: 150 },
		{ value: 'KlasCement', count: 60 },
	],
	'lom.rights.copyrightandotherrestrictions': [
		{ value: 'cc-by-40', count: 120 },
		{ value: 'cc-by-nc-nd-30', count: 9 },
	],
}

test('with level VO ticked the other levels still list with their counts', () => {
	const rows = facetRows(FACETS, 'levels', ['VO'])

	assert.deepEqual(rows.map((row) => [row.value, row.count]), [['VO', 210], ['PO', 4012], ['BVE', 96]])
	assert.ok(rows.every((row) => row.filterable))
})

test('KlasCement lists with its count while it is not ticked', () => {
	const rows = facetRows(FACETS, 'collections', ['wikiwijsmaken'])

	assert.deepEqual(rows.find((row) => row.value === 'KlasCement'), { value: 'KlasCement', values: ['KlasCement'], count: 60, filterable: true })
})

test('a licence taken out of the list keeps its row, and clicking the row puts it back', () => {
	const all = ['CC-BY-4.0', 'CC-BY-NC-ND-3.0']
	const row = () => facetRows(FACETS, 'licenses', chosen).find((r) => r.value === 'CC-BY-NC-ND-3.0')

	let chosen = toggledValues(all, ['CC-BY-NC-ND-3.0'])
	assert.deepEqual(chosen, ['CC-BY-4.0'])
	assert.equal(row().count, 9)

	chosen = toggledValues(chosen, row().values)
	assert.deepEqual(chosen, ['CC-BY-4.0', 'CC-BY-NC-ND-3.0'])
})
