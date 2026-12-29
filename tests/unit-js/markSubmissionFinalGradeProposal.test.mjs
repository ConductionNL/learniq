// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The marking screen of a double-marked submission whose assignment uses the
// average rule: when every mark is in, the final grade field starts at the
// average of the marks, and the screen only reads. Nothing is saved or
// returned until the coordinator confirms.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/assignments/spec.md#scenario-the-average-rule-proposes-a-grade-and-waits-for-a-person

import assert from 'node:assert/strict'
import { afterEach, beforeEach, test } from 'node:test'
import { instanceOf, loadSfc } from './support/loadSfc.mjs'

const STUBS = {
	'@nextcloud/router': { generateUrl: (url) => `/nc${url}` },
	'@nextcloud/auth': { getCurrentUser: () => ({ uid: 'coordinator' }), getRequestToken: () => 'tok' },
}

let calls

/**
 * Answer every read of the screen with the two submitted marks 7,4 and 7,0.
 *
 * @param {string} url The URL.
 * @param {object} init The request.
 * @return {Promise<object>} A Response stand-in.
 */
async function fakeFetch(url, init) {
	calls.push({ url, method: init?.method ?? 'GET' })
	let json = {}
	if (url.includes('/objects/learniq/Submission/')) {
		json = { object: { id: 's1', assignmentId: 'a1', lifecycle: 'submitted', markerIds: ['j.devries', 'a.bakker'] } }
	} else if (url.includes('/objects/learniq/Assignment/')) {
		json = { id: 'a1', markersPerSubmission: 2, finalGradeRule: 'average' }
	} else if (url.endsWith('/marks')) {
		json = {
			allowed: true,
			complete: true,
			ownMark: null,
			finalGradeRule: 'average',
			summary: { allocated: 2, submitted: 2, average: 7.2, highest: 7.4 },
			marks: [
				{ markerId: 'j.devries', lifecycle: 'submitted', proposedGrade: 7.4 },
				{ markerId: 'a.bakker', lifecycle: 'submitted', proposedGrade: 7.0 },
			],
		}
	}
	return { ok: true, status: 200, json: async () => json }
}

beforeEach(() => {
	calls = []
	globalThis.fetch = fakeFetch
})

afterEach(() => {
	delete globalThis.fetch
})

test('the average rule fills the final grade field with 7,2 and the screen writes nothing', async () => {
	const view = await loadSfc('src/views/MarkSubmissionView.vue', STUBS)
	const vm = instanceOf(view, { assignmentId: 'a1', id: 's1' })
	await vm.loadData('s1')
	assert.equal(vm.mode, 'final')
	assert.equal(vm.finalGradeRule, 'average')
	assert.equal(vm.finalGrade, 7.2)
	assert.ok(calls.length > 0)
	assert.deepEqual(calls.filter((c) => c.method !== 'GET'), [])
})

test('with the manual rule the field starts empty', async () => {
	const view = await loadSfc('src/views/MarkSubmissionView.vue', STUBS)
	const vm = instanceOf(view, { assignmentId: 'a1', id: 's1' })
	const plain = globalThis.fetch
	globalThis.fetch = async (url, init) => {
		const res = await plain(url, init)
		const json = await res.json()
		if (url.endsWith('/marks')) json.finalGradeRule = 'manual'
		if (url.includes('/Assignment/')) json.finalGradeRule = 'manual'
		return { ...res, json: async () => json }
	}
	await vm.loadData('s1')
	assert.equal(vm.mode, 'final')
	assert.equal(vm.finalGradeRule, 'manual')
	assert.equal(vm.finalGrade, null)
})
