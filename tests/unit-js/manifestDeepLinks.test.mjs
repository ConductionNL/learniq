// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// navigation: every manifest deep link targets a route that still exists in
// the merged pages, and none targets the removed App-health route.
//
// @spec openspec/specs/navigation/spec.md#scenario-manifest-deep-links-reference-no-removed-route
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((n) => n.endsWith('.json'))
	.sort()
	.map((name) => readJson(new URL(name, dir)))
const PAGES = [BASE, ...FRAGMENTS].flatMap((m) => m.pages || [])
const ROUTES = new Set(PAGES.map((p) => p.route))

// `/apps/learniq/courses/{uuid}` -> `/courses/:id`-shaped route key `/courses`.
const prefixOf = (template) => '/' + template.replace(/^\/apps\/learniq\//, '').split('/')[0]
const routePrefixes = new Set([...ROUTES].map((r) => '/' + r.replace(/^\//, '').split('/')[0]))

test('the manifest declares deep links', () => {
	assert.ok(Array.isArray(BASE.deepLinks) && BASE.deepLinks.length > 0)
})

test('every deep link targets a route that still exists in pages', () => {
	for (const link of BASE.deepLinks) {
		assert.match(link.urlTemplate, /^\/apps\/learniq\//, link.urlTemplate)
		assert.ok(
			routePrefixes.has(prefixOf(link.urlTemplate)),
			`${link.urlTemplate} has no matching route in pages[]`,
		)
	}
})

test('no deep link targets the removed AdminHealth route', () => {
	assert.ok(!PAGES.some((p) => p.id === 'AdminHealth'))
	for (const link of BASE.deepLinks) {
		assert.ok(!link.urlTemplate.includes('/admin/health'), link.urlTemplate)
	}
})
