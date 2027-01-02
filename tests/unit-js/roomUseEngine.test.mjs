// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The room use report is read from OpenRegister's report engine: the request
// names the template and the period, and the rows come back per room.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	lessonsWithoutRoom,
	roomUseRequest,
	roomUseRows,
	weekdayHourShares,
	withOccupancy,
} from '../../src/utils/roomUseEngine.js'

test('the request names the template, the json format and the period', () => {
	const body = roomUseRequest({ from: '2026-09-01', to: '2026-09-30' })
	assert.deepEqual(body, {
		templateId: 'room-use',
		format: 'json',
		section: 'use-per-room',
		dateRange: { from: '2026-09-01', to: '2026-09-30' },
	})
})

test('a room and a cohort narrow the request, an empty one does not', () => {
	const body = roomUseRequest({ from: 'a', to: 'b', roomId: 'r1', cohortId: '' })
	assert.equal(body.roomId, 'r1')
	assert.equal('cohortId' in body, false)
})

test('the rows of the section become one object per room', () => {
	const rows = roomUseRows({
		table: {
			columns: [
				'roomId',
				'Lessons',
				'Minutes in use',
				'Hours in use',
				'Average lesson (minutes)',
			],
			rows: [
				['r1', 4, 240, 4, 60],
				['r2', 1, 45, 0.8, 45],
			],
		},
	})
	assert.deepEqual(rows, [
		{
			roomId: 'r1',
			lessons: 4,
			minutesInUse: 240,
			hoursInUse: 4,
			averageLessonMinutes: 60,
		},
		{
			roomId: 'r2',
			lessons: 1,
			minutesInUse: 45,
			hoursInUse: 0.8,
			averageLessonMinutes: 45,
		},
	])
})

test('a missing value reads as zero and a section without a table as no rows', () => {
	assert.equal(roomUseRows({ table: { rows: [['r1', null]] } })[0].lessons, 0)
	assert.deepEqual(roomUseRows({}), [])
	assert.deepEqual(roomUseRows(null), [])
})

test('the count of lessons without a room is read from the total section', () => {
	assert.equal(
		lessonsWithoutRoom({
			groups: [{ key: 'Lessons without a room', value: 3 }],
		}),
		3,
	)
	assert.equal(
		lessonsWithoutRoom({
			table: {
				columns: ['Label', 'Count'],
				rows: [['Lessons without a room', '2']],
			},
		}),
		2,
	)
	assert.equal(lessonsWithoutRoom({}), 0)
})

test('the weekday by hour pivot becomes shares, without the totals row', () => {
	const grid = weekdayHourShares(
		{
			table: {
				columns: ['sessionWeekday', '9', '13', 'Total'],
				rows: [
					['0', 90, null, 90],
					['1', null, 60, 60],
					['Total', 90, 60, null],
				],
			},
		},
		{ rooms: 2 },
	)
	assert.deepEqual(grid, [
		{
			weekday: 0,
			hours: [
				{ hour: 9, share: 0.75 },
				{ hour: 13, share: 0 },
			],
		},
		{
			weekday: 1,
			hours: [
				{ hour: 9, share: 0 },
				{ hour: 13, share: 0.5 },
			],
		},
	])
})

test('a share never passes 1 and no rooms gives 0', () => {
	const section = {
		table: {
			columns: ['sessionWeekday', '9', 'Total'],
			rows: [['0', 500, 500]],
		},
	}
	assert.equal(weekdayHourShares(section, { rooms: 1 })[0].hours[0].share, 1)
	assert.equal(weekdayHourShares(section, { rooms: 0 })[0].hours[0].share, 0)
	assert.deepEqual(weekdayHourShares({}, { rooms: 2 }), [])
})

test('a room kind and a building are passed as the template parameters of the same name', () => {
	const body = roomUseRequest({
		from: 'a',
		to: 'b',
		roomKind: 'lab',
		building: 'B1',
	})
	assert.equal(body.roomKind, 'lab')
	assert.equal(body.building, 'B1')
	assert.equal('roomId' in body, false)
})

test('occupancy is minutes in use over the open minutes, most used first', () => {
	const rows = withOccupancy(
		[
			{ roomId: 'r-lab', minutesInUse: 120 },
			{ roomId: 'r-gym', minutesInUse: 480 },
		],
		36,
	)
	assert.deepEqual(
		rows.map((row) => [row.roomId, row.occupancy]),
		[
			['r-gym', Math.round((8 / 36) * 1000) / 1000],
			['r-lab', Math.round((2 / 36) * 1000) / 1000],
		],
	)
})

test('a period without open hours has no occupancy', () => {
	assert.equal(
		withOccupancy([{ roomId: 'r', minutesInUse: 60 }], 0)[0].occupancy,
		null,
	)
})
