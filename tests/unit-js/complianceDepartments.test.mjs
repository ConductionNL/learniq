// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The Compliance dashboard's two widgets share one GET of the department
// roll-up per burst, and a later load asks again. Run by `npm run test:js-unit`.
//
// @spec openspec/parity/capabilities.json#comp-roll-up-by-department

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { fetchComplianceDepartments } from '../../src/utils/complianceDepartments.js'

const ROWS = [{ department: 'Zorg/Wijk', compliant: 3, total: 4 }]

function counter(answer) {
	let calls = 0
	const get = () => {
		calls++
		return typeof answer === 'function' ? answer() : Promise.resolve(answer)
	}
	return { get, calls: () => calls }
}

test('two widgets loading in the same tick send one request', async () => {
	const { get, calls } = counter({ data: { departments: ROWS } })
	const [a, b] = await Promise.all([
		fetchComplianceDepartments(get),
		fetchComplianceDepartments(get),
	])
	assert.equal(calls(), 1)
	assert.deepEqual(a, ROWS)
	assert.deepEqual(b, ROWS)
	assert.notEqual(a, b, 'each caller gets its own array')
})

test('a load after the first has settled asks the server again', async () => {
	const { get, calls } = counter({ data: { departments: ROWS } })
	await fetchComplianceDepartments(get)
	await fetchComplianceDepartments(get)
	assert.equal(calls(), 2)
})

test('an answer without departments is an empty list', async () => {
	const { get } = counter({ data: {} })
	assert.deepEqual(await fetchComplianceDepartments(get), [])
})

test('a failure reaches every waiting caller and is not remembered', async () => {
	let fail = true
	const { get, calls } = counter(() =>
		fail
			? Promise.reject(new Error('500'))
			: Promise.resolve({ data: { departments: ROWS } }),
	)
	const results = await Promise.allSettled([
		fetchComplianceDepartments(get),
		fetchComplianceDepartments(get),
	])
	assert.deepEqual(
		results.map((r) => r.status),
		['rejected', 'rejected'],
	)
	assert.equal(calls(), 1)
	fail = false
	assert.deepEqual(await fetchComplianceDepartments(get), ROWS)
	assert.equal(calls(), 2)
})
