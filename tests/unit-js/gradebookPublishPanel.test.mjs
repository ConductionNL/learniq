// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The batch publish panel of the gradebook page, pinned: one column per plan
// component, the concept marks a publish would send, and a publish that sends
// each one, keeps going when one is refused and names the refused learner.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { instanceOf, loadSfc, recordingAxios } from './support/loadSfc.mjs'

const FILE = 'src/components/sections/GradebookPublishPanel.vue'

/**
 * The panel over a transport that refuses the publish of entry g2.
 *
 * @return {Promise<{vm: object, http: object}>} The instance and its transport.
 */
async function panel() {
	const http = recordingAxios((call) => {
		if (call.url.includes('/g2/transition')) {
			const error = new Error('refused')
			error.response = { data: { message: 'The mark is locked.' } }
			throw error
		}
		return { data: {} }
	})
	const component = await loadSfc(FILE, {
		'@nextcloud/axios': { default: http },
		'@nextcloud/router': { generateUrl: (url) => url },
	})
	const vm = instanceOf(component, {
		$route: { params: { cohortId: 'co1', planId: 'p1' } },
		names: { anna: 'Anna de Vries' },
		plan: { components: [{ componentId: 'c1', label: 'Exam' }, { componentId: 'c2' }] },
		entries: [
			{ id: 'g1', learnerId: 'anna', componentId: 'c1', value: 7, lifecycle: 'concept' },
			{ id: 'g2', learnerId: 'bob', componentId: 'c1', value: 5, lifecycle: 'concept' },
			{ id: 'g3', learnerId: 'cy', componentId: 'c1', value: 9, lifecycle: 'published' },
			{ id: 'g4', learnerId: 'dee', componentId: 'c2', value: 6, lifecycle: 'concept' },
		],
	})
	return { vm, http }
}

test('the columns are the plan components, labelled by name or id', async () => {
	const { vm } = await panel()
	assert.deepEqual(vm.columns, [{ key: 'c1', label: 'Exam' }, { key: 'c2', label: 'c2' }])
})

test('a publish covers the concept marks of the chosen column only', async () => {
	const { vm } = await panel()
	vm.scope = 'c1'
	assert.deepEqual(vm.toPublish.map((entry) => entry.id), ['g1', 'g2'])
	vm.scope = vm.allComponents
	assert.deepEqual(vm.toPublish.map((entry) => entry.id), ['g1', 'g2', 'g4'])
})

test('a refused mark does not stop the rest and is reported by learner name', async () => {
	const { vm, http } = await panel()
	vm.scope = 'c1'
	await vm.publishAll()
	assert.equal(http.calls.length, 2)
	assert.deepEqual(http.calls.map((call) => call.body), [{ action: 'publish' }, { action: 'publish' }])
	assert.equal(vm.entries[0].lifecycle, 'published')
	assert.equal(vm.entries[1].lifecycle, 'concept')
	assert.equal(vm.report.published, 1)
	assert.deepEqual(vm.report.refused, [{ learnerId: 'bob', reason: 'The mark is locked.' }])
	assert.equal(vm.learnerName('anna'), 'Anna de Vries')
	assert.equal(vm.learnerName('bob'), 'bob')
	assert.equal(vm.publishing, false)
	assert.equal(vm.confirming, false)
})
