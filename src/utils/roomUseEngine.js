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
 * The body of the engine request for one period and, optionally, one room or cohort.
 *
 * @param {{from: string, to: string, roomId?: string, cohortId?: string}} query The period and filters.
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
	if (query.cohortId) {
		body.cohortId = query.cohortId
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
