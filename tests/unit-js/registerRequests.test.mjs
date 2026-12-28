// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The register request helpers the assessment and portfolio screens share,
// tested on their own: the read and write headers, reading one object or the
// first row, sending JSON and failing with the caller's words, the rubric
// scores and points a learner picked, and restoring them. Only `fetch` is a
// stand-in.
//
// @spec openspec/specs/assignments/spec.md#scenario-a-reviewer-completes-an-assigned-peerreview
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { afterEach, test } from 'node:test'
import {
	SUBMIT_TRANSITION,
	createdObject,
	readFirstRow,
	readObject,
	readRequiredObject,
	restoreLevels,
	rubricComplete,
	rubricPoints,
	rubricScoresOf,
	sendJson,
	sendJsonOrThrow,
	writeHeaders,
} from '../../src/utils/registerRequests.js'

const realFetch = globalThis.fetch
const answering = (status, body) => {
	const seen = []
	globalThis.fetch = async (url, options) => {
		seen.push({ url, options })
		return { ok: status >= 200 && status < 300, status, json: async () => body }
	}
	return seen
}

afterEach(() => {
	globalThis.fetch = realFetch
})

test('a write adds the JSON content type to the read headers', () => {
	assert.deepEqual(writeHeaders(), {
		'OCS-APIREQUEST': 'true',
		Accept: 'application/json',
		'Content-Type': 'application/json',
	})
})

test('readObject unwraps the object, keeps a bare body, and reports a refusal without throwing', async () => {
	const seen = answering(200, { object: { id: 'o1' } })
	assert.deepEqual(await readObject('/o/1'), { ok: true, status: 200, object: { id: 'o1' } })
	assert.deepEqual(seen[0].options.headers, { 'OCS-APIREQUEST': 'true', Accept: 'application/json' })

	answering(200, { id: 'o2' })
	assert.deepEqual((await readObject('/o/2')).object, { id: 'o2' })

	answering(404, {})
	assert.deepEqual(await readObject('/o/3'), { ok: false, status: 404, object: undefined })
})

test('sendJson sends the method, the write headers and the body as JSON', async () => {
	const seen = answering(200, {})

	await sendJson('/o', { method: 'PUT', body: { a: 1 } })

	assert.equal(seen[0].url, '/o')
	assert.equal(seen[0].options.method, 'PUT')
	assert.deepEqual(seen[0].options.headers, writeHeaders())
	assert.equal(seen[0].options.body, '{"a":1}')
})

test('sendJsonOrThrow throws with the failure words and the status, and answers the response otherwise', async () => {
	answering(409, {})
	await assert.rejects(
		sendJsonOrThrow('/o', { method: 'POST', body: {}, failure: 'Create failed' }),
		{ message: 'Create failed: 409' },
	)

	answering(200, { ok: true })
	const resp = await sendJsonOrThrow('/o', { method: 'POST', body: {}, failure: 'Create failed' })
	assert.equal(resp.status, 200)
})

test('the submit transition is a frozen POST of the submit action', () => {
	assert.deepEqual(SUBMIT_TRANSITION, {
		method: 'POST',
		body: { action: 'submit' },
		failure: 'Submit transition failed',
	})
	assert.equal(Object.isFrozen(SUBMIT_TRANSITION), true)
	assert.equal(Object.isFrozen(SUBMIT_TRANSITION.body), true)
})

test('readRequiredObject throws when the read is refused, else answers the object or an empty one', async () => {
	answering(500, {})
	await assert.rejects(readRequiredObject('/o', 'Load failed'), { message: 'Load failed: 500' })

	answering(200, { object: { id: 'o1' } })
	assert.deepEqual(await readRequiredObject('/o', 'Load failed'), { id: 'o1' })
})

test('createdObject posts the body and answers the created object, unwrapped or bare', async () => {
	const seen = answering(201, { object: { id: 'new' } })
	assert.deepEqual(await createdObject('/o', { body: { t: 1 }, failure: 'Create failed' }), { id: 'new' })
	assert.equal(seen[0].options.method, 'POST')
	assert.equal(seen[0].options.body, '{"t":1}')

	answering(201, { id: 'bare' })
	assert.deepEqual(await createdObject('/o', { body: {}, failure: 'Create failed' }), { id: 'bare' })

	answering(500, {})
	await assert.rejects(createdObject('/o', { body: {}, failure: 'Create failed' }), { message: 'Create failed: 500' })
})

test('readFirstRow answers the first row, null for an empty list and not-ok for a refusal', async () => {
	answering(200, { results: [{ id: 'a' }, { id: 'b' }] })
	assert.deepEqual(await readFirstRow('/l'), { ok: true, row: { id: 'a' } })

	answering(200, { objects: [{ id: 'c' }] })
	assert.deepEqual((await readFirstRow('/l')).row, { id: 'c' })

	answering(200, [{ id: 'd' }])
	assert.deepEqual((await readFirstRow('/l')).row, { id: 'd' })

	answering(200, { results: [] })
	assert.deepEqual(await readFirstRow('/l'), { ok: true, row: null })

	answering(403, {})
	assert.deepEqual(await readFirstRow('/l'), { ok: false, row: undefined })
})

test('rubric scores list each criterion with its level and points, and the points add up', () => {
	const picked = { c1: { levelId: 'l2', points: 3 }, c2: { levelId: 'l1', points: 1 }, c3: { levelId: 'l0' } }

	assert.deepEqual(rubricScoresOf(picked), [
		{ criterionId: 'c1', levelId: 'l2', points: 3 },
		{ criterionId: 'c2', levelId: 'l1', points: 1 },
		{ criterionId: 'c3', levelId: 'l0', points: undefined },
	])
	assert.equal(rubricPoints(picked), 4)
	assert.equal(rubricPoints({}), 0)
})

test('a rubric is complete when every criterion has a level, and always when there is no rubric', () => {
	const rubric = { criteria: [{ criterionId: 'c1' }, { criterionId: 'c2' }] }

	assert.equal(rubricComplete(rubric, { c1: { levelId: 'l1' }, c2: { levelId: 'l2' } }), true)
	assert.equal(rubricComplete(rubric, { c1: { levelId: 'l1' } }), false)
	assert.equal(rubricComplete(rubric, { c1: { levelId: 'l1' }, c2: null }), false)
	assert.equal(rubricComplete(null, {}), true)
	assert.equal(rubricComplete({}, {}), true)
	assert.equal(rubricComplete({ criteria: [] }, {}), true)
})

test('restoreLevels writes each stored score back as the level and points picked', () => {
	const picked = { c9: { levelId: 'keep', points: 7 } }

	restoreLevels(picked, [
		{ criterionId: 'c1', levelId: 'l2', points: 3 },
		{ criterionId: 'c2', levelId: 'l1', points: 1 },
	])

	assert.deepEqual(picked, {
		c9: { levelId: 'keep', points: 7 },
		c1: { levelId: 'l2', points: 3 },
		c2: { levelId: 'l1', points: 1 },
	})
})
