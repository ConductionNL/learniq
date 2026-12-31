// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Two timetabling facts that are register and manifest configuration: a new
// conflict reaches the coordinators and carries what the queue shows, and a
// room booked on a lesson lists that lesson on the room's own page.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
// @spec openspec/specs/timetabling/spec.md#requirement-detected-conflicts-are-queued-for-coordinator-review
// @spec openspec/specs/timetabling/spec.md#requirement-a-planner-books-a-room-or-lab-for-a-session-and-an-overfull-booking-is-flagged

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

function readJson(rel) {
	return JSON.parse(readFileSync(new URL(rel, import.meta.url), 'utf8'))
}
const SCHEMAS = readJson('../../lib/Settings/learniq_register.json').components.schemas
const LEARNING = readJson('../../src/manifest.d/learning.json')

test('a newly detected conflict is open, carries its kind, lessons and severity, and notifies the coordinators', () => {
	const conflict = SCHEMAS.TimetableConflict
	assert.equal(conflict['x-openregister-lifecycle'].initial, 'open')
	for (const field of ['kind', 'sessionIds', 'severity']) {
		assert.ok(conflict.properties[field], `TimetableConflict declares ${field}`)
	}
	assert.ok(conflict.properties.kind.enum.includes('room-double-booking'))

	const notice = conflict['x-openregister-notifications'].conflictDetected
	assert.equal(notice.enabled, true)
	assert.deepEqual(notice.trigger, { type: 'created' })
	assert.deepEqual(notice.recipients, [{ kind: 'groups', groups: ['coordinators'] }])
	assert.match(notice.subject.nl, /\{\{kind\}\}/)
	assert.match(notice.subject.en, /\{\{kind\}\}/)
})

// @spec openspec/specs/timetabling/spec.md#scenario-a-planner-books-the-chemistry-lab
test('a lesson booked in the lab carries the room, and the lab\'s page lists it under booked sessions', () => {
	const roomId = SCHEMAS.Session.properties.roomId
	assert.equal(roomId.$ref, 'Room')
	assert.equal(roomId.format, 'uuid')
	assert.ok(SCHEMAS.Room.properties.kind.enum.includes('lab'))
	assert.equal(SCHEMAS.Room.properties.capacity?.type, 'integer')

	const room = LEARNING.pages.find((p) => p.id === 'RoomDetail')
	const booked = room.config.widgets.find((w) => w.id === 'room-sessions')
	assert.equal(booked.type, 'object-list')
	assert.equal(booked.content.schema, 'Session')
	assert.deepEqual(booked.content.filter, { roomId: '@objectId' })
	assert.equal(booked.title, 'Booked sessions')
})
