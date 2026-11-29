// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A body section reads the detail page's object whether Vue handed it the
// context itself (an unwrapped injected ref) or the ref.

import assert from 'node:assert/strict'
import test from 'node:test'
import { sectionObject } from '../../src/utils/sectionContext.js'

const CREDENTIAL = { id: 'c-1', learnerUserId: 'sem' }

test('the unwrapped context gives its object', () => {
	assert.deepEqual(sectionObject({ objectId: 'c-1', object: CREDENTIAL }), CREDENTIAL)
})

test('a ref holding the context gives its object', () => {
	assert.deepEqual(sectionObject({ value: { objectId: 'c-1', object: CREDENTIAL } }), CREDENTIAL)
})

test('no context or no object yet gives null', () => {
	assert.equal(sectionObject(null), null)
	assert.equal(sectionObject(undefined), null)
	assert.equal(sectionObject({ objectId: 'c-1', object: null }), null)
	assert.equal(sectionObject({ value: null }), null)
})
