// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The grade impact page is a declared detail page of GradeEntry, not a custom
// view: the entry's fields and status pill are widgets, and what is computed
// over other records is the one registered section GradeImpact.
// Run via `node --test tests/unit-js/` (package.json's `test:js-unit`).
//
// @spec openspec/changes/declarative-pages-g1-1-grade-impact-detail/specs/grading/spec.md

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (path) => readFileSync(resolve(root, path), 'utf8')
const fragment = JSON.parse(read('src/manifest.d/learning.json'))
const page = fragment.pages.find((p) => p.id === 'GradeImpactDetail')
const registry = read('src/registry.js')

test('the page is a detail page of GradeEntry on its old address, not a custom page', () => {
	assert.equal(page.type, 'detail')
	assert.equal(page.route, '/grades/entries/:id/impact')
	assert.equal(page.config.register, 'learniq')
	assert.equal(page.config.schema, 'grade-entry')
	assert.equal(page.component, undefined)
	assert.equal(existsSync(resolve(root, 'src/views/GradeImpactDetail.vue')), false)
	assert.ok(
		!registry.includes('page(GradeImpactDetail)'),
		'no page entry in the registry',
	)
})

test('the lifecycle is the status pill, the same as on the grade entry itself', () => {
	const entryPage = fragment.pages.find((p) => p.id === 'GradeEntryDetail')
	assert.deepEqual(page.config.statusPill, entryPage.config.statusPill)
})

test('the entry fields are a facts widget: value, part, period, weight, grader, date, visibility and comment', () => {
	const facts = page.config.widgets.find((w) => w.id === 'gimpact-facts')
	assert.equal(facts.type, 'facts')
	const paths = facts.content.fields.map((f) => f.path)
	assert.deepEqual(paths, [
		'value',
		'componentId',
		'period',
		'weight',
		'grader',
		'gradedAt',
		'visibleFrom',
		'comment',
	])
})

test('the period average, final grade and forecast are the registered GradeImpact section for this entry', () => {
	assert.deepEqual(page.config.bodyWidgets, [
		{
			id: 'gimpact-impact',
			component: 'GradeImpact',
			title: 'What this grade does',
			placement: 'after-data',
			props: { gradeEntryId: '@objectId' },
		},
	])
	assert.match(
		registry,
		/GradeImpact: \{\n\t\tkind: 'section',\n\t\tcomponent: GradeImpact,/,
	)
	assert.match(registry, /import\('\.\/components\/sections\/GradeImpact\.vue'\)/)
})

test('the grade entries list still opens a row on the impact page', () => {
	const rows = read('src/menu-layout.simple.json')
	assert.ok(rows.includes('"rowRoute": "GradeImpactDetail"'))
})
