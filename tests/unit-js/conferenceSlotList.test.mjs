// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The teacher's list of conference slots shows five columns, in this order:
// time, teacher, status, start and location. It carries no tenant id, uuid
// or user id column.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
// @spec openspec/specs/parent-conferences/spec.md#scenario-a-teacher-reads-the-list-of-conference-slots

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const PAGES = JSON.parse(readFileSync(new URL('../../src/manifest.d/guardian-meetings.json', import.meta.url), 'utf8')).pages
const columns = PAGES.find((p) => p.id === 'ConferenceSlots').config.columns

test('the slot list shows time, teacher, status, start and location in that order', () => {
	assert.deepEqual(
		columns.map((c) => [c.key, c.label]),
		[
			['slotLabel', 'Time'],
			['teacherName', 'Teacher'],
			['lifecycle', 'Status'],
			['startsAt', 'Starts'],
			['location', 'Location'],
		],
	)
})

test('the slot list shows no tenant id, uuid or user id', () => {
	const keys = columns.map((c) => c.key)
	for (const code of ['tenant_id', 'id', 'uuid', 'userId', 'teacherId', 'learnerId']) {
		assert.equal(keys.includes(code), false, `the slot list shows ${code}`)
	}
})
