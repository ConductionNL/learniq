// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// SessionsToday and SessionsThisWeek are index pages on the Session schema, scoped by a half-open
// range on `startsAt` written in the shared `@today` filter-token grammar. The range is resolved
// here with the library's own resolver, the one the index page runs, so a token the resolver does
// not know, or a range that is not one day and seven days wide, fails.
//
// @spec openspec/specs/timetabling/spec.md

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

globalThis.window ??= globalThis
const { resolveFilterTokens } = await import(
	'../../node_modules/@conduction/nextcloud-vue/src/utils/resolveFilterTokens.js'
)

const root = new URL('../../', import.meta.url)
const readJson = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'))
const PAGES = [readJson('src/manifest.json'), ...readdirSync(new URL('src/manifest.d/', root))
	.filter((name) => name.endsWith('.json'))
	.map((name) => readJson('src/manifest.d/' + name))].flatMap((part) => part.pages || [])

const page = (id) => PAGES.find((candidate) => candidate.id === id)
const DAY = 24 * 60 * 60 * 1000

/**
 * The days between the two ends of the page's resolved `startsAt` range.
 *
 * @param {string} id The page id.
 * @return {{from: string, days: number}} The first day and the width of the range.
 */
function range(id) {
	const resolved = resolveFilterTokens(page(id).config.filter)
	const from = resolved['startsAt[gte]']
	const until = resolved['startsAt[lt]']
	assert.match(from, /^\d{4}-\d{2}-\d{2}/)
	assert.match(until, /^\d{4}-\d{2}-\d{2}/)
	return { from, days: (Date.parse(until) - Date.parse(from)) / DAY }
}

test('SessionsToday is an index of sessions that opens on today and ends before tomorrow', () => {
	assert.equal(page('SessionsToday').type, 'index')
	assert.equal(page('SessionsToday').config.schema, 'Session')
	assert.equal(range('SessionsToday').days, 1)
	assert.equal(range('SessionsToday').from, resolveFilterTokens({ day: '@today' }).day)
})

test('SessionsThisWeek is an index of sessions that opens on today and ends before the eighth day', () => {
	assert.equal(page('SessionsThisWeek').type, 'index')
	assert.equal(page('SessionsThisWeek').config.schema, 'Session')
	assert.equal(range('SessionsThisWeek').days, 7)
	assert.equal(range('SessionsThisWeek').from, resolveFilterTokens({ day: '@today' }).day)
})

test('both pages filter on the session start and nothing else', () => {
	for (const id of ['SessionsToday', 'SessionsThisWeek']) {
		assert.deepEqual(Object.keys(page(id).config.filter).sort(), ['startsAt[gte]', 'startsAt[lt]'])
	}
})
