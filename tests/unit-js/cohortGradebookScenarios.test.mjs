// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// grading, "The gradebook of a class" and "An empty group": the grid the
// cohort gradebook shows is one row per learner and one column per plan
// component, each column averaging its marks, and an empty group reads "No
// learners in this group." The grid is built by gradebookGrid; the average
// row and the empty text are set on the CnDataMatrix in CohortGradebookView.vue,
// which is read as text so the test needs no installed dependencies. That the
// matrix renders them in a browser is not asserted here.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { gradebookGrid } from '../../src/utils/customPages.js'

const VIEW = readFileSync(new URL('../../src/views/CohortGradebookView.vue', import.meta.url), 'utf8')
const components = ['c1', 'c2', 'c3', 'c4'].map((componentId) => ({ componentId, label: `Part ${componentId}` }))

// @spec openspec/specs/grading/spec.md#scenario-the-gradebook-of-a-class
test('a class of 24 learners with four components gives 24 rows and four columns', () => {
	const learnerIds = Array.from({ length: 24 }, (_, i) => `learner-${i + 1}`)
	const entries = [{ learnerId: 'learner-1', componentId: 'c2', value: 8, lifecycle: 'concept' }]

	const grid = gradebookGrid(learnerIds, components, entries)

	assert.equal(grid.rows.length, 24)
	assert.deepEqual(grid.columns.map((c) => c.key), ['c1', 'c2', 'c3', 'c4'])
	assert.equal(grid.rows[0].c2, 8)
	assert.equal(grid.rows[0].c1, '')
	assert.equal(grid.rows[1].c2, '')
})

test('every column averages its marks and the grid shows the averages under the columns', () => {
	const grid = gradebookGrid(['a'], components, [])

	assert.ok(grid.columns.every((c) => c.type === 'number' && c.aggregate === 'avg'))
	assert.match(VIEW, /:showColumnTotals="true"/)
	assert.match(VIEW, /:columnTotalsLabel="t\('learniq', 'Average'\)"/)
})

test('a learner listed twice is one row', () => {
	assert.equal(gradebookGrid(['a', 'a', 'b'], components, []).rows.length, 2)
})

// @spec openspec/specs/grading/spec.md#scenario-an-empty-group
test('a group with no learners has no rows, and the page reads that it has no learners', () => {
	const grid = gradebookGrid([], components, [])

	assert.deepEqual(grid.rows, [])
	assert.equal(grid.columns.length, 4)
	assert.match(VIEW, /:emptyLabel="t\('learniq', 'No learners in this group\.'\)"/)
})
