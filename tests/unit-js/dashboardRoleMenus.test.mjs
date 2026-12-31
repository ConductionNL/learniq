// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The menu each role sees: the four role-visibility scenarios of the
// dashboard spec, checked against the menu the app builds. The menu is built
// with the library's buildManifest() and the app's menu-layout.json, as
// src/main.js does, and each entry is shown or hidden by the library's own
// visibleIf evaluator for that role's runtime.
// @spec openspec/specs/dashboard/spec.md#requirement-every-manifest-role-visibility-literal-must-resolve-to-a-value-the-role-resolver-can-emit
// Run via `node --test tests/unit-js/` (package.json's `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { passesContextPredicates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/visibleIfContext.js'
import { buildWorkspaceRuntime } from '../../src/utils/workspaceRuntime.js'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const LAYOUT = readJson(new URL('../../src/menu-layout.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson(new URL(name, dir)))

/** The dashboard views the role resolver grants each role. */
const VIEWS = {
	admin: ['teacher', 'student'],
	instructor: ['teacher', 'student'],
	coordinator: ['teacher', 'student'],
	guardian: ['student'],
	learner: ['student'],
}

/**
 * The entries a role sees, and the entries whose gate names a role at all.
 *
 * @param {string} role The primary role the resolver emits.
 * @return {{shown: Set<string>, gated: Set<string>, known: Set<string>}} Menu entry ids.
 */
function menuFor(role) {
	const base = structuredClone(BASE)
	base.runtime = {
		user: {
			primaryRole: role,
			canAdminDashboard: false,
			canTeachDashboard: VIEWS[role].includes('teacher'),
			canLearnDashboard: true,
			isConfidentialCounsellor: false,
			managesLearners: false,
		},
		workspace: buildWorkspaceRuntime(undefined, 'corporate', null),
	}
	const manifest = buildManifest(base, structuredClone(FRAGMENTS), structuredClone(LAYOUT))
	const shown = new Set()
	const gated = new Set()
	const known = new Set()
	const walk = (items, parentShown) => {
		for (const item of items || []) {
			const isShown = parentShown && passesContextPredicates(item.visibleIf || {}, manifest.runtime)
			known.add(item.id)
			if (JSON.stringify(item.visibleIf || {}).includes('primaryRole')) gated.add(item.id)
			if (isShown) shown.add(item.id)
			walk(item.children, isShown)
		}
	}
	walk(manifest.menu, true)
	return { shown, gated, known }
}

/**
 * Assert a role sees every entry in `sees` and none in `hidden`, and that
 * each named entry exists in the built menu.
 *
 * @param {string} role The primary role.
 * @param {string[]} sees Entries the role sees.
 * @param {string[]} hidden Entries the role does not see.
 * @return {void}
 */
function assertMenu(role, sees, hidden) {
	const { shown, known } = menuFor(role)
	for (const id of [...sees, ...hidden]) {
		assert.ok(known.has(id), `${id} is not an entry of the built menu`)
	}
	for (const id of sees) assert.ok(shown.has(id), `${role} should see ${id}`)
	for (const id of hidden) assert.ok(!shown.has(id), `${role} should not see ${id}`)
}

const ADMIN_ONLY = ['LearniqSettingsMenu', 'GroupCompliance', 'GroupDataExchange', 'DataExchange', 'XapiStatementsMenu']

// @spec openspec/specs/dashboard/spec.md#scenario-an-instructor-group-member-sees-the-teaching-entries-and-no-administration-entry
test('an instructor sees the teaching entries and none of the administration ones', () => {
	assertMenu(
		'instructor',
		['Courses', 'Assignments', 'Assessments', 'Grades', 'RollCallMenu', 'ConferenceRoundsMenu'],
		[...ADMIN_ONLY, 'TimetableConflictQueueMenu', 'BookConferenceSlotsMenu'],
	)
})

// @spec openspec/specs/dashboard/spec.md#scenario-a-coordinator-group-member-also-sees-the-timetable-conflict-queue-and-the-admissions-entries
test('a coordinator also sees the timetable conflict queue and the admissions entries', () => {
	assertMenu(
		'coordinator',
		['Courses', 'Grades', 'TimetableConflictQueueMenu', 'ReportCardTemplatesMenu', 'ApplicationsMenu', 'Schools'],
		[...ADMIN_ONLY, 'BookConferenceSlotsMenu'],
	)
})

// @spec openspec/specs/dashboard/spec.md#scenario-a-guardian-group-member-sees-none-of-the-role-gated-entries
test('a guardian sees none of the role-gated entries', () => {
	const { shown, gated } = menuFor('guardian')
	assert.ok(gated.size > 0, 'the menu has role-gated entries')
	assert.deepEqual([...gated].filter((id) => shown.has(id)), [])
	assertMenu('guardian', ['MyTimetableMenu'], ['BookConferenceSlotsMenu', 'ConferenceRoundsMenu', ...ADMIN_ONLY])
})

// @spec openspec/specs/dashboard/spec.md#scenario-a-learner-with-no-privileged-group-membership-sees-exactly-the-learner-entries
test('a learner sees exactly the six learner entries of the role-gated menu', () => {
	const { shown, gated } = menuFor('learner')
	assert.deepEqual(
		[...gated].filter((id) => shown.has(id)).sort(),
		['CatalogueMenu', 'CheckInMenu', 'MyElectivesMenu', 'MyEvaluationsMenu', 'MyWorkGroupsMenu', 'TimetablesMenu'],
	)
	assertMenu('learner', ['MyTimetableMenu'], ['BookConferenceSlotsMenu', 'Courses', ...ADMIN_ONLY])
})

// @spec openspec/specs/dashboard/spec.md#scenario-admin-sees-the-compliance-item
test('an admin sees the Compliance entry', () => {
	assertMenu('admin', ['GroupCompliance'], [])
})

// @spec openspec/specs/dashboard/spec.md#scenario-admin-sees-book-conference-slots
test('an admin sees Book a conversation under the parent conferences group', () => {
	assertMenu('admin', ['BookConferenceSlotsMenu'], [])
})
