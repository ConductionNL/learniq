// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A refused list read answers an empty list, never an empty object, so the
// course quality report's `courses`, `campaigns`, `scores` and `responses`
// stay arrays whatever the register answers.
//
// @spec openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { listOrEmpty } from '../../src/utils/objectListing.js'

test('a refused read answers an empty array and is not parsed', async () => {
	let parsed = false
	const answer = await listOrEmpty({
		ok: false,
		json: async () => {
			parsed = true
			return { results: [{ id: 'a' }] }
		},
	})

	assert.deepEqual(answer, [])
	assert.equal(Array.isArray(answer), true)
	assert.equal(parsed, false)
})

test('a good read still answers its list, whichever shape carries it', async () => {
	const answered = (body) => listOrEmpty({ ok: true, json: async () => body })

	assert.deepEqual(await answered({ results: [{ id: 'a' }] }), [{ id: 'a' }])
	assert.deepEqual(await answered({ objects: [{ id: 'b' }] }), [{ id: 'b' }])
	assert.deepEqual(await answered([{ id: 'c' }]), [{ id: 'c' }])
})
