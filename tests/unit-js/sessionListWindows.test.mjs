// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The two session lists of the timetable: today's sessions and the sessions of
// the next seven days. Each is an index page on the Session schema whose window
// is declared in the manifest with the shared @today filter tokens, so no
// component code decides what "today" or "this week" means.
//
// @spec openspec/specs/timetabling/spec.md#requirement-sessions-has-today--and-week-scoped-index-views

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const ROOT = fileURLToPath(new URL('../../', import.meta.url))

/**
 * A page of the learning manifest fragment, by id.
 *
 * @param {string} id The page id.
 * @return {object} The page.
 */
function page(id) {
	const fragment = JSON.parse(readFileSync(ROOT + 'src/manifest.d/learning.json', 'utf8'))
	const found = fragment.pages.find((candidate) => candidate.id === id)
	assert.ok(found, `${id} is declared`)
	return found
}

// @spec openspec/specs/timetabling/spec.md#scenario-a-teacher-opens-todays-sessions
test("today's sessions list the Session rows that start from the start of today until the start of tomorrow", () => {
	const today = page('SessionsToday')

	assert.equal(today.type, 'index')
	assert.equal(today.config.schema, 'Session')
	assert.deepEqual(today.config.filter, { 'startsAt[gte]': '@today', 'startsAt[lt]': '@today+1d' })
})

// @spec openspec/specs/timetabling/spec.md#scenario-a-teacher-opens-this-weeks-sessions
test("this week's sessions list the Session rows that start from today until seven days on", () => {
	const week = page('SessionsThisWeek')

	assert.equal(week.type, 'index')
	assert.equal(week.config.schema, 'Session')
	assert.deepEqual(week.config.filter, { 'startsAt[gte]': '@today', 'startsAt[lt]': '@today+7d' })
})

test('the two lists differ only in how far their window reaches', () => {
	const today = page('SessionsToday')
	const week = page('SessionsThisWeek')

	assert.notEqual(today.route, week.route, 'each list has its own address')
	assert.equal(today.config.filter['startsAt[gte]'], week.config.filter['startsAt[gte]'], 'both start at the start of today')
	assert.deepEqual(today.config.columns, week.config.columns, 'both show the same columns')
})
