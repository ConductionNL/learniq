// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The Learning and People landing pages collapsed their leaves into cards.
// Every former leaf page stays declared in the effective manifest with its old
// route, once, and none of them is a redirect, so a deep link still lands on
// the page itself and not on a landing page or the dashboard. The manifest is
// built with the library's own buildManifest() and the app's menu-layout.json,
// as src/main.js does, and main.js turns each page into one route.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const LAYOUT = readJson(new URL('../../src/menu-layout.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((n) => n.endsWith('.json'))
	.sort()
	.map((name) => readJson(new URL(name, dir)))

const PAGES = buildManifest(
	structuredClone(BASE),
	structuredClone(FRAGMENTS),
	structuredClone(LAYOUT),
).pages

/**
 * Assert each route is declared by exactly one page that renders itself.
 *
 * @param {Array<string>} routes The former leaf routes.
 */
function assertRoutable(routes) {
	for (const route of routes) {
		const declared = PAGES.filter((page) => page.route === route)
		assert.equal(declared.length, 1, `${route} is declared by one page`)
		assert.equal(declared[0].redirect, undefined, `${route} is no redirect`)
		assert.equal(declared[0].type, 'index', `${route} renders its own list`)
	}
}

// @e2e navigation::all-former-learning-leaf-routes-remain-routable-after-collapse
test('every former Learning leaf keeps its route as a page of its own', () => {
	assertRoutable([
		'/courses',
		'/curriculum/programmes',
		'/learning-plans',
		'/assignments',
		'/assessments',
		'/grades/entries',
	])
})

// @e2e navigation::all-former-people-leaf-routes-remain-routable-after-collapse
test('every former People leaf keeps its route as a page of its own', () => {
	assertRoutable([
		'/learner-profiles',
		'/enrolments',
		'/attendance/records',
		'/credentials',
	])
})

// @e2e navigation::former-leaf-routes-remain-directly-deep-linkable
test('the three leaf routes the restructure names are still pages of their own', () => {
	assertRoutable(['/courses', '/enrolments', '/credentials'])
})

test('no two pages share a route, so a deep link has one target', () => {
	const routes = new Set(PAGES.map((page) => page.route))
	assert.equal(routes.size, PAGES.length, 'no two pages share a route')
})
