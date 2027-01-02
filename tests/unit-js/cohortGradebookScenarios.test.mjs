// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// grading, "The gradebook of a class" and "An empty group": the grid the
// cohort gradebook shows is one row per learner and one column per plan
// component, and an empty group reads "No learners in this group." The grid is
// built by gradebookGrid; the page itself is the manifest detail page
// GradebookView, whose data-matrix widget carries the empty text and the
// endpoint it reads and saves through. That the matrix renders them in a
// browser is not asserted here.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { gradebookGrid } from '../../src/utils/customPages.js'

const fragment = JSON.parse(readFileSync(new URL('../../src/manifest.d/learning.json', import.meta.url), 'utf8'))
const page = fragment.pages.find((p) => p.id === 'GradebookView')
const matrix = page.config.widgets.find((w) => w.type === 'data-matrix')
const components = ['c1', 'c2', 'c3', 'c4'].map((componentId) => ({ componentId, label: `Part ${componentId}` }))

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

test('the gradebook is a declared detail page over a matrix of numbers that reads and saves through one route', () => {
	assert.equal(page.type, 'detail')
	assert.equal(page.component, undefined)
	assert.equal(page.route, '/grades/cohort/:id/plan/:planId')
	assert.equal(matrix.content.cellType, 'number')
	assert.equal(matrix.content.source.url, '/apps/learniq/api/gradebook/cells')
	assert.deepEqual(matrix.content.source.params, { cohortId: '@objectId', planId: '@route.planId' })
	assert.equal(matrix.content.save.url, matrix.content.source.url)
	assert.equal(matrix.content.save.method, 'POST')
	assert.deepEqual(Object.keys(matrix.content.save.payload), ['cohortId', 'planId', 'row', 'column', 'value'])
})

test('the batch publish panel is mounted under the matrix as a registered section', () => {
	const mounted = page.config.bodyWidgets.find((w) => w.component === 'GradebookPublishPanel')
	assert.ok(mounted)
	assert.ok(readFileSync(new URL('../../src/registry.js', import.meta.url), 'utf8').includes('GradebookPublishPanel: {'))
})

test('a learner listed twice is one row', () => {
	assert.equal(gradebookGrid(['a', 'a', 'b'], components, []).rows.length, 2)
})

test('a group with no learners has no rows, and the page reads that it has no learners', () => {
	const grid = gradebookGrid([], components, [])

	assert.deepEqual(grid.rows, [])
	assert.equal(grid.columns.length, 4)
	assert.equal(matrix.content.emptyText, 'No learners in this group.')
})
