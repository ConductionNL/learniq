// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The Export CSV header action of the contact hours page (learniq#4622). A
 * reports page calls a header action's handler with `{ actionId }` only, so
 * the page's widget hands this module the report it shows, with its window,
 * and the handler downloads exactly that.
 *
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md
 */

import { contactHoursRows, csvFileName, csvText } from './contactHoursCsv.js'

let shown = null

/**
 * Remember the report the widget shows.
 *
 * @param {object|null} report The endpoint's answer.
 * @param {{from?: string, to?: string}} range The window it was read for.
 * @return {void}
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md#requirement-the-contact-hours-report-is-a-declared-reports-page
 */
export function rememberContactHours(report, range) {
	shown = report ? { report, from: range?.from || '', to: range?.to || '' } : null
}

/**
 * The file the export writes, or null while no report is shown.
 *
 * @return {{name: string, text: string}|null}
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md#requirement-the-contact-hours-report-is-a-declared-reports-page
 */
export function contactHoursFile() {
	if (!shown) return null
	return {
		name: csvFileName(shown.from, shown.to),
		text: csvText(contactHoursRows(shown.report)),
	}
}

/**
 * Hand the shown report to the browser as a CSV file; nothing while none is shown.
 *
 * @param {Document} [doc] The document to create the link in.
 * @return {boolean} Whether a file was offered.
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md#requirement-the-contact-hours-report-is-a-declared-reports-page
 */
export function exportContactHours(doc = globalThis.document) {
	const file = contactHoursFile()
	if (!file || !doc) return false
	const link = doc.createElement('a')
	link.href = URL.createObjectURL(new Blob([file.text], { type: 'text/csv' }))
	link.download = file.name
	link.click()
	URL.revokeObjectURL(link.href)
	return true
}
