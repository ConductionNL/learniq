// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// dashboard: a manifest page of type "dashboard" lists each KPI or manage tile
// as its own entry in config.widgets, with its own id and widget type, and no
// single wrapper widget re-renders a whole dashboard. The pages are the base
// manifest's plus every fragment's, as src/main.js merges them.
//
// @spec openspec/specs/dashboard/spec.md#scenario-widgets-declared-on-the-manifest-page
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const manifests = [
	readJson(new URL('../../src/manifest.json', import.meta.url)),
	...readdirSync(dir)
		.filter((n) => n.endsWith('.json'))
		.sort()
		.map((name) => readJson(new URL(name, dir))),
]
const DASHBOARDS = manifests
	.flatMap((m) => m.pages || [])
	.filter((p) => p.type === 'dashboard')

test('the app declares dashboard pages', () => {
	assert.ok(DASHBOARDS.length >= 5, `found ${DASHBOARDS.length}`)
})

test('every dashboard page lists its widgets, each with its own id and type', () => {
	for (const page of DASHBOARDS) {
		const widgets = page.config.widgets
		assert.ok(Array.isArray(widgets) && widgets.length > 0, `${page.id} has widgets`)
		const ids = widgets.map((w) => w.id)
		assert.equal(new Set(ids).size, ids.length, `${page.id}: widget ids are distinct`)
		for (const widget of widgets) {
			assert.equal(typeof widget.id, 'string', `${page.id}: a widget has an id`)
			assert.equal(typeof widget.type, 'string', `${page.id}/${widget.id} has a type`)
		}
	}
})

test('no widget wraps a whole dashboard', () => {
	for (const page of DASHBOARDS) {
		for (const widget of page.config.widgets) {
			assert.notEqual(widget.type, 'dashboard', `${page.id}/${widget.id}`)
			assert.doesNotMatch(widget.type, /dashboard/i, `${page.id}/${widget.id}`)
		}
	}
})
