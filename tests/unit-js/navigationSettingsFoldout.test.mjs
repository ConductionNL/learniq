// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The settings foldout holds the leaves menu-layout.json#settingsSection lifts into it, only an
// administrator is shown them, and every page the foldout and the sidebar open still has its
// route in the effective manifest. The manifest is built with the library's own buildManifest()
// and the app's menu-layout.json, and each item's `visibleIf` is evaluated with the library's
// own evaluator, as CnAppNav does.
//
// @spec openspec/specs/navigation/spec.md

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { passesContextPredicates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/visibleIfContext.js'
import { buildWorkspaceRuntime } from '../../src/utils/workspaceRuntime.js'

const root = new URL('../../', import.meta.url)
const readJson = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'))

const LAYOUT = readJson('src/menu-layout.json')
const FRAGMENTS = readdirSync(new URL('src/manifest.d/', root))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src/manifest.d/' + name))
const MANIFEST = buildManifest(
	readJson('src/manifest.json'),
	structuredClone(FRAGMENTS),
	structuredClone(LAYOUT),
)

/**
 * Every menu item of the effective manifest, children included.
 *
 * @param {Array<object>} items The menu items.
 * @return {Array<object>} The flattened items.
 */
const flat = (items) => items.flatMap((item) => [item, ...flat(item.children || [])])
const ITEMS = flat(MANIFEST.menu)

/**
 * The ids of the settings-foldout items a user with this primary role is shown.
 *
 * @param {string} role The primary role the resolver emits.
 * @return {Array<string>} The visible foldout item ids.
 */
function foldoutFor(role) {
	const runtime = {
		user: {
			primaryRole: role,
			canAdminDashboard: role === 'admin',
			canTeachDashboard: role === 'admin' || role === 'instructor',
			canLearnDashboard: true,
			isConfidentialCounsellor: false,
			managesLearners: false,
		},
		workspace: buildWorkspaceRuntime(undefined, 'mbo', 'mbo'),
	}
	return ITEMS
		.filter((item) => item.section === 'settings')
		.filter((item) => passesContextPredicates(item.visibleIf, runtime))
		.map((item) => item.id)
}

// @spec openspec/specs/navigation/spec.md#scenario-settings-foldout-contains-the-declared-leaves
test('every id in settingsSection is a settings-foldout item of the effective manifest', () => {
	assert.ok(LAYOUT.settingsSection.length > 0)
	for (const id of LAYOUT.settingsSection) {
		const items = ITEMS.filter((item) => item.id === id)
		assert.equal(items.length, 1, `${id} is declared once`)
		assert.equal(items[0].section, 'settings', `${id} sits in the settings foldout`)
	}
})

test('an administrator is shown the lifted leaves in the foldout', () => {
	const shown = foldoutFor('admin')
	for (const id of LAYOUT.settingsSection) {
		assert.ok(shown.includes(id), `${id} is in the admin foldout`)
	}
})

// @spec openspec/specs/navigation/spec.md#scenario-admin-gated-leaf-respects-existing-visibleif-in-foldout
test('a teacher and a learner are shown none of the lifted leaves', () => {
	for (const role of ['instructor', 'learner']) {
		const shown = foldoutFor(role)
		for (const id of LAYOUT.settingsSection) {
			assert.ok(!shown.includes(id), `${id} is hidden from ${role}`)
		}
	}
})

// @spec openspec/specs/navigation/spec.md#scenario-rollover-renders-in-the-settings-foldout-for-an-admin
test('the rollover entry is a foldout item the administrator is shown', () => {
	const rollover = ITEMS.find((item) => item.id === 'Rollover')
	assert.equal(rollover.section, 'settings')
	assert.notEqual(rollover.section, undefined, 'it carries a section, so the sidebar leaves it out')
	assert.ok(foldoutFor('admin').includes('Rollover'))
	assert.ok(!foldoutFor('instructor').includes('Rollover'))
})

test('the retired AdminHealth entry is in no menu and has no page', () => {
	assert.ok(!ITEMS.some((item) => item.id === 'AdminHealthMenu'))
	assert.ok(!MANIFEST.pages.some((page) => page.id === 'AdminHealth'))
})

// @spec openspec/specs/navigation/spec.md#scenario-all-pre-existing-routes-resolve-after-refactor
test('the routes the restructure names resolve to one page each', () => {
	const routes = [
		'/',
		'/courses',
		'/enrolments',
		'/attendance/records',
		'/grades/entries',
		'/learning-plans',
		'/assessments',
		'/credentials',
		'/learner-profiles',
		'/data-exchange/jobs',
		'/xapi-statements',
		'/structure/rollover',
	]
	for (const route of routes) {
		const pages = MANIFEST.pages.filter((page) => page.route === route)
		assert.equal(pages.length, 1, `${route} is declared by exactly one page`)
		assert.equal(pages[0].redirect, undefined, `${route} is no redirect`)
	}
})
