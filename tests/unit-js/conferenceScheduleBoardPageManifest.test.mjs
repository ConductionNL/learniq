/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The conference schedule board page is a declared dashboard whose body is the one
 * ConferenceScheduleBoard section, and the view draws no page header.
 *
 * @spec openspec/changes/declarative-pages-g3-1-conference-schedule-board/specs/parent-conferences/spec.md#requirement-the-conference-schedule-board-page-is-manifest-config
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => readFileSync(resolve(root, file), 'utf8')
const fragment = JSON.parse(read('src/manifest.d/guardian-meetings.json'))
const page = fragment.pages.find((p) => p.id === 'ConferenceScheduleBoard')

test('the page is a dashboard and not a routed custom page', () => {
	assert.equal(page.type, 'dashboard')
	assert.equal(page.route, '/conferences/schedule-board')
	assert.equal(page.component, undefined)
})

test('its body is the one ConferenceScheduleBoard section', () => {
	assert.deepEqual(page.config.widgets, [])
	assert.deepEqual(page.config.bodyWidgets, [
		{
			id: 'conference-schedule-board',
			component: 'ConferenceScheduleBoard',
			placement: 'after-grid',
		},
	])
})

test('the view is registered as a section and draws no page header', () => {
	assert.match(
		read('src/registry.js'),
		/ConferenceScheduleBoard: \{\s+kind: 'section'/,
	)
	assert.ok(
		!read('src/views/ConferenceScheduleBoard.vue').includes('CnPageHeader'),
	)
})
