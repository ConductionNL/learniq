// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// learniq#4154: the teacher dashboard's four lists as data, so a registered
// TeacherListWidget can draw each one. Run via `npm run test:js-unit`.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { TEACHER_LISTS, teacherListFilter, teacherListSpec } from '../../src/utils/teacherLists.js'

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

test('a group teacher\'s card lists only their own groups; a school-wide reader gets no filter', () => {
	const scope = { cohortIds: ['groep-7'], courseIds: ['course-po'], programmeIds: [], learnerIds: [] }
	const now = new Date('2027-01-04T10:00:00Z')
	assert.deepEqual(teacherListFilter({ list: 'cohorts', userId: 'juf-7', scope, now }), { teacherIds: 'juf-7' })
	assert.deepEqual(teacherListFilter({ list: 'courses', userId: 'juf-7', scope, now }), { _ids: ['course-po'] })
	assert.deepEqual(teacherListFilter({ list: 'assignments', userId: 'juf-7', scope, now }), { cohortId: ['groep-7'] })
	assert.deepEqual(teacherListFilter({ list: 'courses', userId: 'juf-7', scope: null, now }), {})
})

test('the sessions list and the day parts card show the lessons that started today or earlier', () => {
	const scope = { cohortIds: ['groep-7'], courseIds: [], programmeIds: [], learnerIds: [] }
	const now = new Date('2027-01-04T10:00:00Z')
	for (const list of ['sessions', 'course-day-parts']) {
		const filter = teacherListFilter({ list, userId: 'juf-7', scope, now })
		assert.deepEqual(filter.cohortId, ['groep-7'], list)
		assert.equal(filter['_order[startsAt]'], 'desc', list)
		assert.ok(new Date(filter['startsAt[lte]']) >= now, `${list} ends at the end of the day`)
	}
	assert.equal(teacherListFilter({ list: 'sessions', userId: 'x', scope: null, now }).cohortId, undefined, 'school-wide: no group filter')
})

test('both cards wait for a scoped teacher\'s scope from the first render, through one mixin', () => {
	const mixin = readFileSync(new URL('../../src/mixins/teacherScopeCard.js', import.meta.url), 'utf8')
	assert.match(mixin, /pending: isScopedTeacher\(loadState\('learniq', 'primaryRole', ''\)\)/, 'set in data(), before a list below fetches in created()')
	assert.match(mixin, /sharedTeacherScope\(/)
	assert.match(mixin, /finally \{\s*this\.pending = false/)
	for (const name of ['TeacherListWidget', 'TeacherEngagementTileWidget']) {
		const source = readFileSync(new URL(`../../src/views/widgets/${name}.vue`, import.meta.url), 'utf8')
		assert.match(source, /mixins: \[teacherScopeCard\]/, name)
	}
	const list = readFileSync(new URL('../../src/views/widgets/TeacherListWidget.vue', import.meta.url), 'utf8')
	assert.match(list, /<CourseDayPartsWidget\s+v-if="list === 'course-day-parts'"/)
})
