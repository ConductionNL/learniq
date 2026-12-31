// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The listing helpers the review screens share, tested on their own: the
// OCS read, the list a response carries, the refusal words, an empty list
// for a refused read, and the loading and error marks of a screen while it
// loads. Only `fetch` is a stand-in.
//
// @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { afterEach, test } from 'node:test'
import {
	assertOk,
	listOf,
	listOrEmpty,
	readAll,
	readJson,
	runLoad,
} from '../../src/utils/objectListing.js'

const realFetch = globalThis.fetch

afterEach(() => {
	globalThis.fetch = realFetch
})

test('readJson asks for JSON as an OCS request, with a headers object of its own each time', async () => {
	const seen = []
	globalThis.fetch = async (url, options) => {
		seen.push({ url, options })
		return { ok: true }
	}

	await readJson('/a')
	await readJson('/b')

	assert.deepEqual(seen[0].options.headers, { 'OCS-APIREQUEST': 'true', Accept: 'application/json' })
	assert.notEqual(seen[0].options.headers, seen[1].options.headers)
})

test('readAll reads every url and answers the responses in order', async () => {
	globalThis.fetch = async (url) => ({ ok: true, url })

	const responses = await readAll(['/a', '/b', '/c'])

	assert.deepEqual(responses.map((r) => r.url), ['/a', '/b', '/c'])
})

test('listOf takes results, else objects, else the body itself', () => {
	assert.deepEqual(listOf({ results: [1], objects: [2] }), [1])
	assert.deepEqual(listOf({ objects: [2] }), [2])
	assert.deepEqual(listOf([3]), [3])
	assert.deepEqual(listOf({ unrelated: true }), { unrelated: true })
})

test('assertOk throws the failure words with the status and lets a good response pass', () => {
	assert.throws(() => assertOk({ ok: false, status: 503 }, 'Load failed'), { message: 'Load failed: 503' })
	assert.doesNotThrow(() => assertOk({ ok: true, status: 200 }, 'Load failed'))
})

test('listOrEmpty reads the list of a good response and answers an empty one, unread, for a refused response', async () => {
	assert.deepEqual(await listOrEmpty({ ok: true, json: async () => ({ results: [{ id: 'a' }] }) }), [{ id: 'a' }])

	let read = false
	const refused = await listOrEmpty({
		ok: false,
		json: async () => {
			read = true
			return { results: [{ id: 'a' }] }
		},
	})

	assert.equal(read, false)
	assert.equal(Object.keys(refused).length, 0)
})

test('runLoad marks the screen loading while it reads, clears the error and stops loading when done', async () => {
	const vm = { loading: false, error: 'old' }
	let during
	await runLoad(vm, {
		read: async () => {
			during = { loading: vm.loading, error: vm.error }
		},
		fail: () => assert.fail('nothing failed'),
	})

	assert.deepEqual(during, { loading: true, error: null })
	assert.equal(vm.loading, false)
})

test('runLoad hands a failed read to fail and still stops loading', async () => {
	const vm = { loading: false, error: null }
	const failure = new Error('boom')
	let handed

	await runLoad(vm, {
		read: async () => {
			throw failure
		},
		fail: (err) => {
			handed = err
		},
	})

	assert.equal(handed, failure)
	assert.equal(vm.loading, false)
})
