// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Every `type: "dashboard"` page declares its tiles itself: each tile is a
// distinct entry of `config.widgets` with a widget type of its own, and no
// entry is a wrapper that re-renders a whole dashboard. The manifest is built
// with the library's own buildManifest() and the app's menu-layout.json, as
// src/main.js does.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const LAYOUT = readJson(new URL('../../src/menu-layout.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((n) => n.endsWith('.json'))
	.sort()
	.map((name) => readJson(new URL(name, dir)))

const DASHBOARDS = buildManifest(
	structuredClone(BASE),
	structuredClone(FRAGMENTS),
	structuredClone(LAYOUT),
).pages.filter((page) => page.type === 'dashboard')

// @e2e dashboard::widgets-declared-on-the-manifest-page
test('every dashboard page declares distinct tiles, each with its own widget type', () => {
	assert.ok(DASHBOARDS.length > 0, 'the app ships dashboard pages')
	for (const page of DASHBOARDS) {
		const grids = [page.config?.widgets ?? [], ...(page.config?.views ?? []).map((view) => view.widgets ?? [])]
		assert.ok(grids.flat().length > 0, `${page.id} declares widgets`)
		for (const widgets of grids) {
		const ids = widgets.map((widget) => widget.id)
		assert.equal(
			new Set(ids).size,
			ids.length,
			`${page.id}: widget ids are distinct`,
		)
		for (const widget of widgets) {
			assert.equal(
				typeof widget.type,
				'string',
				`${page.id}/${widget.id} has a widget type`,
			)
			assert.notEqual(
				widget.type,
				'dashboard',
				`${page.id}/${widget.id} is no whole-dashboard wrapper`,
			)
			assert.equal(
				widget.component,
				undefined,
				`${page.id}/${widget.id} names no wrapper component`,
			)
		}
		}
	}
})
