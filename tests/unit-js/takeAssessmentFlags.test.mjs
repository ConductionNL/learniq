// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// assessment, native test mode: leaving fullscreen appends a `fullscreen-exit`
// flag (only when the assessment locks the browser down), and a second tab on
// the same device appends a `concurrent-session-detected` flag with severity
// high to the attempt's ProctoringSession. The flag path writes to the
// ProctoringSession only, never to the AssessmentResult.
//
// @spec openspec/specs/assessment/spec.md#scenario-a-fullscreen-exit-is-logged-as-a-reviewable-flag
// @spec openspec/specs/assessment/spec.md#scenario-a-second-tab-on-the-same-device-is-blocked-and-logged
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { afterEach, beforeEach, test } from 'node:test'
import { loadSfcScript } from './sfcScript.mjs'

const stubs = {
	'@conduction/nextcloud-vue': {},
	'@nextcloud/auth': { getCurrentUser: () => ({ uid: 'pupil-1' }) },
	'@nextcloud/router': { generateUrl: (path) => `/index.php${path}` },
}
const component = await loadSfcScript('src/views/TakeAssessmentView.vue', stubs)
const realDocument = globalThis.document
const realWindow = globalThis.window
const realFetch = globalThis.fetch

let listeners
let flags
let fetched

/**
 * A stand-in `this` with the real methods, except appendFlag, which records.
 *
 * @param {object} state the data fields the test sets
 * @return {object}
 */
function view(state = {}) {
	const ctx = { t: (app, text) => text, ...state }
	for (const [name, fn] of Object.entries(component.methods)) {
		if (!(name in ctx)) {
			ctx[name] = fn.bind(ctx)
		}
	}
	ctx.appendFlag = async (kind, severity) => {
		flags.push([kind, severity])
	}
	return ctx
}

beforeEach(() => {
	listeners = {}
	flags = []
	fetched = []
	globalThis.document = {
		hidden: false,
		fullscreenElement: {},
		addEventListener: (name, fn) => {
			listeners[name] = fn
		},
		removeEventListener: () => {},
		documentElement: { requestFullscreen: () => Promise.resolve() },
	}
	globalThis.window = {
		addEventListener: () => {},
		removeEventListener: () => {},
		history: { pushState: () => {} },
		location: { href: 'http://localhost/' },
	}
})

afterEach(() => {
	globalThis.document = realDocument
	globalThis.window = realWindow
	globalThis.fetch = realFetch
})

test('leaving fullscreen appends a pending-review fullscreen-exit flag', () => {
	const ctx = view({ assessment: { proctoring: { nativeTestMode: true, lockdownBrowser: true } } })
	ctx.attachNativeHardening()
	assert.equal(typeof listeners.fullscreenchange, 'function')

	listeners.fullscreenchange()
	assert.deepEqual(flags, [], 'still in fullscreen: no flag')

	globalThis.document.fullscreenElement = null
	listeners.fullscreenchange()
	assert.deepEqual(flags, [['fullscreen-exit', 'medium']])
})

test('no fullscreen listener is attached without lockdownBrowser', () => {
	view({ assessment: { proctoring: { nativeTestMode: true, lockdownBrowser: false } } }).attachNativeHardening()
	assert.equal(listeners.fullscreenchange, undefined)
})

test('the flag path never writes to the assessment result', () => {
	const ctx = view({ assessment: { proctoring: { nativeTestMode: true, lockdownBrowser: true } } })
	globalThis.fetch = async (url) => {
		fetched.push(url)
		return { ok: true, json: async () => ({}) }
	}
	ctx.attachNativeHardening()
	globalThis.document.fullscreenElement = null
	listeners.fullscreenchange()
	assert.deepEqual(fetched, [], 'the handler only calls appendFlag, which patches the session')
})

test('a blocked second tab flags the attempt\'s session as concurrent, severity high', async () => {
	globalThis.fetch = async (url) => {
		fetched.push(url)
		return {
			ok: true,
			json: async () => ({
				results: [
					{ id: 'p-0', assessmentResultId: 'other' },
					{ id: 'p-1', assessmentResultId: 'r-1' },
				],
			}),
		}
	}
	const ctx = view()
	await ctx.flagConcurrentSessionForBlockedTab('r-1')
	assert.equal(ctx.proctoringSession.id, 'p-1')
	assert.deepEqual(flags, [['concurrent-session-detected', 'high']])
	assert.match(fetched[0], /objects\/learniq\/proctoring-session/)
})

test('a blocked second tab with no session of its attempt appends nothing', async () => {
	globalThis.fetch = async () => ({ ok: true, json: async () => ({ results: [] }) })
	await view().flagConcurrentSessionForBlockedTab('r-1')
	assert.deepEqual(flags, [])
})
