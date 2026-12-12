// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// timetabling-standby-slots: the candidate options in the server's order with
// their reasons. The planning grid is nextcloud-vue's slot-grid widget.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { candidateOptions } from '../../src/utils/standby.js'

test('the options keep the order and name the reason', () => {
	const t = (text, vars = {}) => text.replace(/\{(\w+)\}/g, (_, k) => vars[k])
	const options = candidateOptions(
		[
			{
				userId: 'eva',
				displayName: 'Eva',
				group: 'standby',
				slot: { startsAt: '10:15', endsAt: '11:05' },
			},
			{ userId: 'free1', displayName: 'Free', group: 'free' },
			{ userId: 'busy', displayName: 'Busy', group: 'busy' },
		],
		t,
	)
	assert.deepEqual(
		options.map((o) => o.value),
		['eva', 'free1', 'busy'],
	)
	assert.equal(options[0].label, 'Eva (On standby 10:15 to 11:05)')
	assert.equal(options[2].label, 'Busy (On standby, but has a lesson then)')
})
