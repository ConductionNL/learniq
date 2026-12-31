// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// navigation: the leaderboard page has no sidebar item in the simple structure
// profile, and its route is still declared once, so a direct link opens it.
// Read from the manifest files as src/main.js merges them; the page itself is
// drawn by the library's page renderer from that declaration.
//
// @spec openspec/specs/navigation/spec.md#scenario-a-former-engagement-page-still-opens
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson(new URL(name, dir)))
const PAGES = [BASE, ...FRAGMENTS].flatMap((manifest) => manifest.pages || [])
const SIMPLE = readJson(new URL('../../src/menu-layout.simple.json', import.meta.url))

test('the simple sidebar draws no leaderboard item and removes the manifest one', () => {
	assert.ok(SIMPLE.removals.includes('LeaderboardViewMenu'), 'the manifest menu entry is removed by name')
	const drawn = (SIMPLE.menu || []).filter(
		(item) => item.id === 'LeaderboardViewMenu' || item.route === 'LeaderboardView',
	)
	assert.deepEqual(drawn, [], 'the profile adds no entry of its own for the leaderboard')
})

test('the leaderboard page stays declared once, at its own route', () => {
	const declared = PAGES.filter((page) => page.id === 'LeaderboardView')
	assert.equal(declared.length, 1)
	assert.equal(declared[0].route, '/engagement/leaderboard')
	assert.equal(declared[0].component, 'LeaderboardView')
	const sameRoute = PAGES.filter((page) => page.route === '/engagement/leaderboard')
	assert.deepEqual(sameRoute.map((page) => page.id), ['LeaderboardView'], 'no other page takes the route')
})
