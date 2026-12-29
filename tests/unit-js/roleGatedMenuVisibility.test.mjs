// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A user of one delegated Nextcloud group sees the menu items that group's role unlocks and none
// of the staff-only ones. Every menu item declared in the manifest and its fragments has its
// `visibleIf` evaluated with the library's own evaluator, the way CnAppNav does, so a gate that
// drifts from the resolver's vocabulary fails here. The layout files only place items; they do
// not decide who may see them.
//
// @spec openspec/specs/dashboard/spec.md

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { passesContextPredicates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/visibleIfContext.js'
import { buildWorkspaceRuntime } from '../../src/utils/workspaceRuntime.js'

const root = new URL('../../', import.meta.url)
const readJson = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'))

const BASE = readJson('src/manifest.json')
const FRAGMENTS = readdirSync(new URL('src/manifest.d/', root))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src/manifest.d/' + name))

/** The staff-only items a guardian must never be offered. */
const STAFF_ONLY = [
	'GroupTrendHeatmapMenu',
	'EngagementRiskThresholdsMenu',
	'ConferenceScheduleBoardMenu',
	'TimetableConflictQueueMenu',
	'GroupEngagement',
	'GroupCompliance',
	'GroupDataExchange',
	'GroupCourseEvaluation',
]

/**
 * The ids of every menu item a user with this primary role is shown, on a workspace in the
 * `mbo` segment (the segment where the engagement and heat-map items are on offer).
 *
 * @param {string} role The primary role the resolver emits.
 * @return {Set<string>} The visible item ids.
 */
function visibleFor(role) {
	const base = structuredClone(BASE)
	base.runtime = {
		user: {
			primaryRole: role,
			canAdminDashboard: role === 'admin',
			canTeachDashboard: role === 'admin' || role === 'instructor' || role === 'coordinator',
			canLearnDashboard: true,
			isConfidentialCounsellor: false,
			managesLearners: false,
		},
		workspace: buildWorkspaceRuntime(undefined, 'mbo', 'mbo'),
	}
	const flat = (items) => items.flatMap((item) => [item, ...flat(item.children || [])])
	const declared = [BASE, ...FRAGMENTS].flatMap((part) => flat(part.menu || []))
	return new Set(
		declared
			.filter((item) => passesContextPredicates(item.visibleIf, base.runtime))
			.map((item) => item.id),
	)
}

test('an instructor sees the group trend heat map', () => {
	assert.ok(visibleFor('instructor').has('GroupTrendHeatmapMenu'))
})

test('a role outside admin and instructor does not see the group trend heat map', () => {
	for (const role of ['learner', 'guardian', 'hr', 'compliance-officer']) {
		assert.ok(!visibleFor(role).has('GroupTrendHeatmapMenu'), role)
	}
})

test('a coordinator sees the engagement configuration items', () => {
	const shown = visibleFor('coordinator')
	for (const id of [
		'PointRulesMenu',
		'EngagementLevelsMenu',
		'LeaderboardsMenu',
		'EngagementRiskThresholdsMenu',
		'TimetableConflictQueueMenu',
	]) {
		assert.ok(shown.has(id), id)
	}
})

test('a guardian books conference slots and sees no staff-only item', () => {
	const shown = visibleFor('guardian')
	assert.ok(shown.has('BookConferenceSlotsMenu'))
	for (const id of STAFF_ONLY) {
		assert.ok(!shown.has(id), `${id} is hidden from a guardian`)
	}
})
