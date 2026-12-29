// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The sidebar of the default (simple) structure profile: one dashboard entry,
// no nested items, and the retired dashboard pages still routable.
//
// The effective manifest is built as src/main.js does: src/manifest.json, every
// src/manifest.d/*.json fragment in sorted order and the simple menu layout.
// Run via `node --test tests/unit-js/` (package.json's `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))

/**
 * The effective manifest of the default `simple` structure profile.
 *
 * @return {object} The manifest with its menu and pages.
 */
function effective() {
	const fragments = readdirSync(dir)
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => readJson(new URL(name, dir)))
	return buildProfiledManifest({
		buildManifest,
		base: readJson(new URL('../../src/manifest.json', import.meta.url)),
		fragments,
		profileFile: readJson(
			new URL('../../src/menu-layout.simple.json', import.meta.url),
		),
		passes: () => true,
	})
}

const RETIRED = {
	DashboardAdmin: '/dashboards/admin',
	DashboardTeacher: '/dashboards/teaching',
	DashboardStudent: '/dashboards/my-learning',
}

/**
 * @spec openspec/specs/navigation/spec.md#scenario-one-dashboard-entry-replaces-three-role-rows
 */
test('one Dashboard entry replaces the three role rows', () => {
	const { menu, pages } = effective()
	const entries = menu.filter((item) => item.route === 'Dashboard')
	assert.equal(entries.length, 1)
	assert.equal(pages.find((page) => page.id === 'Dashboard').route, '/')
	for (const id of Object.keys(RETIRED)) {
		assert.equal(
			menu.some((item) => item.id === id || item.route === id),
			false,
			`${id} has no menu entry`,
		)
	}
})

/**
 * @spec openspec/specs/navigation/spec.md#scenario-retired-dashboard-leaves-stay-deep-linkable
 */
test('the retired dashboard pages keep their routes', () => {
	const { pages } = effective()
	for (const [id, route] of Object.entries(RETIRED)) {
		const page = pages.find((candidate) => candidate.id === id)
		assert.ok(page, `${id} is still a page`)
		assert.equal(page.route, route)
	}
})

/**
 * @spec openspec/specs/navigation/spec.md#scenario-no-sidebar-item-has-children-of-its-own
 */
test('no sidebar item has children of its own', () => {
	const { menu } = effective()
	assert.ok(menu.length > 0)
	const nested = menu
		.filter((item) => Array.isArray(item.children) && item.children.length > 0)
		.map((item) => item.id)
	assert.deepEqual(nested, [])
})
