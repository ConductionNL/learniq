// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The regulation detail page is a declared detail page. The shared detail
// page finds the regulation by its own `slug` (`lookupField`), subscribes to
// live updates and shows the not-found state, so no custom component serves
// `/compliance/regulations/:slug` any more.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/dashboard.json'), 'utf8'),
)
const page = fragment.pages.find((p) => p.id === 'RegulationDetail')
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')

// @spec openspec/changes/declarative-pages/specs/compliance-pages/spec.md#scenario-a-business-slug-link-opens-the-regulation
test('RegulationDetail is a detail page on Regulation that finds its record by slug', () => {
	assert.ok(page, 'the page is declared')
	assert.equal(page.route, '/compliance/regulations/:slug')
	assert.equal(page.type, 'detail')
	assert.equal(page.component, undefined, 'no component serves the route')
	assert.equal(page.config.register, 'learniq')
	assert.equal(page.config.schema, 'Regulation')
	// The route param must be named like the field: the shared page reads `:slug`.
	assert.equal(page.config.lookupField, 'slug')
})

// @spec openspec/changes/declarative-pages/specs/compliance-pages/spec.md#scenario-a-business-slug-link-opens-the-regulation
test('the widgets the custom page mounted are still declared on the page', () => {
	const ids = page.config.widgets.map((w) => w.id)
	assert.deepEqual(ids, [
		'reg-data',
		'reg-kpis',
		'reg-attestations',
		'reg-external',
		'reg-courses',
		'reg-related',
	])
	const placed = page.config.layout.map((l) => l.widgetId).sort()
	assert.deepEqual(
		placed,
		[...ids].sort(),
		'every widget has a place in the layout',
	)
	for (const id of ['reg-attestations', 'reg-external', 'reg-courses']) {
		const widget = page.config.widgets.find((w) => w.id === id)
		assert.equal(
			widget.content.filter.regulationSlug,
			'@object.slug',
			`${id} lists the records citing the slug`,
		)
	}
	assert.equal(page.config.sidebar.enabled, true)
	assert.ok(
		page.config.sidebar.tabs.some((t) =>
			t.widgets.some((w) => w.type === 'audit'),
		),
		'history stays in the sidebar',
	)
	assert.equal(page.config.lifecycleActions.field, 'lifecycle')
})

// @spec openspec/changes/declarative-pages/specs/realtime-updates/spec.md#scenario-regulation-detail-refreshes-when-the-regulation-changes-elsewhere
test('the page keeps the shared live subscription', () => {
	assert.notEqual(
		page.config.subscribe,
		false,
		'the page does not opt out of live updates',
	)
})

// @spec openspec/changes/declarative-pages/specs/compliance-pages/spec.md#scenario-a-link-to-no-regulation-shows-the-shared-not-found-state
test('the custom regulation page is gone', () => {
	assert.equal(
		existsSync(resolve(root, 'src/views/RegulationDetailPage.vue')),
		false,
	)
	assert.equal(
		registry.includes('RegulationDetailPage'),
		false,
		'the registry no longer names it',
	)
	const custom = fragment.pages.filter(
		(p) => p.component === 'RegulationDetailPage',
	)
	assert.deepEqual(custom, [])
})
