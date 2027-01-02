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
	roomUseReport,
	roomUseRequest,
	roomUseRows,
	sectionOf,
	weekdayHourShares,
	withOccupancy,
} from '../../src/utils/roomUseEngine.js'

test('the request names the template, the json format and the period, and asks for every section', () => {
	const body = roomUseRequest({ from: '2026-09-01', to: '2026-09-30' })
	assert.deepEqual(body, {
		templateId: 'room-use',
		format: 'json',
		dateRange: { from: '2026-09-01', to: '2026-09-30' },
		parameters: {},
	})
	assert.equal(
		roomUseRequest({ from: 'a', to: 'b' }, 'use-per-room').section,
		'use-per-room',
	)
})

test('the filters go in the parameters map, an empty one is left out', () => {
	const body = roomUseRequest({
		from: 'a',
		to: 'b',
		roomId: 'r1',
		cohortId: '',
		roomKind: 'lab',
		building: 'B1',
	})
	assert.deepEqual(body.parameters, {
		roomId: 'r1',
		roomKind: 'lab',
		building: 'B1',
	})
	assert.equal('roomId' in body, false)
})

test('a section is picked from the document by its key', () => {
	const document = {
		sections: [
			{ key: 'use-per-room', groups: [] },
			{ key: 'lessons-without-room', groups: [{ value: 2 }] },
		],
	}
	assert.equal(sectionOf(document, 'lessons-without-room').groups[0].value, 2)
	assert.equal(sectionOf(document, 'nope'), null)
	assert.equal(sectionOf(null, 'use-per-room'), null)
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
				'Average group size',
			],
			rows: [
				['r1', 4, 240, 4, 60, 22.5],
				['r2', 1, 45, 0.8, 45, null],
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
			averageGroupSize: 22.5,
		},
		{
			roomId: 'r2',
			lessons: 1,
			minutesInUse: 45,
			hoursInUse: 0.8,
			averageLessonMinutes: 45,
			averageGroupSize: 0,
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

test('the report keeps every filtered room, adds occupancy and divides the grid by the opening days', () => {
	const report = roomUseReport({
		rooms: [
			{
				id: 'r-gym',
				name: 'Gym',
				kind: 'gym',
				buildingCode: 'A',
				capacity: 30,
			},
			{
				id: 'r-lab',
				name: 'Lab',
				kind: 'lab',
				buildingCode: 'A',
				capacity: 20,
			},
			{
				id: 'r-b',
				name: 'Other',
				kind: 'gym',
				buildingCode: 'B',
				capacity: 10,
			},
		],
		filters: { building: 'A' },
		perRoom: { table: { rows: [['r-gym', 4, 480, 8, 120, 24]] } },
		weekdayHour: {
			table: {
				columns: ['sessionWeekday', '9', 'Total'],
				rows: [
					['0', 120, 120],
					['Total', 120, null],
				],
			},
		},
		withoutRoom: { groups: [{ key: 'Lessons without a room', value: 1 }] },
		openHours: {
			teachingDays: 4,
			openHoursPerRoom: 36,
			weekdays: [{ weekday: 0, opens: 480, closes: 1020, days: 2 }],
		},
	})
	assert.deepEqual(
		report.rooms.map((row) => [row.roomId, row.hoursInUse, row.occupancy]),
		[
			['r-gym', 8, Math.round((8 / 36) * 1000) / 1000],
			['r-lab', 0, 0],
		],
	)
	assert.equal(report.rooms[0].fill, 0.8)
	assert.equal(report.rooms[1].fill, null)
	assert.deepEqual(report.grid, [{ weekday: 0, hours: [{ hour: 9, share: 0.5 }] }])
	assert.deepEqual(report.unassigned, { count: 1, sessions: [] })
	assert.equal(report.teachingDays, 4)
	assert.equal(report.openHoursPerRoom, 36)
})

test('a weekday seen twice in the period is not clipped before it is divided by its days', () => {
	const grid = weekdayHourShares(
		{
			table: {
				columns: ['sessionWeekday', '9', 'Total'],
				rows: [['0', 180, 180]],
			},
		},
		{ rooms: 1, days: (weekday) => (weekday === 0 ? 2 : 1) },
	)
	assert.equal(grid[0].hours[0].share, 1)
	const half = weekdayHourShares(
		{
			table: {
				columns: ['sessionWeekday', '9', 'Total'],
				rows: [['0', 60, 60]],
			},
		},
		{ rooms: 1, days: () => 2 },
	)
	assert.equal(half[0].hours[0].share, 0.5)
})

test('a room object read as OpenRegister answers it is matched by its @self id', () => {
	const report = roomUseReport({
		rooms: [{ '@self': { id: 'r-x' }, name: 'X', capacity: 10 }],
		perRoom: { table: { rows: [['r-x', 1, 60, 1, 60, 5]] } },
		openHours: { openHoursPerRoom: 10 },
	})
	assert.equal(report.rooms[0].roomId, 'r-x')
	assert.equal(report.rooms[0].hoursInUse, 1)
	assert.equal(report.rooms[0].fill, 0.5)
})
