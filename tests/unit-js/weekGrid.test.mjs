// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The week grid of My timetable (week-timetable-grid T2): lesson hours from
// the week's start times, each session in its day and hour, and its change as
// a pill in words. Run via `node --test tests/unit-js/` (`test:js-unit`).
//
// @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-reads-her-week-as-day-columns-and-lesson-hours

import assert from 'node:assert/strict'
import { test } from 'node:test'

const { changePill, clockOf, dayOf, defaultTimetableMode, isoWeek, lessonHourRows, lessonPill, nextLessonId, roomName, timetableScopes, weekGridItems, weekRangeWords, withBreaks } = await import('../../src/utils/weekGrid.js')

/**
 * A translate double that fills `{name}` placeholders.
 *
 * @param {string} text The source string.
 * @param {object} vars The placeholders.
 * @return {string} The filled string.
 */
const t = (text, vars = {}) => text.replace(/\{(\w+)\}/g, (match, name) => String(vars[name] ?? match))

/**
 * A local ISO timestamp, so the tests read the same in every time zone.
 *
 * @param {number} day The October 2026 day.
 * @param {number} hour The hour.
 * @param {number} minute The minute.
 * @return {string} The timestamp.
 */
const at = (day, hour, minute = 0) => new Date(2026, 9, day, hour, minute).toISOString()

const WEEK = [
	{ id: 's1', title: 'Nederlands', cohortName: 'V4c', room: { name: '1.12' }, startsAt: at(5, 8, 30), endsAt: at(5, 9, 20), lifecycle: 'scheduled' },
	{ id: 's2', title: 'Wiskunde', room: { name: '0.14' }, movedAt: '2026-10-04T12:00:00Z', startsAt: at(7, 10, 25), endsAt: at(7, 11, 15), lifecycle: 'scheduled' },
	{ id: 's3', title: 'Engels', startsAt: at(6, 9, 20), endsAt: at(6, 10, 10), lifecycle: 'cancelled' },
	{ id: 's4', title: 'Geschiedenis', cover: true, startsAt: at(8, 8, 30), endsAt: at(8, 9, 20) },
	{ id: 's5', title: 'Mentoruur', location: 'https://meet.example/abc', startsAt: at(9, 9, 20), endsAt: at(9, 10, 10) },
	{ id: 'bad', title: 'No start' },
]

test('clockOf and dayOf read a timestamp in local time and refuse anything else', () => {
	assert.equal(clockOf(at(5, 8, 30)), '08:30')
	assert.equal(dayOf(at(5, 8, 30)), '2026-10-05')
	assert.equal(clockOf(''), '')
	assert.equal(clockOf('not a date'), '')
	assert.equal(dayOf(undefined), '')
})

test('the lesson hours are the distinct start times, earliest first, numbered', () => {
	const rows = lessonHourRows(WEEK, t)
	assert.deepEqual(rows, [
		{ key: '08:30', label: 'Hour 1', start: '08:30', end: '09:20' },
		{ key: '09:20', label: 'Hour 2', start: '09:20', end: '10:10' },
		{ key: '10:25', label: 'Hour 3', start: '10:25', end: '11:15' },
	])
})

test('an hour keeps the earliest end among its sessions', () => {
	const rows = lessonHourRows([
		{ startsAt: at(5, 8, 30), endsAt: at(5, 10, 10) },
		{ startsAt: at(6, 8, 30), endsAt: at(6, 9, 20) },
	], t)
	assert.equal(rows[0].end, '09:20')
})

test('a week without sessions has no lesson hours', () => {
	assert.deepEqual(lessonHourRows([], t), [])
	assert.deepEqual(lessonHourRows(null, t), [])
})

test('each session sits in its day and the row of its start time; the group leads, subject and room follow (board vaartveld/LqBoard)', () => {
	const items = weekGridItems(WEEK, t)
	assert.equal(items.length, 5)
	assert.deepEqual(
		items.map((item) => [item.title, item.date, item.row]),
		[
			['V4c', '2026-10-05', '08:30'],
			['Wiskunde', '2026-10-07', '10:25'],
			['Engels', '2026-10-06', '09:20'],
			['Geschiedenis', '2026-10-08', '08:30'],
			['Mentoruur', '2026-10-09', '09:20'],
		],
	)
	assert.equal(items[0].meta, 'Nederlands · 1.12')
	assert.equal(items[0].session, WEEK[0])
	assert.equal(items[1].meta, '0.14')
	assert.equal(items[4].meta, '')
})

test('a change reads as a pill in words: cancelled, cover, or the room a moved lesson is in now', () => {
	assert.deepEqual(changePill(WEEK[2], t), { label: 'Cancelled', variant: 'cancelled' })
	assert.deepEqual(changePill(WEEK[3], t), { label: 'Cover', variant: 'substitute' })
	assert.deepEqual(changePill({ substituteTeacherId: 'jan' }, t), { label: 'Cover', variant: 'substitute' })
	assert.deepEqual(changePill(WEEK[1], t), { label: 'Room 0.14', variant: 'changed' })
	assert.equal(changePill(WEEK[0], t), null)
	assert.equal(changePill({ movedAt: '2026-10-04T12:00:00Z' }, t), null)
})

test('a session without a title is named so', () => {
	const [item] = weekGridItems([{ id: 'x', startsAt: at(5, 8, 30) }], t)
	assert.equal(item.title, 'Untitled session')
})

test('the room is the Room name, else a location that is no online link', () => {
	assert.equal(roomName({ room: { name: '1.12' }, location: 'B2' }), '1.12')
	assert.equal(roomName({ location: 'B2' }), 'B2')
	assert.equal(roomName({ location: 'https://meet.example/abc' }), '')
	assert.equal(roomName({}), '')
})

// @spec openspec/specs/personal-timetable/spec.md#scenario-week-41-for-sanne-kramer
test('isoWeek numbers the week by ISO 8601', () => {
	assert.equal(isoWeek(new Date(2026, 9, 5)), 41)
	assert.equal(isoWeek(new Date(2026, 9, 9)), 41)
	assert.equal(isoWeek(new Date(2026, 0, 1)), 1)
	assert.equal(isoWeek(new Date(2027, 0, 1)), 53)
	assert.equal(isoWeek(new Date(2024, 11, 30)), 1)
})

test('a moved lesson names its new room in the pill and the room it left on its line', () => {
	const [item] = weekGridItems([
		{ id: 'm', title: 'Nederlands', cohortName: 'V4c', room: { name: '0.14' }, movedAt: '2026-10-06T08:00:00Z', movedFromRoom: '1.12', startsAt: at(7, 10, 25) },
	], t)
	assert.deepEqual(item.pill, { label: 'Room 0.14', variant: 'changed' })
	assert.equal(item.title, 'V4c')
	assert.equal(item.meta, 'Nederlands · Not in 1.12')
})

test('a moved lesson without the room it left keeps its room on the line', () => {
	const [item] = weekGridItems([{ id: 'm', title: 'X', room: { name: '0.14' }, movedAt: '2026-10-06T08:00:00Z', startsAt: at(7, 10, 25) }], t)
	assert.equal(item.meta, '0.14')
})

test('a mentor gets her own week first and then each group she mentors (T3)', () => {
	assert.deepEqual(timetableScopes([{ id: 'c-h4b', name: 'H4b' }, { id: 'c-v4c', name: 'V4c' }], t), [
		{ id: 'mine', label: 'My timetable' },
		{ id: 'c-h4b', label: 'Mentor class H4b' },
		{ id: 'c-v4c', label: 'Mentor class V4c' },
	])
})

test('a teacher who mentors no group gets only her own week, so no switch is drawn (T3)', () => {
	assert.deepEqual(timetableScopes([], t), [{ id: 'mine', label: 'My timetable' }])
	assert.deepEqual(timetableScopes(undefined, t), [{ id: 'mine', label: 'My timetable' }])
})

test('a group without an id, a repeated group or one named "mine" adds no scope; a nameless group reads its id (T3)', () => {
	assert.deepEqual(timetableScopes([{ name: 'H4b' }, { id: 'c-1', name: '' }, { id: 'c-1', name: 'Again' }, { id: 'mine', name: 'X' }, null], t), [
		{ id: 'mine', label: 'My timetable' },
		{ id: 'c-1', label: 'Mentor class c-1' },
	])
})

test('a lesson whose title is its group name does not repeat it', () => {
	const [item] = weekGridItems([{ id: 'g', title: 'H4b', cohortName: 'H4b', room: { name: '1.12' }, startsAt: at(5, 8, 30) }], t)
	assert.equal(item.title, 'H4b')
	assert.equal(item.meta, '1.12')
})

test('the week reads as its working days in words, the month named once when they share it', () => {
	assert.equal(weekRangeWords(new Date(2026, 9, 5), 'nl', t), 'maandag 5 through vrijdag 9 oktober')
	assert.equal(weekRangeWords(new Date(2026, 9, 5), 'en', t), 'Monday 5 through Friday 9 October')
	assert.equal(weekRangeWords(new Date(2026, 8, 28), 'nl', t), 'maandag 28 september through vrijdag 2 oktober')
	assert.equal(weekRangeWords(new Date(Number.NaN), 'nl', t), '')
})

// @spec openspec/specs/personal-timetable/spec.md#scenario-a-school-opens-on-the-week-as-lesson-hours
test('a school opens its timetable on the lesson hours, any other segment on the week list', () => {
	assert.equal(defaultTimetableMode('vo'), 'grid')
	assert.equal(defaultTimetableMode('po'), 'grid')
	assert.equal(defaultTimetableMode('corporate'), 'week')
	assert.equal(defaultTimetableMode(''), 'week')
	assert.equal(defaultTimetableMode(undefined), 'week')
})

test('a quarter of an hour or more between two lesson hours is a break band; a shorter gap is not', () => {
	const rows = [
		{ key: '08:30', label: 'Hour 1', start: '08:30', end: '09:20' },
		{ key: '09:20', label: 'Hour 2', start: '09:20', end: '10:10' },
		{ key: '10:30', label: 'Hour 3', start: '10:30', end: '11:20' },
		{ key: '11:30', label: 'Hour 4', start: '11:30', end: '12:20' },
	]
	const out = withBreaks(rows, t)
	assert.deepEqual(out.map((row) => row.key), ['08:30', '09:20', 'break-10:10', '10:30', '11:30'])
	assert.deepEqual(out[2], { key: 'break-10:10', label: 'Break', start: '10:10', end: '10:30', kind: 'break' })
	assert.deepEqual(withBreaks([], t), [])
	assert.deepEqual(withBreaks([{ key: 'x', label: 'X', start: '08:30', end: '' }, { key: 'y', label: 'Y', start: '10:00', end: '' }], t).length, 2)
})

test('a lesson\'s pill: its change first, then today\'s register, then its test', () => {
	assert.deepEqual(lessonPill({ register: 'filled' }, t), { label: 'Filled in', variant: 'done' })
	assert.deepEqual(lessonPill({ register: 'open', test: true }, t), { label: 'To fill in', variant: 'changed' })
	assert.deepEqual(lessonPill({ test: true }, t), { label: 'Test', variant: 'info' })
	assert.deepEqual(lessonPill({ lifecycle: 'cancelled', register: 'filled' }, t), { label: 'Cancelled', variant: 'cancelled' })
	assert.equal(lessonPill({ register: '' }, t), null)
})

test('the next lesson is the first one still to start that is not cancelled; it is marked and says so', () => {
	const now = new Date(2026, 9, 5, 11, 0)
	const week = [
		{ id: 'past', title: 'Nederlands', cohortName: 'H4b', startsAt: at(5, 8, 30) },
		{ id: 'gone', title: 'Nederlands', cohortName: 'H5a', startsAt: at(5, 11, 20), lifecycle: 'cancelled' },
		{ id: 'later', title: 'Nederlands', cohortName: 'H4a', startsAt: at(5, 12, 40) },
		{ id: 'soon', title: 'Nederlands', cohortName: 'V4c', room: { name: '1.12' }, startsAt: at(5, 11, 20) },
	]
	assert.equal(nextLessonId(week, now), 'soon')
	assert.equal(nextLessonId([], now), null)
	const items = weekGridItems(week, t, now)
	const soon = items.find((item) => item.key === 'soon')
	assert.equal(soon.current, true)
	assert.equal(soon.meta, 'Nederlands · 1.12 · next')
	assert.deepEqual(items.filter((item) => item.current).map((item) => item.key), ['soon'])
	assert.equal(weekGridItems(week, t).some((item) => item.current), false)
})

test('a lesson whose register is still open keeps its own room on its line', () => {
	const [item] = weekGridItems([{ id: 'r', title: 'Nederlands', cohortName: 'H5a', room: { name: '1.12' }, movedFromRoom: '0.14', register: 'open', startsAt: at(5, 9, 20) }], t)
	assert.equal(item.meta, 'Nederlands · 1.12')
	assert.deepEqual(item.pill, { label: 'To fill in', variant: 'changed' })
})
