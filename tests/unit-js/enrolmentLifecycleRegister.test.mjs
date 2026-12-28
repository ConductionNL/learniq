// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// enrolment: a team lead creates an Enrolment for a learner and a course and it
// waits in pending; a manager sees and decides their report's pending self
// sign-up; a withdrawn sign-up is reachable from pending and active. The
// register declares the lifecycle and who may create, read and update. This pins
// the register half only; the notification and the catalogue button are not covered.
//
// @spec openspec/specs/enrolment/spec.md#scenario-a-team-lead-enrols-one-employee
// @spec openspec/specs/enrolment/spec.md#scenario-a-manager-approves-a-request
// @spec openspec/specs/enrolment/spec.md#scenario-a-learner-changes-their-mind
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const enrolment = JSON.parse(
	readFileSync(new URL('../../lib/Settings/learniq_register.json', import.meta.url), 'utf8'),
).components.schemas.Enrolment
const lifecycle = enrolment['x-openregister-lifecycle']
const object = (rules) => rules.filter((rule) => typeof rule === 'object')

test('a team lead can create an enrolment for a learner and a course, and it starts pending', () => {
	assert.ok(enrolment.authorization.create.includes('team-leads'))
	assert.equal(lifecycle.initial, 'pending')
	for (const key of ['learnerId', 'courseId']) {
		assert.ok(enrolment.properties[key], `${key} names who and what`)
		assert.ok(enrolment.required.includes(key), `${key} is required`)
	}
})

test('a manager reads and decides a pending self sign-up of their report', () => {
	const read = object(enrolment.authorization.read).find((r) => r.match.managerId)
	assert.deepEqual(read.match, { managerId: '$userId' })
	const update = object(enrolment.authorization.update)[0]
	assert.deepEqual(update.match, { managerId: '$userId', source: 'self', lifecycle: 'pending' })
	const { approve } = lifecycle.transitions
	assert.equal(approve.from, 'pending')
	assert.equal(approve.to, 'active')
	assert.equal(lifecycle.transitions.decline.inputs[0].field, 'declineReason')
	assert.equal(lifecycle.transitions.decline.inputs[0].required, true)
})

test('a sign-up is withdrawn from pending or active, with an optional reason', () => {
	const { withdraw } = lifecycle.transitions
	assert.deepEqual(withdraw.from, ['pending', 'active'])
	assert.equal(withdraw.to, 'withdrawn')
	assert.deepEqual(withdraw.inputs, [{ field: 'withdrawReason', required: false }])
	assert.ok(enrolment.properties.withdrawReason)
})
