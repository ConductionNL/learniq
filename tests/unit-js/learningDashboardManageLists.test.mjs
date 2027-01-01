// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The learning dashboard's manage lists link into the learning leaves: each list's "view all" names a
// page that exists and sits at its own leaf route (the courses list opens `/courses`), and each row
// opens an existing detail page.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
// @spec openspec/specs/dashboard/spec.md#scenario-learning-dashboard-manage-lists-link-into-the-learning-leaves

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const root = new URL('../../src/', import.meta.url)
const readJson = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'))
const PAGES = [
	...readJson('manifest.json').pages,
	...readdirSync(new URL('manifest.d/', root))
		.filter((name) => name.endsWith('.json'))
		.flatMap((name) => readJson('manifest.d/' + name).pages ?? []),
]
const byId = (id) => PAGES.find((p) => p.id === id)
const lists = byId('LearningDashboard').config.widgets.filter((w) => w.id.startsWith('manage-'))

test('the learning dashboard has manage lists for courses, curriculum, assignments and assessments', () => {
	const ids = lists.map((w) => w.id)
	for (const id of ['manage-courses', 'manage-curriculum', 'manage-assignments', 'manage-assessments']) {
		assert.ok(ids.includes(id), `${id} is missing from the learning dashboard`)
	}
})

test('every manage list links into an existing leaf page and opens an existing detail page', () => {
	for (const list of lists) {
		const { viewAllRoute, rowRoute } = list.content
		const leaf = byId(viewAllRoute.name)
		assert.ok(leaf, `${list.id} links to the missing page ${viewAllRoute.name}`)
		assert.notEqual(leaf.route, byId('LearningDashboard').route, `${list.id} links back to the dashboard`)
		assert.ok(byId(rowRoute), `${list.id} opens the missing page ${rowRoute}`)
	}
})

test('the courses list opens the courses leaf at /courses', () => {
	const courses = lists.find((w) => w.id === 'manage-courses')
	assert.equal(byId(courses.content.viewAllRoute.name).route, '/courses')
})
