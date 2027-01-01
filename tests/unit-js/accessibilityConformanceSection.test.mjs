// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The conformance section on the declared AccessibilityStatement page reads the
// criteria attached to the statement record, gates editing on the role, and
// reads the criteria again after a recorded result.

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { loadSfcScript } from './sfcScript.mjs'

const stubs = {
	role: 'learner',
	'@conduction/nextcloud-vue': { useObjectStore: () => stubs.store },
	'@nextcloud/axios': { default: { get: (url) => stubs.get(url) } },
	'@nextcloud/initial-state': { loadState: (app, key, fallback) => (key === 'primaryRole' ? stubs.role : fallback) },
	'@nextcloud/router': { generateUrl: (path) => path },
	'@nextcloud/vue': {},
}

const component = await loadSfcScript('src/components/sections/AccessibilityConformance.vue', stubs)

/**
 * A stand-in `this`: data, computed as getters and bound methods.
 *
 * @param {object} record the statement record the section context carries
 * @return {object}
 */
function instance(record) {
	const ctx = { ...component.data.call({}), cnSectionContext: { object: record }, t: (app, text) => text }
	for (const [name, getter] of Object.entries(component.computed)) {
		Object.defineProperty(ctx, name, { get: getter.bind(ctx) })
	}
	for (const [name, fn] of Object.entries(component.methods)) {
		ctx[name] = fn.bind(ctx)
	}
	return ctx
}

const record = {
	id: 's-1',
	criteria: [
		{ criterion: '1.1.1', result: 'pass' },
		{ criterion: '1.4.3', result: 'fail' },
	],
}

test('the criteria come from the statement record', () => {
	const section = instance(record)
	assert.equal(section.statementId, 's-1')
	assert.deepEqual(section.criteria.map((row) => row.criterion), ['1.1.1', '1.4.3'])
	assert.equal(section.summary.total, 2)
	assert.equal(section.summary.pass, 1)
	assert.equal(section.summary.fail, 1)
})

test('a learner may not record results; a compliance officer may', async () => {
	stubs.role = 'learner'
	assert.equal(component.data.call({}).canEdit, false)
	stubs.role = 'compliance-officer'
	assert.equal(component.data.call({}).canEdit, true)
	stubs.role = 'learner'
})

test('an unknown result reads as not tested, and only web links are links', () => {
	const section = instance(record)
	assert.equal(section.resultLabel('weird'), 'Not tested')
	assert.equal(section.resultLabel('pass'), 'Pass')
	assert.equal(section.isLink('https://example.org/report'), true)
	assert.equal(section.isLink('internal audit 12'), false)
})

test('after a recorded result the criteria are read again', async () => {
	const section = instance(record)
	section.editing = record.criteria[1]
	let loads = 0
	section.loadEditorData = async () => { loads++ }
	stubs.get = async (url) => {
		assert.equal(url, '/apps/learniq/api/accessibility')
		return { data: { criteria: [{ criterion: '1.4.3', result: 'pass' }] } }
	}
	await section.onSaved()
	assert.equal(section.editing, null)
	assert.deepEqual(section.criteria, [{ criterion: '1.4.3', result: 'pass' }])
	assert.equal(loads, 1)
})

test('a failed reload after a save does not throw', async () => {
	const section = instance(record)
	section.editing = record.criteria[0]
	stubs.get = async () => { throw new Error('offline') }
	await section.onSaved()
	assert.equal(section.editing, null)
	assert.equal(section.reloadFailed, true)
	assert.deepEqual(section.criteria.map((row) => row.criterion), ['1.1.1', '1.4.3'])
})
