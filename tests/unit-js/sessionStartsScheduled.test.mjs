// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A lesson a planner creates starts `scheduled` and carries its group, start,
// end and a room: the Session schema's lifecycle begins in `scheduled` and a
// row without a group or times is refused.
//
// @spec openspec/specs/school-structure/spec.md#requirement-a-lesson-is-scheduled-with-a-time-a-room-and-a-teacher

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const ROOT = fileURLToPath(new URL('../..', import.meta.url))
const register = JSON.parse(readFileSync(`${ROOT}lib/Settings/learniq_register.json`, 'utf8'))
const session = register.components.schemas.Session

test('a new lesson starts scheduled', () => {
	assert.equal(session['x-openregister-lifecycle'].initial, 'scheduled')
	assert.equal(session['x-openregister-lifecycle'].property, 'lifecycle')
})

test('a lesson needs its group and its start and end time, and can carry a room', () => {
	for (const field of ['cohortId', 'startsAt', 'endsAt']) {
		assert.ok(session.required.includes(field), `${field} is required`)
	}
	assert.equal(session.properties.roomId.type, 'string')
})
