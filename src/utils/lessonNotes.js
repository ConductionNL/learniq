/*!
 * Lesson notes (timetabling-lesson-note): which lessons a series note lands
 * on, and the object a note is stored as.
 *
 * Pure functions, so the series rule is tested without a browser
 * (tests/unit-js/lessonNotes.test.mjs).
 *
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-adds-a-note-to-a-lesson
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

/**
 * The local weekday and clock time of a lesson start, as `d HH:MM`.
 *
 * @param {string} iso ISO 8601 timestamp.
 * @return {string} The slot key, or '' when unparseable.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-adds-a-note-to-a-lesson
 */
export function slotOf(iso) {
	const ts = Date.parse(iso || '')
	if (Number.isNaN(ts)) {
		return ''
	}
	const d = new Date(ts)
	const hh = String(d.getHours()).padStart(2, '0')
	const mm = String(d.getMinutes()).padStart(2, '0')
	return `${d.getDay()} ${hh}:${mm}`
}

/**
 * Whether two lessons are the same lesson in the week pattern: the same
 * group, the same course (or, without a course, the same title), the same
 * weekday and the same start time.
 *
 * @param {object} a A lesson from a timetable endpoint.
 * @param {object} b Another lesson.
 * @return {boolean} True when b repeats a.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-adds-a-note-to-a-lesson
 */
export function repeatsLesson(a, b) {
	if (!a || !b || a.cohortId !== b.cohortId) {
		return false
	}
	return sameCourseOrTitle(a, b) && sameReadableSlot(a, b)
}

/**
 * Whether two lessons share a course or, without one, a title.
 *
 * @param {object} a A lesson.
 * @param {object} b Another lesson.
 * @return {boolean}
 */
function sameCourseOrTitle(a, b) {
	return a.courseId
		? a.courseId === b.courseId
		: (a.title || '') === (b.title || '')
}

/**
 * Whether two lessons start at the same readable weekday and time.
 *
 * @param {object} a A lesson.
 * @param {object} b Another lesson.
 * @return {boolean}
 */
function sameReadableSlot(a, b) {
	return slotOf(a.startsAt) !== '' && slotOf(a.startsAt) === slotOf(b.startsAt)
}

/**
 * The lessons a note lands on: the chosen lesson, plus its repeats in the
 * next `weeks` weeks (cancelled lessons included, a note may explain them).
 *
 * @param {object} lesson The lesson the teacher chose.
 * @param {Array<object>} candidates The cohort's lessons in the weeks after it.
 * @param {number} weeks How many following weeks to include (0 for this lesson only).
 * @return {Array<object>} The target lessons, the chosen one first, no duplicates.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-adds-a-note-to-a-lesson
 */
export function seriesTargets(lesson, candidates, weeks) {
	const out = [lesson]
	if (!weeks || weeks < 1) {
		return out
	}
	const start = Date.parse(lesson.startsAt)
	const end = start + weeks * 7 * 86400000 + 3600000
	const seen = new Set([lesson.id])
	for (const other of candidates || []) {
		const ts = Date.parse(other.startsAt)
		if (seen.has(other.id) || Number.isNaN(ts) || ts <= start || ts > end) {
			continue
		}
		if (repeatsLesson(lesson, other)) {
			seen.add(other.id)
			out.push(other)
		}
	}
	return out
}

/**
 * The `lesson-note` object for one lesson. A learniq Session is named by
 * `sessionId`; a planninq lesson by its `timetableSessionRef`.
 *
 * @param {object} lesson The target lesson.
 * @param {{topic: string, text: string, audience: string}} form The note.
 * @return {object} The object to POST.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-adds-a-note-to-a-lesson
 */
export function noteFor(lesson, form) {
	const note = {
		cohortId: lesson.cohortId,
		topic: form.topic ? form.topic.trim() : null,
		text: form.text.trim(),
		audience: form.audience === 'cover' ? 'cover' : 'learners',
	}
	if (isPlanninqLesson(lesson)) {
		note.timetableSessionRef = timetableSessionRefOf(lesson)
	} else {
		note.sessionId = lesson.id
	}
	return note
}

/**
 * The tenant field of a note on this lesson. The LessonNote schema requires
 * `tenant_id`: without it OpenRegister refuses every note with a 400. The
 * note takes the lesson's own tenant, or the caller's when the lesson has
 * none (a planninq lesson); no field when neither is known.
 *
 * @param {object} lesson The target lesson.
 * @param {string|null} callerTenant The caller's tenant id, the fallback.
 * @return {object} `{ tenant_id }`, or an empty object.
 * @spec openspec/specs/personal-timetable/spec.md#requirement-a-teacher-adds-a-note-to-a-lesson
 */
export function noteTenant(lesson, callerTenant) {
	const tenant = lesson.tenant_id || callerTenant
	return tenant ? { tenant_id: tenant } : {}
}

/**
 * Whether a lesson comes from planninq; a lesson without a source is learniq's.
 *
 * @param {object} lesson A lesson.
 * @return {boolean}
 */
function isPlanninqLesson(lesson) {
	return (lesson.source || 'learniq') === 'planninq'
}

/**
 * The reference that names a planninq lesson.
 *
 * @param {object} lesson A planninq lesson.
 * @return {{sourceSystem: string, externalRef: string}}
 */
function timetableSessionRefOf(lesson) {
	return {
		sourceSystem: lesson.sourceSystem || '',
		externalRef: lesson.externalRef || '',
	}
}
