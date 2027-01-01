/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The room use page is a declared dashboard whose body is the one
 * RoomUtilisationReport section, and the view draws no header of its own.
 *
 * @spec openspec/changes/declarative-pages-g3-1-room-utilisation-report/specs/school-structure/spec.md#requirement-the-room-use-page-is-manifest-config
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => readFileSync(resolve(root, file), 'utf8')
const fragment = JSON.parse(read('src/manifest.d/learning.json'))
const page = fragment.pages.find((p) => p.id === 'RoomUtilisationReport')

test('the page is a dashboard and not a routed custom page', () => {
	assert.equal(page.type, 'dashboard')
	assert.equal(page.route, '/reports/room-use')
	assert.equal(page.component, undefined)
})

test('its body is the one RoomUtilisationReport section', () => {
	assert.deepEqual(page.config.widgets, [])
	assert.deepEqual(page.config.bodyWidgets, [
		{
			id: 'room-use-report',
			component: 'RoomUtilisationReport',
			placement: 'after-grid',
		},
	])
})

test('the view is registered as a section', () => {
	assert.match(
		read('src/registry.js'),
		/RoomUtilisationReport: \{\s+kind: 'section'/,
	)
})

test('the intro is a catalogue string and the view draws no header', () => {
	const en = JSON.parse(read('l10n/source/en.json')).translations
	assert.ok(page.config.description in en)
	assert.ok(!read('src/views/RoomUtilisationReport.vue').includes('CnPageHeader'))
})
