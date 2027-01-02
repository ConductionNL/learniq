// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The Leaderboard page is a declared dashboard (learniq#4628): the cohort
// select reads the active leaderboards, the ranking is a table on the
// authorizing endpoint, and the opt-out switch is the one registered widget,
// which still reads and writes the caller's own preference.
//
// @spec openspec/changes/declarative-pages-g3-2-leaderboard-view/specs/engagement/spec.md#requirement-the-leaderboard-page-is-manifest-config

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'
import { instanceOf, loadSfc } from './support/loadSfc.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => readFileSync(resolve(root, file), 'utf8')
const page = JSON.parse(read('src/manifest.d/progress.json')).pages.find((p) => p.id === 'LeaderboardView')
const widgets = Object.fromEntries(page.config.widgets.map((w) => [w.id, w]))

test('the page is a dashboard on its old route, not a routed custom view', () => {
	assert.equal(page.route, '/engagement/leaderboard')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined)
	assert.equal(existsSync(resolve(root, 'src/views/LeaderboardView.vue')), false)
	assert.doesNotMatch(read('src/registry.js'), /\bLeaderboardView\b/)
})

test('the cohort select offers the active leaderboards, valued by cohort', () => {
	const [filter] = page.config.pageFilters
	assert.equal(filter.key, 'cohort')
	assert.deepEqual(filter.optionsFrom, {
		register: 'learniq',
		schema: 'Leaderboard',
		filter: { lifecycle: 'active' },
		valueField: 'cohortId',
		labelField: 'name',
	})
})

test('the ranking is a table on the authorizing endpoint for the chosen cohort', () => {
	const table = widgets['leaderboard-rankings']
	assert.equal(table.type, 'object-table')
	assert.deepEqual(table.content.endpointSource, {
		url: '/apps/learniq/api/leaderboard/@workspace.cohort',
		responsePath: 'results',
	})
	assert.deepEqual(table.content.columns.map((c) => c.key), ['rank', 'learnerId', 'level', 'totalPoints'])
	assert.ok(table.content.emptyText)
})

test('the ranking carries no name: pupils see each other by id only', () => {
	const table = widgets['leaderboard-rankings']
	assert.ok(!table.content.columns.some((c) => /name/i.test(c.key)))
	assert.doesNotMatch(read('lib/Controller/LeaderboardController.php'), /learnerName|getDisplayName/)
})

test('the opt-out switch is a registered widget on the page', () => {
	assert.equal(widgets['leaderboard-opt-out'].type, 'LeaderboardOptOutWidget')
	assert.match(read('src/registry.js'), /LeaderboardOptOutWidget: \{\s+kind: 'widget'/)
	assert.deepEqual(page.config.layout.map((l) => l.widgetId), ['leaderboard-opt-out', 'leaderboard-rankings'])
})

const http = { gets: [], puts: [], answer: null, failPut: false }
const shown = []
const component = await loadSfc('src/views/LeaderboardOptOutWidget.vue', {
	'@nextcloud/axios': {
		default: {
			get: async (url) => {
				http.gets.push(url)
				if (http.answer instanceof Error) throw http.answer
				return http.answer
			},
			put: async (url, body) => {
				http.puts.push([url, body])
				if (http.failPut) throw new Error('500')
				return { data: {} }
			},
		},
	},
	'@nextcloud/router': {
		generateUrl: (path, params = {}) => `/nc${path.replace(/\{(\w+)\}/g, (_, key) => params[key])}`,
	},
	'@nextcloud/dialogs': {
		showError: (message) => shown.push(message),
	},
})

test('the switch shows the stored opt-out, and unreadable counts as not opted out', async () => {
	http.answer = { data: { value: 'true' } }
	const vm = instanceOf(component)
	await vm.load()
	assert.equal(vm.optedOut, true)
	assert.equal(http.gets.at(-1), '/nc/apps/learniq/api/preferences/leaderboardoptout')

	http.answer = new Error('500')
	await vm.load()
	assert.equal(vm.optedOut, false)
})

test('a failed save says so and leaves the switch where it was', async () => {
	const vm = instanceOf(component, { optedOut: false })
	http.failPut = true
	await vm.toggle(true)
	http.failPut = false
	assert.equal(vm.optedOut, false)
	assert.equal(vm.saving, false)
	assert.equal(shown.at(-1), 'Your choice could not be saved. Please try again.')
})

test('toggling saves the preference and then moves the switch', async () => {
	const vm = instanceOf(component)
	await vm.toggle(true)
	assert.deepEqual(http.puts.at(-1), ['/nc/apps/learniq/api/preferences/leaderboardoptout', { value: 'true' }])
	assert.equal(vm.optedOut, true)
	assert.equal(vm.saving, false)
	await vm.toggle(false)
	assert.deepEqual(http.puts.at(-1)[1], { value: '' })
	assert.equal(vm.optedOut, false)
})
