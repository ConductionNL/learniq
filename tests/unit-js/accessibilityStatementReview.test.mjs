// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// accessibility-conformance: the statement declares an annual review
// calculation and a notification on its change, and the statement and
// limitation objects are writable by the compliance officers only while any
// authenticated user may report a barrier. The declared expression is
// evaluated here for a stale and a fresh statement.
//
// @spec openspec/specs/accessibility-conformance/spec.md#scenario-a-stale-statement-fires-the-review-due-reminder
// @spec openspec/specs/accessibility-conformance/spec.md#scenario-domain-objects-persist-with-the-correct-lifecycles-and-rbac
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const REGISTER = JSON.parse(
	readFileSync(new URL('../../lib/Settings/learniq_register.json', import.meta.url), 'utf8'),
)
const SCHEMAS = REGISTER.components.schemas
const DAY = 24 * 60 * 60 * 1000

// Evaluates the small JSON-logic subset the review calculation uses.
function evaluate(node, object, now) {
	if (node === null || typeof node !== 'object') return node
	if (node.prop !== undefined) return object[node.prop] ?? null
	if (node.and) return node.and.every((part) => evaluate(part, object, now))
	if (node.ne) return evaluate(node.ne[0], object, now) !== evaluate(node.ne[1], object, now)
	if (node.gt) return evaluate(node.gt[0], object, now) > evaluate(node.gt[1], object, now)
	if (node.dateDiff) {
		assert.equal(node.dateDiff.unit, 'days')
		assert.equal(node.dateDiff.to, 'now')
		const from = new Date(evaluate(node.dateDiff.from, object, now)).getTime()
		return Math.floor((now - from) / DAY)
	}
	throw new Error(`unsupported operator ${Object.keys(node)[0]}`)
}

const NOW = Date.parse('2026-12-31T12:00:00Z')
const overdue = (lastReviewedAt) =>
	evaluate(SCHEMAS.AccessibilityStatement['x-openregister-calculations'].reviewOverdue.expression, { lastReviewedAt }, NOW)

test('a statement last reviewed more than a year ago is review-overdue', () => {
	assert.equal(overdue('2025-12-01T00:00:00Z'), true)
})

test('a statement reviewed within the year, or never reviewed, is not overdue', () => {
	assert.equal(overdue('2026-06-01T00:00:00Z'), false)
	assert.equal(overdue(null), false)
})

test('the overdue calculation notifies the compliance officers when it turns true', () => {
	const rule = SCHEMAS.AccessibilityStatement['x-openregister-notifications'].reviewOverdue
	assert.equal(rule.trigger.type, 'calculatedChange')
	assert.equal(rule.trigger.field, 'reviewOverdue')
	assert.deepEqual(rule.trigger.condition, { eq: true })
	assert.deepEqual(rule.trigger.previously, { eq: false })
	assert.ok(rule.channels.includes('nc-notification'))
	assert.deepEqual(rule.recipients, [{ kind: 'groups', groups: ['compliance-officers'] }])
})

test('only the compliance officers create or update statements and limitations', () => {
	for (const name of ['AccessibilityStatement', 'AccessibilityLimitation']) {
		const { create, update } = SCHEMAS[name].authorization
		assert.deepEqual(create, ['compliance-officers'], `${name} create`)
		assert.deepEqual(update, ['compliance-officers'], `${name} update`)
	}
})

test('barrier reports carry no create restriction', () => {
	assert.equal(SCHEMAS.AccessibilityFeedback.authorization, undefined)
})
