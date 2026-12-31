// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// dashboard, "Single CnDashboardPage per route": a dashboard route renders one
// CnDashboardPage and no widget it hosts renders another (the
// dashboard-in-dashboard antipattern). Checked on the source: only the three
// route-level dashboard views open a <CnDashboardPage> tag, each exactly once,
// and no widget or other view under src/ does.
//
// @spec openspec/specs/dashboard/spec.md#scenario-single-cndashboardpage-per-route
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const ROUTE_VIEWS = [
	'src/views/LearniqCompliance.vue',
	'src/views/LearniqDashboards.vue',
	'src/views/LearniqLearnerHome.vue',
]
const root = new URL('../../', import.meta.url)

/**
 * Every .vue file under a directory, as paths relative to the app root.
 *
 * @param {string} rel The directory, relative to the app root.
 * @return {string[]} The file paths.
 */
function vueFiles(rel) {
	return readdirSync(new URL(`${rel}/`, root), { withFileTypes: true }).flatMap((entry) => {
		const path = `${rel}/${entry.name}`
		if (entry.isDirectory()) return vueFiles(path)
		return entry.name.endsWith('.vue') ? [path] : []
	})
}

/**
 * How many <CnDashboardPage> tags a file opens in its template.
 *
 * @param {string} path The file path, relative to the app root.
 * @return {number} The count.
 */
function pageTags(path) {
	return (readFileSync(new URL(path, root), 'utf8').match(/<CnDashboardPage[\s>]/g) || []).length
}

test('each route-level dashboard view renders exactly one CnDashboardPage', () => {
	for (const path of ROUTE_VIEWS) {
		assert.equal(pageTags(path), 1, path)
	}
})

// @spec openspec/specs/dashboard/spec.md#scenario-learning-dashboard-is-not-a-nested-dashboard
test('no other component, widget included, renders a CnDashboardPage', () => {
	const others = vueFiles('src').filter((path) => !ROUTE_VIEWS.includes(path))
	assert.ok(others.length > 0, 'the app has other components')
	assert.deepEqual(others.filter((path) => pageTags(path) > 0), [])
})
