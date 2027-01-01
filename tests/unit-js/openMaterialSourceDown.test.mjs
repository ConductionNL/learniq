// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// open-learning-material, "Edurep does not answer": when the source times out
// the panel says Edurep does not answer, offers Try again and Search your own
// files, and leaves the materials already added alone. Pinned through the
// state component's own computed values and the modal's search method with a
// stubbed axios. That the panel is drawn in a browser is not asserted here.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { instanceOf, loadSfc } from './support/loadSfc.mjs'

const http = { answer: null }
const modalComponent = await loadSfc('src/modals/OpenMaterialSearchModal.vue', {
	'@nextcloud/axios': {
		default: {
			get: async () => {
				if (http.answer instanceof Error) throw http.answer
				return http.answer
			},
		},
	},
	'@nextcloud/router': { generateUrl: (path) => `/nc${path}` },
})
const stateComponent = await loadSfc('src/components/openMaterial/OpenMaterialState.vue')

/**
 * The state component for a state, with t() returning the English source.
 *
 * @param {string} state idle, empty or down.
 * @return {object} The instance.
 */
function stateOf(state) {
	const vm = instanceOf(stateComponent)
	vm.state = state
	vm.query = ''
	vm.suggestions = []
	vm.t = (app, text) => text
	return vm
}

test('a timeout from the source shows the panel as down', async () => {
	const vm = Object.assign(instanceOf(modalComponent), { query: 'betoog' })
	vm.$data = vm
	http.answer = new Error('timeout')

	await vm.search(1)

	assert.equal(vm.state, 'down')
	assert.equal(vm.loading, false)
})

test('the down panel says Edurep does not answer and that added material keeps working', () => {
	const vm = stateOf('down')

	assert.equal(vm.heading, 'Edurep does not answer')
	assert.match(vm.text, /Material you already added keeps working/)
})

test('the down panel offers Try again and Search your own files, and nothing else', () => {
	const actions = stateOf('down').actions

	assert.deepEqual(actions.map((a) => [a.id, a.label]), [
		['retry', 'Try again'],
		['own-files', 'Search your own files'],
	])
})

test('the other states do not say the source is down', () => {
	assert.notEqual(stateOf('idle').heading, 'Edurep does not answer')
	assert.notEqual(stateOf('empty').heading, 'Edurep does not answer')
})
