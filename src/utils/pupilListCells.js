// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Three cells of the mentor's pupil list as board vaartveld/LqList words them:
 *
 * - `pupilSignal`: the signal pill's text. An attendance flag reads "Absent
 *   without notice", a nearing threshold "Close to the absence limit", and
 *   insufficient grades read their count, "3 subjects insufficient". The
 *   badge keeps its colour on the stored value.
 * - `mentorTalk`: the booked mentor talk as "di 13 okt, 16:10 uur", or
 *   "Not chosen yet" while the pupil has no time.
 * - `absenceLine`: the line under present this year, "1 day absent, 2 times
 *   late", nothing when the pupil was never absent or late.
 *
 * Pure: the locale and the translate functions are passed in.
 *
 * @spec openspec/specs/pupil-dossier/spec.md#requirement-the-pupil-list-shows-what-the-school-kind-acts-on-and-its-saved-views-count
 */

/**
 * The signal pill's text, or '' for none.
 *
 * @param {unknown} value The stored signal.
 * @param {object} row The list row (`insufficientSubjects`, else `insufficientCount`).
 * @param {{t: function(string, object=): string, n: function(string, string, number, object=): string}} words Translate functions.
 * @return {string}
 */
export function pupilSignalText(value, row, words) {
	switch (value) {
		case 'attendance-flag':
			return words.t('Absent without notice')
		case 'nearing-threshold':
			return words.t('Close to the absence limit')
		case 'insufficient-grades': {
			// The subjects whose average is insufficient; an older answer only counts grades.
			const count = Number(row?.insufficientSubjects ?? row?.insufficientCount)
			return Number.isFinite(count) && count > 0
				? words.n(
						'%n subject insufficient',
						'%n subjects insufficient',
						count,
					)
				: words.t('Three or more insufficient grades')
		}
		default:
			return typeof value === 'string' ? value : ''
	}
}

/**
 * The mentor talk's time, "di 13 okt, 16:10 uur", or "Not chosen yet".
 *
 * @param {unknown} value The talk's start (ISO 8601) or nothing.
 * @param {string} locale The reader's locale.
 * @param {{t: function(string, object=): string}} words Translate functions.
 * @param {string} [timeZone] A time zone, for tests; the reader's own when left out.
 * @return {string}
 */
export function mentorTalkText(value, locale, words, timeZone) {
	const date = typeof value === 'string' && value !== '' ? new Date(value) : null
	if (date === null || Number.isNaN(date.getTime())) {
		return words.t('Not chosen yet')
	}
	const zone = timeZone ? { timeZone } : {}
	const day = new Intl.DateTimeFormat(locale || undefined, {
		weekday: 'short',
		day: 'numeric',
		month: 'short',
		...zone,
	})
		.format(date)
		.replace(/\./g, '')
	const time = new Intl.DateTimeFormat(locale || undefined, {
		hour: '2-digit',
		minute: '2-digit',
		hour12: false,
		...zone,
	}).format(date)
	return words.t('{date}, {time}', { date: day, time })
}

/**
 * The line under present this year: days absent and times late, or ''.
 *
 * @param {unknown} value The cell's value (unused; the line reads the row).
 * @param {object} row The list row (`absentDays`, `lateCount`).
 * @param {{n: function(string, string, number, object=): string}} words Translate functions.
 * @return {string}
 */
export function absenceLineText(value, row, words) {
	const parts = []
	const absent = Number(row?.absentDays)
	if (Number.isFinite(absent) && absent > 0) {
		parts.push(words.n('%n day absent', '%n days absent', absent))
	}
	const late = Number(row?.lateCount)
	if (Number.isFinite(late) && late > 0) {
		parts.push(words.n('%n time late', '%n times late', late))
	}
	return parts.join(', ')
}
