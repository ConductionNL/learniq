// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The Mentor, IB-er and Director entry points: which primary role is shown which entry, and that each
// opens the teacher dashboard page the Teaching entry opens. The manifest is built with the library's
// own buildManifest() and the app's menu-layout.json, and each item's `visibleIf` is evaluated with the
// library's own evaluator, as CnAppNav does.
//
// @spec openspec/specs/dashboard/spec.md

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { passesContextPredicates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/visibleIfContext.js'
import { buildWorkspaceRuntime } from '../../src/utils/workspaceRuntime.js'

const root = new URL('../../', import.meta.url)
const readJson = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'))

const FRAGMENTS = readdirSync(new URL('src/manifest.d/', root))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src/manifest.d/' + name))
const MANIFEST = buildManifest(
	readJson('src/manifest.json'),
	structuredClone(FRAGMENTS),
	structuredClone(readJson('src/menu-layout.json')),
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
 * The ids of the dashboard entry points a user with this primary role is shown.
 *
 * @param {string} role The primary role the resolver emits.
 * @return {Array<string>} The visible entry ids.
 */
function entriesFor(role) {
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
		.filter((item) => ['DashboardMentorMenu', 'DashboardIbMenu', 'DashboardDirectorMenu'].includes(item.id))
		.filter((item) => passesContextPredicates(item.visibleIf, runtime))
		.map((item) => item.id)
}

// @spec openspec/specs/dashboard/spec.md#scenario-an-instructor-sees-the-mentor-entry-point
test('an instructor is shown the Mentor entry and neither of the other two', () => {
	assert.deepEqual(entriesFor('instructor'), ['DashboardMentorMenu'])
})

// @spec openspec/specs/dashboard/spec.md#scenario-a-coordinator-sees-the-ib-er-entry-point-and-an-administration-manager-sees-the-director-entry-point
test('a coordinator is shown the IB-er entry and an administration manager the Director entry', () => {
	assert.deepEqual(entriesFor('coordinator'), ['DashboardIbMenu'])
	assert.deepEqual(entriesFor('administration-manager'), ['DashboardDirectorMenu'])
})

// @spec openspec/specs/dashboard/spec.md#scenario-an-admin-sees-all-three-new-entries
test('an administrator is shown all three entries', () => {
	assert.deepEqual(entriesFor('admin').sort(), ['DashboardDirectorMenu', 'DashboardIbMenu', 'DashboardMentorMenu'])
})

test('a learner is shown none of the three entries', () => {
	assert.deepEqual(entriesFor('learner'), [])
})

test('each entry opens the page the Teaching entry opens', () => {
	const teaching = ITEMS.find((item) => item.id === 'DashboardTeacher')
	assert.ok(teaching.route, 'the Teaching entry has a route')
	for (const id of ['DashboardMentorMenu', 'DashboardIbMenu', 'DashboardDirectorMenu']) {
		assert.equal(ITEMS.find((item) => item.id === id).route, teaching.route, `${id} routes like Teaching`)
	}
})
