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
const METRIC_KEYS = [
	'lessons',
	'minutesInUse',
	'hoursInUse',
	'averageLessonMinutes',
	'averageGroupSize',
]

/**
 * The body of the engine request for one period and, optionally, one room, cohort, room kind or building.
 *
 * The engine reads template parameters from `parameters` only; without a
 * `section` it answers the whole document, so one request gives every section.
 *
 * @param {{from: string, to: string, roomId?: string, cohortId?: string, roomKind?: string, building?: string}} query The period and filters.
 * @param {string} [section] One section to read; all of them when left out.
 * @return {object} The JSON body for POST /apps/openregister/api/reports/generate.
 * @spec openspec/changes/room-use-engine-template/specs/school-structure/spec.md
 */
export function roomUseRequest(query, section) {
	const body = {
		templateId: ROOM_USE_TEMPLATE,
		format: 'json',
		dateRange: { from: query.from, to: query.to },
		parameters: {},
	}
	if (section) {
		body.section = section
	}
	body.parameters = filterParameters(query)
	return body
}

/**
 * The filters a query names, as the template's parameters.
 *
 * @param {object} query The period and filters.
 * @return {object} The parameters that are set.
 * @spec openspec/changes/room-use-engine-template/specs/school-structure/spec.md
 */
function filterParameters(query) {
	const parameters = {}
	for (const name of ['roomId', 'cohortId', 'roomKind', 'building']) {
		if (query[name]) {
			parameters[name] = query[name]
		}
	}
	return parameters
}

/**
 * One section of the engine's json document, by its key.
 *
 * @param {object} document The document the engine answered with.
 * @param {string} key The section key.
 * @return {object|null} The section, or null when the document has none by that key.
 * @spec openspec/changes/room-use-engine-template/proposal.md
 */
export function sectionOf(document, key) {
	const sections = Array.isArray(document?.sections) ? document.sections : []
	return sections.find((section) => section?.key === key) || null
}

/**
 * The rows of the `use-per-room` section as objects, by room.
 *
 * @param {object} section The section block the engine answered with.
 * @return {Array<{roomId: string, lessons: number, minutesInUse: number, hoursInUse: number, averageLessonMinutes: number, averageGroupSize: number}>} One row per room, in the engine's order.
 * @spec openspec/changes/room-use-engine-template/specs/school-structure/spec.md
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
 * @spec openspec/changes/room-use-engine-template/specs/school-structure/spec.md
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
 * @param {{rooms: number, days?: number|function(number): number}} capacity How many rooms are shown, and how many of each weekday the period holds (one number, or a function of the weekday).
 * @return {Array<{weekday: number, hours: Array<{hour: number, share: number}>}>} One entry per weekday, in the engine's order.
 * @spec openspec/changes/room-use-engine-template/specs/school-structure/spec.md
 */
export function weekdayHourShares(section, capacity) {
	const columns = section?.table?.columns
	const rows = section?.table?.rows
	if (!Array.isArray(columns) || !Array.isArray(rows)) {
		return []
	}
	const daysOf =
		typeof capacity.days === 'function'
			? capacity.days
			: () => capacity.days ?? 1
	const hours = columns.slice(1, -1).map(Number)
	return rows
		.filter((cells) => cells[0] !== PIVOT_TOTAL)
		.map((cells) => ({
			weekday: Number(cells[0]),
			hours: hours.map((hour, index) => {
				const perCell =
					60
					* Math.max(0, capacity.rooms)
					* Math.max(1, daysOf(Number(cells[0])) || 1)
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

/**
 * The room use report in the shape the Reports screen draws, from the engine's sections.
 *
 * Every room the filters keep gets a row, also a room without lessons (the
 * engine only answers rooms that have some). `fill` is the average group
 * size over the room's capacity, null without either.
 *
 * @param {object} parts The pieces.
 * @param {Array<object>} parts.rooms The Room objects.
 * @param {{roomKind?: string, building?: string}} parts.filters The screen's room filters.
 * @param {object} parts.perRoom The `use-per-room` section.
 * @param {object} parts.weekdayHour The `use-per-weekday-hour` section.
 * @param {object} parts.withoutRoom The `lessons-without-room` section.
 * @param {{teachingDays: number, openHoursPerRoom: number, weekdays: Array<{weekday: number, days: number}>}} parts.openHours The open hours of the period.
 * @return {object} `{rooms, grid, unassigned, openHoursPerRoom, teachingDays}`.
 * @spec openspec/changes/room-use-engine-template/proposal.md
 */
export function roomUseReport(parts) {
	const filters = parts.filters || {}
	const kept = (parts.rooms || []).filter(
		(room) =>
			(!filters.roomKind || room.kind === filters.roomKind)
			&& (!filters.building || room.buildingCode === filters.building),
	)
	const used = new Map(roomUseRows(parts.perRoom).map((row) => [row.roomId, row]))
	const openHours = Number(parts.openHours?.openHoursPerRoom) || 0
	const rows = withOccupancy(
		kept.map((room) => {
			const row = used.get(roomKey(room))
			return {
				...roomIdentity(room),
				...rowUsage(row),
				hoursOpen: openHours,
				fill: fillOf(row, room.capacity),
			}
		}),
		openHours,
	)
	const daysPerWeekday = new Map(
		(parts.openHours?.weekdays || []).map((day) => [day.weekday, day.days]),
	)
	const grid = weekdayHourShares(parts.weekdayHour, {
		rooms: kept.length,
		days: (weekday) => daysPerWeekday.get(weekday) || 1,
	})

	return {
		rooms: rows,
		grid,
		unassigned: { count: lessonsWithoutRoom(parts.withoutRoom), sessions: [] },
		openHoursPerRoom: openHours,
		teachingDays: Number(parts.openHours?.teachingDays) || 0,
	}
}

/**
 * The key the engine's rows and the room list share.
 *
 * @param {object} room The room.
 * @return {string} The room's id.
 * @spec openspec/changes/room-use-engine-template/proposal.md
 */
function roomKey(room) {
	return String(room.id ?? room.uuid ?? room['@self']?.id ?? '')
}

/**
 * Who a room is: its key, name and the fields that may be missing.
 *
 * @param {object} room The room.
 * @return {object} The identity part of a room's row.
 * @spec openspec/changes/room-use-engine-template/proposal.md
 */
function roomIdentity(room) {
	const identity = { roomId: roomKey(room), name: String(room.name ?? '') }
	for (const field of ['code', 'kind', 'buildingCode', 'capacity']) {
		identity[field] = room[field] ?? null
	}
	return identity
}

/**
 * The minutes and hours a room is in use, zero without an engine row.
 *
 * @param {object|undefined} row The engine's row for the room.
 * @return {{minutesInUse: number, hoursInUse: number}} The usage.
 * @spec openspec/changes/room-use-engine-template/proposal.md
 */
function rowUsage(row) {
	const minutes = row ? row.minutesInUse : 0
	return { minutesInUse: minutes, hoursInUse: Math.round((minutes / 60) * 10) / 10 }
}

/**
 * The average fill of a room: its average group size over its capacity.
 *
 * @param {object|undefined} row The engine's row for the room.
 * @param {number|null} capacity The room's capacity.
 * @return {number|null} The fill to three decimals, or null without lessons of a group or a capacity.
 * @spec openspec/changes/room-use-engine-template/proposal.md
 */
function fillOf(row, capacity) {
	const size = row ? row.averageGroupSize : 0
	const seats = Number(capacity)
	if (!(size > 0) || !(seats > 0)) {
		return null
	}
	return Math.round((size / seats) * 1000) / 1000
}
