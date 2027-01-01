// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The item analysis page is a declared detail page over one endpoint
// (declarative-pages-g3-1-item-analysis-view, learniq#4623). Every function the
// hand-written ItemAnalysisView offered is held here: the statistics per
// assessment, the distractor bars and an assessment's reliability, all from
// GET /api/items/{itemId}/analysis, which reads with the caller's rights.
//
// @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/learning.json'), 'utf8'))
const page = fragment.pages.find((p) => p.id === 'ItemAnalysisView')
const routes = readFileSync(resolve(root, 'appinfo/routes.php'), 'utf8')
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')
const URL = '/apps/learniq/api/items/@objectId/analysis'

const widget = (id) => page.config.widgets.find((w) => w.id === id)

test('the page keeps its route and is a declared detail page, not a custom one', () => {
	assert.equal(page.route, '/assessments/items/:itemId/analysis')
	assert.equal(page.type, 'detail')
	assert.equal(page.component, undefined)
	assert.equal(page.config.objectId, '@route.itemId')
	assert.equal(page.config.schema, 'item')
	assert.equal(existsSync(resolve(root, 'src/views/ItemAnalysisView.vue')), false)
	assert.doesNotMatch(registry, /ItemAnalysisView/)
})

test('every widget reads the one analysis endpoint, scoped by the same assessment filter', () => {
	for (const w of page.config.widgets) {
		assert.equal(w.content.endpointSource.url, URL, w.id)
		assert.deepEqual(w.content.endpointSource.params, { assessmentId: '@workspace.assessmentId?' }, w.id)
	}
	assert.match(routes, /'itemAnalysis#show', 'url' => '\/api\/items\/\{itemId\}\/analysis', 'verb' => 'GET'/)
})

test('the statistics, the distractor bars and the reliability stay on the page', () => {
	assert.equal(widget('item-analysis-statistics').content.endpointSource.responsePath, 'statistics')
	assert.deepEqual(
		widget('item-analysis-statistics').content.columns.map((c) => c.key),
		['assessmentId', 'sampleSize', 'pValue', 'itemTotalCorrelation', 'insufficientData'],
	)
	const chart = widget('item-analysis-distractors')
	assert.equal(chart.type, 'chart')
	assert.equal(chart.content.endpointSource.responsePath, 'distractors')
	assert.deepEqual(chart.content.endpointSource.series.map((s) => s.path), ['highGroup', 'lowGroup'])
	assert.equal(widget('item-analysis-reliability').content.endpointSource.responsePath, 'reliabilityRows')
	const filter = page.config.pageFilters.find((f) => f.key === 'assessmentId')
	// Options come from the assessments themselves: a page filter has no @objectId to fill a URL with.
	assert.deepEqual(filter.optionsFrom, { register: 'learniq', schema: 'exam', valueField: 'id', labelField: 'title' })
	assert.equal(filter.clearable, true)
	for (const item of page.config.layout) {
		assert.ok(widget(item.widgetId), item.widgetId)
	}
})
