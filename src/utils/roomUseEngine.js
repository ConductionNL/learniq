// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Reading the room use report from OpenRegister's report engine: the request
 * that renders the `room-use` template for a period, and the rows of its
 * `use-per-room` section read back as plain objects.
 */

/** The slug of the template learniq ships (lib/Settings/register.d/31-room-use-template.json). */
export const ROOM_USE_TEMPLATE = 'room-use'

/** The template's columns after the room, in the order its metrics are declared. */
const METRIC_KEYS = ['lessons', 'minutesInUse', 'hoursInUse', 'averageLessonMinutes']

/**
 * The body of the engine request for one period and, optionally, one room, cohort, room kind or building.
 *
 * @param {{from: string, to: string, roomId?: string, cohortId?: string, roomKind?: string, building?: string}} query The period and filters.
 * @param {string} [section] The section to read; defaults to `use-per-room`.
 * @return {object} The JSON body for POST /api/reports/generate.
 * @spec openspec/changes/room-use-engine-template/specs/room-use-report/spec.md
 */
export function roomUseRequest(query, section = 'use-per-room') {
	const body = {
		templateId: ROOM_USE_TEMPLATE,
		format: 'json',
		section,
		dateRange: { from: query.from, to: query.to },
	}
	if (query.roomId) {
		body.roomId = query.roomId
	}
	for (const name of ['cohortId', 'roomKind', 'building']) {
		if (query[name]) {
			body[name] = query[name]
		}
	}
	return body
}

/**
 * The rows of the `use-per-room` section as objects, by room.
 *
 * @param {object} section The section block the engine answered with.
 * @return {Array<{roomId: string, lessons: number, minutesInUse: number, hoursInUse: number, averageLessonMinutes: number}>} One row per room, in the engine's order.
 * @spec openspec/changes/room-use-engine-template/specs/room-use-report/spec.md
 */
export function roomUseRows(section) {
	const rows = section?.table?.rows
	if (!Array.isArray(rows)) {
		return []
	}
	return rows.map((cells) => {
		const row = { roomId: String(cells[0] ?? '') }
		METRIC_KEYS.forEach((key, index) => {
			const value = Number(cells[index + 1])
			row[key] = Number.isFinite(value) ? value : 0
		})
		return row
	})
}

/** The label the engine gives the column-totals row of a pivot section. */
const PIVOT_TOTAL = 'Total'

/**
 * The count of the `lessons-without-room` section.
 *
 * A `total` section answers one group, `{key: <title>, value}`; a table with
 * one row of label and value is read the same way.
 *
 * @param {object} section The section block the engine answered with.
 * @return {number} The number of lessons without a room, 0 when the engine gave none.
 * @spec openspec/changes/room-use-engine-template/specs/room-use-report/spec.md
 */
export function lessonsWithoutRoom(section) {
	const group = Array.isArray(section?.groups) ? section.groups[0] : null
	const cell = group ? group.value : section?.table?.rows?.[0]?.[1]
	const value = Number(cell)
	return Number.isFinite(value) ? value : 0
}

/**
 * The `use-per-weekday-hour` pivot as the share of the rooms in use per weekday and start hour.
 *
 * The engine answers minutes per cell; the old report's share is those minutes
 * over 60 minutes for every room shown and every such opening day.
 *
 * @param {object} section The section block the engine answered with.
 * @param {{rooms: number, days?: number}} capacity How many rooms are shown and how many of each weekday the period holds.
 * @return {Array<{weekday: number, hours: Array<{hour: number, share: number}>}>} One entry per weekday, in the engine's order.
 * @spec openspec/changes/room-use-engine-template/specs/room-use-report/spec.md
 */
export function weekdayHourShares(section, capacity) {
	const columns = section?.table?.columns
	const rows = section?.table?.rows
	if (!Array.isArray(columns) || !Array.isArray(rows)) {
		return []
	}
	const perCell =
		60 * Math.max(0, capacity.rooms) * Math.max(1, capacity.days ?? 1)
	const hours = columns.slice(1, -1).map(Number)
	return rows
		.filter((cells) => cells[0] !== PIVOT_TOTAL)
		.map((cells) => ({
			weekday: Number(cells[0]),
			hours: hours.map((hour, index) => {
				const minutes = Number(cells[index + 1])
				const share =
					perCell > 0 && Number.isFinite(minutes)
						? Math.min(1, minutes / perCell)
						: 0
				return { hour, share: Math.round(share * 1000) / 1000 }
			}),
		}))
}

/**
 * The engine's rows per room with the occupancy rate added, most used first.
 *
 * The rate is the minutes in use over the open minutes of the period (from
 * GET /api/reports/room-use/open-hours), rounded to three decimals as the old
 * report did; it is null when the period has no open hours.
 *
 * @param {Array<{roomId: string, minutesInUse: number}>} rows The rows from roomUseRows.
 * @param {number} openHoursPerRoom The open hours per room of the period.
 * @return {Array<object>} The rows with `occupancy`, sorted by it, highest first.
 * @spec openspec/changes/room-use-engine-template/proposal.md
 */
export function withOccupancy(rows, openHoursPerRoom) {
	const openMinutes = Math.round(Number(openHoursPerRoom) * 60)
	return rows
		.map((row) => ({
			...row,
			occupancy:
				openMinutes > 0
					? Math.round((row.minutesInUse / openMinutes) * 1000) / 1000
					: null,
		}))
		.sort((a, b) => (b.occupancy ?? 0) - (a.occupancy ?? 0))
}
