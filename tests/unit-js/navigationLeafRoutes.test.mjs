// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// navigation: the cards-collapse removed no page and renamed no route, so every
// former Learning and People leaf still deep-links to its own route; and the
// App-health page, menu entry and registry entry are gone. The pages are the
// base manifest's plus every fragment's, as src/main.js merges them.
//
// @spec openspec/specs/navigation/spec.md#scenario-all-former-learning-leaf-routes-remain-routable-after-collapse
// @spec openspec/specs/navigation/spec.md#scenario-all-former-people-leaf-routes-remain-routable-after-collapse
// @spec openspec/specs/navigation/spec.md#scenario-the-app-health-route-no-longer-resolves-in-app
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
const MENU = [BASE, ...FRAGMENTS].flatMap((m) => m.menu || [])

const routeOf = (id) => PAGES.filter((p) => p.id === id).map((p) => p.route)

test('every former Learning leaf keeps its route', () => {
	const leaves = {
		Courses: '/courses',
		Programmes: '/curriculum/programmes',
		LearningPlans: '/learning-plans',
		Assignments: '/assignments',
		Assessments: '/assessments',
		GradeEntries: '/grades/entries',
	}
	for (const [id, route] of Object.entries(leaves)) {
		assert.deepEqual(routeOf(id), [route], `${id} is declared once at ${route}`)
	}
})

test('every former People leaf keeps its route', () => {
	const leaves = {
		LearnerProfiles: '/learner-profiles',
		Enrolments: '/enrolments',
		AttendanceRecords: '/attendance/records',
		Credentials: '/credentials',
	}
	for (const [id, route] of Object.entries(leaves)) {
		assert.deepEqual(routeOf(id), [route], `${id} is declared once at ${route}`)
	}
})

test('no page, menu entry or registry entry is left for App health', () => {
	assert.equal(PAGES.some((p) => p.id === 'AdminHealth'), false)
	assert.equal(PAGES.some((p) => p.route === '/admin/health'), false)
	const ids = []
	const walk = (nodes) => {
		for (const n of nodes || []) {
			ids.push(n.id)
			walk(n.children)
		}
	}
	walk(MENU)
	assert.equal(ids.includes('AdminHealthMenu'), false)
	const registry = readFileSync(new URL('../../src/registry.js', import.meta.url), 'utf8')
	assert.equal(/ScholiqAdminHealth/.test(registry), false)
})

// @spec openspec/specs/navigation/spec.md#scenario-a-former-learning-leaf-still-opens
// @spec openspec/specs/navigation/spec.md#scenario-former-leaf-routes-remain-directly-deep-linkable
test('the courses, enrolments and credentials leaves stay deep-linkable', () => {
	assert.deepEqual(routeOf('Courses'), ['/courses'])
	assert.deepEqual(routeOf('Enrolments'), ['/enrolments'])
	assert.deepEqual(routeOf('Credentials'), ['/credentials'])
})

test('Rollover is listed in the settings foldout and its page is declared', () => {
	const layout = readJson(new URL('../../src/menu-layout.json', import.meta.url))
	assert.ok(layout.settingsSection.includes('Rollover'))
	assert.ok(PAGES.some((p) => p.id === 'RolloverWizard'), 'its page is declared')
})
