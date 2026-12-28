// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// assignments: a new Assignment starts in draft, a draft stays with the
// teachers (everyone signed in reads only published and closed assignments),
// and a published one carries its instructions and hand-in date. The register
// declares all of it, so the test reads the register.
//
// @spec openspec/specs/assignments/spec.md#scenario-a-learner-sees-a-published-assignment-with-its-date
// @spec openspec/specs/assignments/spec.md#scenario-a-draft-assignment-stays-with-the-teacher
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const assignment = JSON.parse(
	readFileSync(new URL('../../lib/Settings/learniq_register.json', import.meta.url), 'utf8'),
).components.schemas.Assignment
const lifecycle = assignment['x-openregister-lifecycle']
const TEACHER_GROUPS = ['instructors', 'hr', 'compliance-officers', 'team-leads']

test('a new assignment starts in draft', () => {
	assert.equal(lifecycle.initial, 'draft')
	assert.equal(lifecycle.transitions.publish.from, 'draft')
	assert.equal(lifecycle.transitions.publish.to, 'published')
})

test('a draft is read by the teacher groups only', () => {
	const groups = assignment.authorization.read.filter((rule) => typeof rule === 'string')
	assert.deepEqual(groups, TEACHER_GROUPS)
	const open = assignment.authorization.read.filter((rule) => typeof rule === 'object')
	assert.equal(open.length, 1)
	assert.equal(open[0].group, 'authenticated')
	assert.deepEqual(open[0].match, { lifecycle: { $in: ['published', 'closed'] } })
	assert.equal(open[0].match.lifecycle.$in.includes('draft'), false)
})

test('publishing passes AssignmentPublishGuard', () => {
	assert.equal(
		lifecycle.transitions.publish.requires,
		'OCA\\Learniq\\Lifecycle\\AssignmentPublishGuard',
	)
	assert.ok(existsSync(new URL('../../lib/Lifecycle/AssignmentPublishGuard.php', import.meta.url)))
})

test('an assignment carries its instructions and hand-in date', () => {
	assert.equal(assignment.properties.instructions.type, 'string')
	assert.equal(assignment.properties.dueAt.type, 'string')
	assert.equal(assignment.properties.dueAt.format, 'date-time')
})
