/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * school-structure, "Frontend is declarative for Staff and
 * SubjectTeacherAssignment": both are manifest index and detail page pairs
 * with no custom component, and the group page lists its subject teachers,
 * each row linking to that assignment's own detail page.
 *
 * @spec openspec/specs/school-structure/spec.md#scenario-a-coordinator-sees-which-teacher-covers-which-subject-from-the-group-page
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

function pagesOf(fragment) {
	return JSON.parse(
		readFileSync(
			new URL(`../../src/manifest.d/${fragment}`, import.meta.url),
			'utf8',
		),
	).pages
}

const learning = pagesOf('learning.json')
const people = pagesOf('people.json')

test('Staff and SubjectTeacherAssignment are declarative index and detail pairs', () => {
	for (const [pages, schema] of [
		[people, 'Staff'],
		[learning, 'SubjectTeacherAssignment'],
	]) {
		const own = pages.filter((p) => p.config?.schema === schema)
		assert.deepEqual(
			own.map((p) => p.type).sort(),
			['detail', 'index'],
			`${schema} has one index and one detail page`,
		)
		for (const p of own) {
			assert.equal(p.component, undefined, `${p.id} names no custom component`)
		}
	}
})

test('the group page lists its subject teachers, each linking to its own detail page', () => {
	const cohort = learning.find((p) => p.id === 'CohortDetail')
	const roster = cohort.config.widgets.find(
		(w) =>
			w.type === 'object-list'
			&& w.content?.schema === 'SubjectTeacherAssignment',
	)
	assert.ok(roster, 'CohortDetail has a subject-teacher roster')
	assert.deepEqual(
		roster.content.filter,
		{ cohortId: '@objectId' },
		"only this group's assignments",
	)
	const detail = learning.find((p) => p.id === roster.content.rowRoute)
	assert.ok(detail, 'each row opens a declared page')
	assert.equal(detail.type, 'detail')
	assert.equal(detail.config.schema, 'SubjectTeacherAssignment')
})
