// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// learniq#4154: the teacher dashboard's four lists as data, so a registered
// TeacherListWidget can draw each one. Run via `npm run test:js-unit`.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { TEACHER_LISTS, teacherListSpec } from '../../src/utils/teacherLists.js'

const translate = (text) => `[${text}]`
const route = (row) => ({ path: `/roll-call/${row.id}` })

test('each list names the schema, columns and index the dashboard template used', () => {
	const expected = {
		courses: ['Course', ['name', 'lifecycle', 'lessonCount'], '/courses'],
		assignments: ['Assignment', ['title', 'dueAt', 'lifecycle'], '/assignments'],
		sessions: ['Session', ['title', 'startsAt', 'lifecycle'], '/sessions'],
		cohorts: ['Cohort', ['name', 'period', 'lifecycle'], '/cohorts'],
	}
	assert.deepEqual(TEACHER_LISTS, Object.keys(expected))
	for (const [list, [schema, columns, indexRoute]] of Object.entries(expected)) {
		const spec = teacherListSpec(list, { translate })
		assert.equal(spec.schema, schema, list)
		assert.deepEqual(spec.columns, columns, list)
		assert.equal(spec.indexRoute, indexRoute, list)
		assert.equal(spec.label, `[${schema.toLowerCase()}]`, `${list} label is translated`)
	}
})

test('only the sessions list links its rows and footer to the register', () => {
	const sessions = teacherListSpec('sessions', { translate, rollCallRoute: route, rollCallPath: '/roll-call' })
	assert.equal(sessions.rowRoute, route)
	assert.equal(sessions.footerRoute, '/roll-call')
	assert.equal(sessions.footerLabel, '[Today\'s register]')
	for (const list of ['courses', 'assignments', 'cohorts']) {
		const spec = teacherListSpec(list, { translate, rollCallRoute: route, rollCallPath: '/roll-call' })
		assert.equal(spec.rowRoute, null, list)
		assert.equal(spec.footerRoute, null, list)
		assert.equal(spec.footerLabel, '', list)
	}
})

test('an unknown list is refused, not drawn as an empty card', () => {
	assert.throws(() => teacherListSpec('pupils', { translate }), /Unknown teacher list: pupils/)
})

test('the widget narrows a scoped teacher\'s list and marks sessions by today', () => {
	const source = readFileSync(new URL('../../src/views/widgets/TeacherListWidget.vue', import.meta.url), 'utf8')
	assert.match(source, /isScopedTeacher\(loadState\('learniq', 'primaryRole', ''\)\)/)
	assert.match(source, /pending: isScopedTeacher\(loadState\('learniq', 'primaryRole', ''\)\)/, 'a scoped teacher\'s list waits from the first render, before the list below fetches')
	assert.match(source, /sharedTeacherScope\(/)
	assert.match(source, /return sessions \? sessionsToMarkFilter\(own, new Date\(\)\) : own/)
	assert.match(source, /this\.list === 'sessions' \|\| this\.list === 'course-day-parts'/, 'the day parts card reads the sessions to mark')
	assert.match(source, /<CourseDayPartsWidget\s+v-if="list === 'course-day-parts'"/)
})
