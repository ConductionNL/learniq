// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The compliance overview on /compliance is a declared dashboard page
// (learniq#4154), not a routed custom component. Its three counts are stat
// tiles, its roll-ups and the LaunchPad button are registered widgets, and
// the enrolments that fell out of scope are an object table.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/changes/declarative-pages-compliance/specs/dashboard/spec.md#requirement-compliance-overview-is-a-declared-dashboard-page

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/dashboard.json'), 'utf8'))
const page = fragment.pages.find((p) => p.id === 'Compliance')
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')

test('Compliance is a dashboard page on /compliance, not a custom page', () => {
	assert.equal(page.route, '/compliance')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined)
	assert.equal(page.title, 'Compliance overview')
})

test('the three counts are stat tiles that count server-side and link to their list', () => {
	const tiles = page.config.widgets.filter((w) => w.type === 'stat')
	assert.deepEqual(tiles.map((w) => [w.id, w.content.source.schema, w.content.clickRoute.path]), [
		['kpi-regulations', 'regulation', '/compliance/regulations'],
		['kpi-attestations', 'attestation', '/compliance/attestations'],
		['kpi-external-training', 'external-training-record', '/compliance/external-training'],
	])
	for (const tile of tiles) {
		assert.equal(tile.content.source.metric, 'count')
	}
})

test('the roll-ups, the LaunchPad button and the out-of-scope table sit on the grid', () => {
	const { widgets, layout } = page.config
	const byId = Object.fromEntries(widgets.map((w) => [w.id, w.type]))
	assert.equal(byId['department-compliance'], 'DepartmentComplianceWidget')
	assert.equal(byId['rule-coverage'], 'RegulationCoverageWidget')
	assert.equal(byId['launchpad-link'], 'LaunchPadLinkWidget')
	assert.equal(byId['out-of-scope'], 'object-table')
	const outOfScope = widgets.find((w) => w.id === 'out-of-scope')
	assert.deepEqual(outOfScope.content.source.filter, { outOfScopeSince: { isnull: false } })
	assert.equal(outOfScope.content.rowRoute, 'EnrolmentDetail')
	for (const widget of widgets) {
		assert.ok(layout.some((cell) => cell.widgetId === widget.id), `${widget.id} has a place on the grid`)
	}
})

test('each custom card is a registered widget and the old view is gone', () => {
	for (const type of ['DepartmentComplianceWidget', 'RegulationCoverageWidget', 'LaunchPadLinkWidget']) {
		assert.match(registry, new RegExp(`${type}: \\{\\s*kind: 'widget'`))
	}
	assert.ok(!existsSync(resolve(root, 'src/views/LearniqCompliance.vue')))
	assert.ok(!/LearniqCompliance: page/.test(registry))
})
