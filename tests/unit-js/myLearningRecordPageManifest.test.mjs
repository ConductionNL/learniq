/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * The learner's own learning record page is a declared detail page over the
 * id-less endpoint, its body the one MyLearningRecordView section, and the
 * view draws no page header.
 *
 * @spec openspec/changes/declarative-pages-g1-2-my-learning-record-view/specs/portable-learning-record/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => readFileSync(resolve(root, file), 'utf8')
const fragment = JSON.parse(read('src/manifest.d/my-learning.json'))
const page = fragment.pages.find((p) => p.id === 'MyLearningRecordView')

test('the page is a detail page and not a routed custom page', () => {
	assert.equal(page.type, 'detail')
	assert.equal(page.route, '/learning-records/me')
	assert.equal(page.component, undefined)
})

test('it reads the one record from the endpoint without an id', () => {
	assert.equal(page.config.entitySource, 'endpoint')
	assert.deepEqual(page.config.sourceConfig, {
		url: '/apps/learniq/api/learning-records/me',
		singleton: true,
	})
})

test('its body is the one MyLearningRecordView section', () => {
	assert.deepEqual(page.config.bodyWidgets, [
		{
			id: 'my-learning-record',
			component: 'MyLearningRecordView',
			placement: 'before-body',
		},
	])
})

test('the view is registered as a section and draws no page header', () => {
	assert.match(
		read('src/registry.js'),
		/MyLearningRecordView: \{\s+kind: 'section'/,
	)
	assert.ok(!read('src/views/MyLearningRecordView.vue').includes('CnPageHeader'))
})
