/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The grade impact page is a declared dashboard whose body is the one
 * GradeImpactDetail section, and the view draws no page header.
 *
 * @spec openspec/changes/declarative-pages-g1-1-grade-impact-detail/specs/grading/spec.md#requirement-the-grade-impact-detail-page-is-manifest-config
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => readFileSync(resolve(root, file), 'utf8')
const fragment = JSON.parse(read('src/manifest.d/learning.json'))
const page = fragment.pages.find((p) => p.id === 'GradeImpactDetail')

test('the page is a dashboard and not a routed custom page', () => {
	assert.equal(page.type, 'dashboard')
	assert.equal(page.route, '/grades/entries/:id/impact')
	assert.equal(page.component, undefined)
})

test('its body is the one GradeImpactDetail section', () => {
	assert.deepEqual(page.config.widgets, [])
	assert.deepEqual(page.config.bodyWidgets, [
		{
			id: 'grade-impact',
			component: 'GradeImpactDetail',
			placement: 'after-grid',
		},
	])
})

test('the view is registered as a section and draws no page header', () => {
	assert.match(read('src/registry.js'), /GradeImpactDetail: \{\s+kind: 'section'/)
	assert.ok(!read('src/views/GradeImpactDetail.vue').includes('CnPageHeader'))
})
