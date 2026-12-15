// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The week grid of My timetable (week-timetable-grid T2): a week's sessions as
 * the `rows` and `items` of nextcloud-vue's CnWeekGrid, the days as columns
 * and the lesson hours as rows.
 *
 * The lesson hours are the distinct start times of the week's sessions, in
 * order: the first is the 1st hour, and so on. A school's lessons start on its
 * bell times, so the hours a teacher teaches line up across the week; a
 * training provider's start times read as their clock time. A session sits in
 * the row of its start time and the column of its date.
 *
 * Each session carries its change as a pill in words: cancelled, a substitute
 * (cover), or, for a lesson the roosterkamer moved (`movedAt`), the room it is
 * in now, with "not in" the room it left (`movedFromRoom`) on its line. The grid fetches nothing; My timetable passes the week it loaded.
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */

/**
 * A two-digit clock time of an ISO timestamp, in local time.
 *
 * @param {string} iso The timestamp.
 * @return {string} `HH:MM`, or '' when the value is no timestamp.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function clockOf(iso) {
	if (typeof iso !== 'string' || iso === '') {
		return ''
	}
	const ts = Date.parse(iso)
	if (Number.isNaN(ts)) {
		return ''
	}
	const date = new Date(ts)
	return (
		String(date.getHours()).padStart(2, '0')
		+ ':'
		+ String(date.getMinutes()).padStart(2, '0')
	)
}

/**
 * The ISO 8601 week number of a date.
 *
 * @param {Date} date Any day of the week.
 * @return {number} The week number.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function isoWeek(date) {
	const thursday = new Date(
		date.getFullYear(),
		date.getMonth(),
		date.getDate() + 3 - ((date.getDay() + 6) % 7),
	)
	const jan4 = new Date(thursday.getFullYear(), 0, 4)
	const week1Thursday = new Date(
		jan4.getFullYear(),
		0,
		4 + 3 - ((jan4.getDay() + 6) % 7),
	)
	return 1 + Math.round((thursday - week1Thursday) / (7 * 86400000))
}

/**
 * The local `YYYY-MM-DD` of an ISO timestamp.
 *
 * @param {string} iso The timestamp.
 * @return {string} The day, or '' when the value is no timestamp.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function dayOf(iso) {
	const ts = typeof iso === 'string' ? Date.parse(iso) : Number.NaN
	if (Number.isNaN(ts)) {
		return ''
	}
	const date = new Date(ts)
	return [
		date.getFullYear(),
		String(date.getMonth() + 1).padStart(2, '0'),
		String(date.getDate()).padStart(2, '0'),
	].join('-')
}

/**
 * The lesson hours of a week: one row per distinct start time, earliest first.
 *
 * @param {Array<object>} sessions The week's sessions.
 * @param {(text: string, vars?: object) => string} translate Translates `{n}th hour` style labels.
 * @return {Array<{key: string, label: string, start: string, end: string}>} The rows.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function lessonHourRows(sessions, translate) {
	const ends = new Map()
	for (const session of Array.isArray(sessions) ? sessions : []) {
		const start = clockOf(session?.startsAt)
		if (start === '') {
			continue
		}
		const end = clockOf(session?.endsAt)
		if (
			ends.has(start) === false
			|| (end !== '' && (ends.get(start) === '' || end < ends.get(start)))
		) {
			ends.set(start, end)
		}
	}
	return [...ends.keys()].sort().map((start, index) => ({
		key: start,
		label: translate('Hour {n}', { n: index + 1 }),
		start,
		end: ends.get(start),
	}))
}

/**
 * The change pill of a session, in words, or null for an unchanged one.
 *
 * @param {object} session The session.
 * @param {(text: string, vars?: object) => string} translate The translate function.
 * @return {{label: string, variant: string}|null} The pill.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function changePill(session, translate) {
	if (session?.lifecycle === 'cancelled') {
		return { label: translate('Cancelled'), variant: 'cancelled' }
	}
	if (
		session?.cover === true
		|| (typeof session?.substituteTeacherId === 'string'
			&& session.substituteTeacherId !== '')
	) {
		return { label: translate('Cover'), variant: 'substitute' }
	}
	const room = roomName(session)
	if (
		typeof session?.movedAt === 'string'
		&& session.movedAt !== ''
		&& room !== ''
	) {
		return { label: translate('Room {room}', { room }), variant: 'changed' }
	}
	return null
}

/**
 * The room a session is in: the Room's name, else its free-text location
 * unless that is an online link.
 *
 * @param {object} session The session.
 * @return {string} The room, or ''.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function roomName(session) {
	const { room, location } = session || {}
	const name = textOf(room && room.name)
	if (name !== '') {
		return name
	}
	const place = textOf(location)
	return isOnlineLink(place) ? '' : place
}

/**
 * A value as text, or '' when it is no string.
 *
 * @param {string|undefined|null} value The value.
 * @return {string} The text.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
function textOf(value) {
	return typeof value === 'string' ? value : ''
}

/**
 * Whether a location is an online meeting link rather than a room.
 *
 * @param {string} place The location.
 * @return {boolean} True for an http(s) link.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
function isOnlineLink(place) {
	const lower = place.toLowerCase()
	return lower.startsWith('http://') || lower.startsWith('https://')
}

/**
 * The week's sessions as CnWeekGrid entries, in the row of their start time.
 *
 * @param {Array<object>} sessions The week's sessions.
 * @param {(text: string, vars?: object) => string} translate The translate function.
 * @param {Date|null} now Now, to mark the next lesson (`current`, "next" on its line); null marks none.
 * @return {Array<object>} The entries; `session` is the session itself.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function weekGridItems(sessions, translate, now = null) {
	const list = Array.isArray(sessions) ? sessions : []
	const nextId = now instanceof Date ? nextLessonId(list, now) : null
	return list
		.map((session) => gridItem(session, translate, nextId))
		.filter((item) => item !== null)
}

/**
 * The id of the first lesson still to start that is not cancelled, or null.
 *
 * @param {Array<object>} sessions The week's sessions.
 * @param {Date} now Now.
 * @return {string|null}
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function nextLessonId(sessions, now) {
	let next = null
	let nextTs = Infinity
	for (const session of Array.isArray(sessions) ? sessions : []) {
		const ts = Date.parse(session?.startsAt ?? '')
		if (
			Number.isNaN(ts)
			|| ts <= now.getTime()
			|| session.lifecycle === 'cancelled'
			|| session.id === undefined
		) {
			continue
		}
		if (ts < nextTs) {
			nextTs = ts
			next = String(session.id)
		}
	}
	return next
}

/**
 * The pill of a lesson: its change first (cancelled, cover, moved), else what
 * today's register says ("Ingevuld", "Nog invullen"), else its test.
 *
 * @param {object} session The session.
 * @param {(text: string, vars?: object) => string} translate The translate function.
 * @return {{label: string, variant: string}|null}
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function lessonPill(session, translate) {
	const change = changePill(session, translate)
	if (change !== null) {
		return change
	}
	if (session?.register === 'filled') {
		return { label: translate('Filled in'), variant: 'done' }
	}
	if (session?.register === 'open') {
		return { label: translate('To fill in'), variant: 'changed' }
	}
	if (session?.test === true) {
		return { label: translate('Test'), variant: 'info' }
	}
	return null
}

/** The shortest gap between two lesson hours drawn as a break. */
const BREAK_MINUTES = 15

/**
 * The lesson-hour rows with a break band wherever a quarter of an hour or
 * more falls between one hour's end and the next hour's start ("Pauze ·
 * 10:10–10:30" on board vaartveld/LqBoard).
 *
 * @param {Array<object>} rows The rows of lessonHourRows().
 * @param {(text: string, vars?: object) => string} translate The translate function.
 * @return {Array<object>} The rows, breaks included (`kind: 'break'`).
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function withBreaks(rows, translate) {
	const out = []
	let previous = null
	for (const row of Array.isArray(rows) ? rows : []) {
		if (
			previous !== null
			&& minutesOf(row.start) - minutesOf(previous.end) >= BREAK_MINUTES
		) {
			out.push({
				key: `break-${previous.end}`,
				label: translate('Break'),
				start: previous.end,
				end: row.start,
				kind: 'break',
			})
		}
		out.push(row)
		previous = row
	}
	return out
}

/**
 * Minutes since midnight of an `HH:MM` clock, or NaN.
 *
 * @param {string} clock The clock.
 * @return {number}
 */
function minutesOf(clock) {
	const match = /^(\d{2}):(\d{2})$/.exec(typeof clock === 'string' ? clock : '')
	return match === null ? Number.NaN : Number(match[1]) * 60 + Number(match[2])
}

/**
 * One session as a CnWeekGrid entry, or null when it has no start.
 *
 * @param {object} session The session.
 * @param {(text: string, vars?: object) => string} translate The translate function.
 * @param {string|null} nextId The id of the next lesson, or null.
 * @return {object|null} The entry.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
function gridItem(session, translate, nextId = null) {
	const start = clockOf(session?.startsAt)
	const date = dayOf(session?.startsAt)
	if (start === '' || date === '') {
		return null
	}
	const pill = lessonPill(session, translate)
	const group = groupName(session)
	const current = nextId !== null && String(session.id) === nextId
	const title = textOf(session.title)
	// Board vaartveld/LqBoard: the group leads ("H4b"), the subject and the
	// room follow on one line ("Nederlands · 1.12"). Without a group the
	// lesson's own title leads.
	const lead = group !== '' ? group : title || translate('Untitled session')
	const subject = group !== '' && title !== group ? title : ''
	return {
		key: String(session.id ?? `${date}|${start}|${session.title ?? ''}`),
		date,
		row: start,
		title: lead,
		meta: [
			subject,
			placeLine(session, changePill(session, translate), translate),
			current ? translate('next') : '',
		]
			.filter((part) => part !== '')
			.join(' · '),
		pill,
		current,
		session,
	}
}

/**
 * The group a session is for, or ''.
 *
 * @param {object} session The session.
 * @return {string} The group.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
function groupName(session) {
	return (
		textOf(session.cohortName) || textOf(session.cohort && session.cohort.name)
	)
}

/**
 * Where a session is, for its line. A moved lesson's pill names its new room,
 * so its line names the room it left instead of repeating the new one.
 *
 * @param {object} session The session.
 * @param {{label: string, variant: string}|null} pill Its change pill.
 * @param {(text: string, vars?: object) => string} translate The translate function.
 * @return {string} The place.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
function placeLine(session, pill, translate) {
	const movedFrom =
		pill !== null && pill.variant === 'changed'
			? textOf(session.movedFromRoom)
			: ''
	return movedFrom !== ''
		? translate('Not in {room}', { room: movedFrom })
		: roomName(session)
}

/**
 * The scopes My timetable offers (week-timetable-grid T3): the caller's own
 * week first, then one per group she mentors, by name. A teacher who mentors
 * no group gets only her own week, and the page then draws no switch.
 *
 * @param {Array<object>} classes The groups from `GET /api/timetable/mentor-classes` (`{id, name}`).
 * @param {Function} translate `(text, vars) => string`.
 * @return {Array<{id: string, label: string}>} The scopes; `mine` is the caller's own week.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function timetableScopes(classes, translate) {
	const scopes = [{ id: 'mine', label: translate('My timetable', {}) }]
	const seen = new Set()
	for (const group of Array.isArray(classes) ? classes : []) {
		const id = typeof group?.id === 'string' ? group.id : ''
		if (id === '' || id === 'mine' || seen.has(id)) {
			continue
		}
		seen.add(id)
		const name =
			typeof group.name === 'string' && group.name !== '' ? group.name : id
		scopes.push({ id, label: translate('Mentor class {name}', { name }) })
	}
	return scopes
}

/**
 * The working days of a week in words, as board vaartveld/LqBoard reads them:
 * "maandag 5 tot en met vrijdag 9 oktober". The month is named once when
 * Monday and Friday share it.
 *
 * @param {Date} monday The Monday of the week.
 * @param {string} locale The reader's language, such as `nl` or `en`.
 * @param {(text: string, vars?: object) => string} translate The translate function.
 * @return {string} The range, or '' for an invalid date.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function weekRangeWords(monday, locale, translate) {
	if (!(monday instanceof Date) || Number.isNaN(monday.getTime())) {
		return ''
	}
	const friday = new Date(
		monday.getFullYear(),
		monday.getMonth(),
		monday.getDate() + 4,
	)
	const sameMonth = friday.getMonth() === monday.getMonth()
	// A bare `en` formats month-first in some engines ("5 Monday"); the board's
	// English reads day-first ("Monday 5 to Friday 9 October").
	const tag = locale === 'en' ? 'en-GB' : locale
	const format = (date, withMonth) => {
		const options = withMonth
			? { weekday: 'long', day: 'numeric', month: 'long' }
			: { weekday: 'long', day: 'numeric' }
		try {
			return new Intl.DateTimeFormat(tag || undefined, options).format(date)
		} catch {
			return new Intl.DateTimeFormat(undefined, options).format(date)
		}
	}
	return translate('{from} through {to}', {
		from: format(monday, !sameMonth),
		to: format(friday, true),
	})
}

/** The segments whose week is a school's lesson hours. */
const LESSON_HOUR_SEGMENTS = ['po', 'vo']

/**
 * How My timetable opens: a school (po, vo) reads its week as lesson hours,
 * as board vaartveld/LqBoard draws it; any other segment opens on the week list.
 *
 * @param {unknown} segment The workspace segment.
 * @return {string} `grid` or `week`.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours
 */
export function defaultTimetableMode(segment) {
	return LESSON_HOUR_SEGMENTS.includes(segment) ? 'grid' : 'week'
}
