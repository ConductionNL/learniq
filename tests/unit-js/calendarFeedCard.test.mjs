// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// The calendar feed card's props, tested on their own: one feed address for
// every role, the learner's own wording against everyone else's, and the
// labels both share.
//
// @spec openspec/changes/attendance-timetable-calendar-feed/specs/timetable-calendar-feed/spec.md#requirement-calendar-subscription-feed
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { calendarFeedCardProps } from '../../src/utils/calendarFeedCard.js'

test('every role reads, creates and revokes the same feed address and reads the address from url', () => {
	for (const role of ['learner', 'teacher', 'guardian', undefined]) {
		const props = calendarFeedCardProps(role)

		assert.equal(props.statusUrl, '/apps/learniq/api/timetable/feed')
		assert.equal(props.createUrl, props.statusUrl)
		assert.equal(props.revokeUrl, props.statusUrl)
		assert.equal(props.addressPath, 'url')
		assert.equal(props.extraLinks[0].path, 'webcalUrl')
	}
})

test('a learner is spoken to in the learner words', () => {
	const props = calendarFeedCardProps('learner')

	assert.equal(props.title, 'Subscribe in your calendar')
	assert.equal(props.extraLinks[0].label, 'Open in your calendar app')
	assert.match(props.texts.intro, /^Add this address to your calendar app/)
	assert.match(props.texts.exists, /reset it: the old address stops working\.$/)
})

test('anyone else is spoken to in the shared words, and an unknown role is anyone else', () => {
	for (const role of ['teacher', 'guardian', undefined]) {
		const props = calendarFeedCardProps(role)

		assert.equal(props.title, 'Subscribe in your own calendar')
		assert.equal(props.extraLinks[0].label, 'Open it in your calendar app')
		assert.match(props.texts.intro, /^Put this address in your calendar app/)
		assert.match(props.texts.exists, /make a new link: the old address then stops working\.$/)
	}
})

test('the labels are the same for every role', () => {
	const shared = {
		addressLabel: 'Calendar address',
		createLabel: 'Make an address',
		resetLabel: 'Reset link',
		revokeLabel: 'Remove address',
		copyLabel: 'Copy address',
	}

	for (const role of ['learner', 'teacher']) {
		const { texts } = calendarFeedCardProps(role)
		for (const [key, value] of Object.entries(shared)) {
			assert.equal(texts[key], value)
		}
	}
})
