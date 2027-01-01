// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// learniq#4154: the teacher dashboard's cards read the group teacher's scope
// themselves, once per page. Run via `npm run test:js-unit`.

import assert from 'node:assert/strict'
import { beforeEach, test } from 'node:test'
import {
	forgetTeacherScopes,
	noScopedRows,
	readTeacherScope,
	SCOPE_LIMIT,
	scopeListPath,
	sharedTeacherScope,
} from '../../src/utils/teacherScopeRead.js'

const COHORTS = [
	{ id: 'groep-7', teacherIds: ['juf-7'], courseId: 'course-po', programmeId: 'prog-po', learnerIds: ['p1', 'p2'] },
	{ id: 'groep-8', teacherIds: ['juf-7', 'meester-8'], learnerIds: ['p3'] },
]
const PROGRAMMES = [{ id: 'prog-po', courseIds: ['course-rekenen', 'course-taal'] }]

function reader(calls, { programmes = PROGRAMMES, cohorts = COHORTS } = {}) {
	return async (schema, filter) => {
		calls.push([schema, filter])
		return schema === 'Cohort' ? cohorts : programmes
	}
}

beforeEach(() => forgetTeacherScopes())

test('the scope is the cohorts that list the teacher and the courses they run', async () => {
	const calls = []
	const scope = await readTeacherScope('juf-7', reader(calls))
	assert.deepEqual(calls, [['Cohort', { teacherIds: 'juf-7' }], ['Programme', { _ids: ['prog-po'] }]])
	assert.deepEqual(scope.cohortIds, ['groep-7', 'groep-8'])
	assert.deepEqual(scope.courseIds.sort(), ['course-po', 'course-rekenen', 'course-taal'])
	assert.deepEqual(scope.programmeIds, ['prog-po'])
	assert.deepEqual(scope.learnerIds, ['p1', 'p2', 'p3'])
})

test('a teacher whose cohorts run no programme reads no programmes', async () => {
	const calls = []
	const scope = await readTeacherScope('meester-8', reader(calls, { cohorts: [COHORTS[1]] }))
	assert.deepEqual(calls.map(([schema]) => schema), ['Cohort'])
	assert.deepEqual(scope.cohortIds, ['groep-8'])
	assert.deepEqual(scope.courseIds, [])
})

test('every card on the page shares one read per teacher', async () => {
	const calls = []
	const read = reader(calls)
	const [first, second] = await Promise.all([sharedTeacherScope('juf-7', read), sharedTeacherScope('juf-7', read)])
	assert.equal(first, second)
	assert.equal(calls.filter(([schema]) => schema === 'Cohort').length, 1)
	await sharedTeacherScope('meester-8', read)
	assert.equal(calls.filter(([schema]) => schema === 'Cohort').length, 2, 'another teacher reads their own')
})

test('a failed read gives a scope that matches nothing, never the whole school', async () => {
	const scope = await sharedTeacherScope('juf-7', async () => {
		throw new Error('refused')
	})
	assert.deepEqual(scope, noScopedRows())
	assert.ok(Object.values(scope).every((ids) => Array.isArray(ids) && ids.length === 0))
})

test('the list path asks learniq objects with the scope limit and the filter', () => {
	const path = scopeListPath('Cohort', { teacherIds: 'juf-7' })
	assert.ok(path.startsWith('/apps/openregister/api/objects/learniq/Cohort?'))
	const params = new URLSearchParams(path.split('?')[1])
	assert.equal(params.get('_limit'), String(SCOPE_LIMIT))
	assert.equal(params.get('teacherIds'), 'juf-7')
})
