// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The "Record result" row action's dialog reads the published statement, its
// limitations and the row's stored result itself, because a manifest row action
// hands a modal only its row. Pinned through the component's own methods with a
// stand-in object store.

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { loadSfcScript } from './sfcScript.mjs'

const stubs = {
	'@conduction/nextcloud-vue': { useObjectStore: () => stubs.store },
	'./CriterionResultDialog.vue': { default: {} },
}

/**
 * A store that answers fetchCollection from `answers` in order and logs every call.
 *
 * @param {Array<Function>} answers one function per fetchCollection call
 * @return {object}
 */
function recordingStore(answers) {
	const calls = []
	return {
		calls,
		registerObjectType: (...args) => calls.push(['register', ...args]),
		fetchCollection: (...args) => {
			calls.push(['fetch', ...args])
			return answers.shift()()
		},
	}
}

const component = await loadSfcScript('src/dialogs/CriterionResultRowDialog.vue', stubs)

/**
 * A fresh `this` for the dialog, with its data and methods, logging emits.
 *
 * @param {object} props the props the row action passes
 * @return {object}
 */
function dialog(props) {
	const ctx = { ...component.data(), ...props, emitted: [] }
	ctx.$emit = (name) => ctx.emitted.push(name)
	for (const [name, fn] of Object.entries(component.methods)) {
		ctx[name] = fn.bind(ctx)
	}
	return ctx
}

test('the dialog reads the statement, its limitations and the row\'s latest result', async () => {
	const older = { id: 'r1', wcagCriterion: '1.1.1', testedOn: '2026-01-01' }
	const newer = { id: 'r2', wcagCriterion: '1.1.1', testedOn: '2026-06-01' }
	stubs.store = recordingStore([
		async () => [{ id: 's1' }],
		async () => [{ id: 'l1' }],
		async () => [newer, { id: 'r3', wcagCriterion: '2.4.7', testedOn: '2026-12-01' }, older],
	])
	const ctx = dialog({ object: { criterion: '1.1.1', title: 'Non-text content', level: 'A' } })
	await ctx.load()
	assert.deepEqual(stubs.store.calls, [
		['register', 'learniq-accessibility-statement', 'accessibility-statement', 'learniq'],
		['register', 'learniq-accessibility-limitation', 'accessibility-limitation', 'learniq'],
		['register', 'learniq-accessibility-criterion-result', 'accessibility-criterion-result', 'learniq'],
		['fetch', 'learniq-accessibility-statement', { lifecycle: 'published', _limit: 1 }],
		['fetch', 'learniq-accessibility-limitation', { accessibilityStatementId: 's1' }],
		['fetch', 'learniq-accessibility-criterion-result', { accessibilityStatementId: 's1' }],
	])
	assert.deepEqual(ctx.statement, { id: 's1' })
	assert.deepEqual(ctx.limitations, [{ id: 'l1' }])
	assert.equal(ctx.record.id, 'r2')
	assert.equal(ctx.ready, true)
	assert.deepEqual(ctx.emitted, [])
})

test('a criterion without a stored result opens with no record', async () => {
	stubs.store = recordingStore([
		async () => [{ '@self': { id: 'self-1' } }],
		async () => [],
		async () => [{ id: 'r3', wcagCriterion: '2.4.7' }],
	])
	const ctx = dialog({ object: { criterion: '1.1.1' } })
	await ctx.load()
	assert.deepEqual(stubs.store.calls[4], ['fetch', 'learniq-accessibility-limitation', { accessibilityStatementId: 'self-1' }])
	assert.equal(ctx.record, null)
	assert.equal(ctx.ready, true)
})

test('without a published statement the dialog closes and shows nothing', async () => {
	for (const answer of [async () => [], async () => { throw new Error('down') }]) {
		stubs.store = recordingStore([answer])
		const ctx = dialog({ object: { criterion: '1.1.1' } })
		await ctx.load()
		assert.deepEqual(ctx.emitted, ['close'])
		assert.equal(ctx.ready, false)
		assert.equal(stubs.store.calls.filter((c) => c[0] === 'fetch').length, 1)
	}
})
