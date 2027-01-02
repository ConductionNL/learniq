// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The contact hours CSV (learniq#4622): the rows the hand-written
// ContactHoursReport view exported, now in one module the declared page's
// widget and its Export CSV action share.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	contactHoursRows,
	courseName,
	CSV_HEADER,
	csvFileName,
	csvText,
} from '../../src/services/contactHoursCsv.js'

const report = {
	cohorts: [
		{
			cohortId: 'c1',
			cohortName: 'Group 1A',
			courses: [
				{
					courseId: 'math',
					courseName: 'Maths',
					owed: 40,
					given: 36,
					difference: -4,
					short: true,
				},
				{
					courseId: 'art',
					courseName: 'Art',
					owed: null,
					given: 10,
					difference: null,
					short: false,
				},
			],
			learners: [
				{
					learnerId: 'l1',
					courses: [
						{ courseId: 'math', given: 36, attended: 30 },
						{ courseId: 'gym', given: 5, attended: 5 },
					],
				},
			],
		},
	],
}

test('the rows are a course row per course, then a row per learner course', () => {
	assert.deepEqual(contactHoursRows(report), [
		CSV_HEADER,
		['Group 1A', 'Maths', 40, 36, -4, '', ''],
		['Group 1A', 'Art', '', 10, '', '', ''],
		['Group 1A', 'Maths', '', 36, '', 'l1', 30],
		['Group 1A', 'gym', '', 5, '', 'l1', 5],
	])
})

test('no report gives only the header', () => {
	assert.deepEqual(contactHoursRows(null), [CSV_HEADER])
})

test('a course missing from the group is named by its id', () => {
	assert.equal(courseName(report.cohorts[0], 'math'), 'Maths')
	assert.equal(courseName(report.cohorts[0], 'gym'), 'gym')
})

test('every cell is quoted and a quote is doubled', () => {
	assert.equal(
		csvText([
			['a', 'say "hi"'],
			[1, ''],
		]),
		'"a","say ""hi"""\n"1",""',
	)
})

test('the file is named after the window', () => {
	assert.equal(
		csvFileName('2026-08-01', '2027-01-02'),
		'contact-hours-2026-08-01-2027-01-02.csv',
	)
})

test('the export writes the report the widget shows, and nothing before', async () => {
	const { contactHoursFile, rememberContactHours, exportContactHours } =
		await import('../../src/services/contactHoursExport.js')
	rememberContactHours(null, {})
	assert.equal(contactHoursFile(), null)
	assert.equal(exportContactHours({}), false)
	rememberContactHours(report, { from: '2026-08-01', to: '2026-12-31' })
	const file = contactHoursFile()
	assert.equal(file.name, 'contact-hours-2026-08-01-2026-12-31.csv')
	assert.equal(file.text.split('\n').length, 5)
	assert.ok(file.text.startsWith('"group","course","owed"'))
})

test('the page is a declared reports page with the registered widget, the window and the export', async () => {
	const { readFileSync } = await import('node:fs')
	const { fileURLToPath } = await import('node:url')
	const read = (path) =>
		readFileSync(
			fileURLToPath(new URL(`../../${path}`, import.meta.url)),
			'utf8',
		)
	const pages = JSON.parse(read('src/manifest.d/learning.json')).pages || []
	const page = pages.find((entry) => entry.id === 'ContactHoursReport')
	assert.ok(page, 'the ContactHoursReport page is declared')
	assert.equal(page.route, '/reports/contact-hours')
	assert.equal(page.type, 'reports')
	assert.equal(page.component, undefined)
	assert.equal(page.config.widgetsSection.dateRange.enabled, true)
	const widget = page.config.widgets.find(
		(entry) => entry.type === 'contact-hours-cohorts',
	)
	assert.equal(
		widget.content.endpointSource.url,
		'/apps/learniq/api/reports/contact-hours',
	)
	const button = page.config.headerButtons.find(
		(entry) => entry.label === 'Export CSV',
	)
	const action = page.config.headerActions.find(
		(entry) => entry.id === button.action,
	)
	assert.equal(action.handler, 'exportContactHours')
	assert.match(read('src/handlers.js'), /exportContactHours: \{ kind: 'handler'/)
	assert.match(
		read('src/main.js'),
		/registerDashboardWidget\('contact-hours-cohorts'/,
	)
	assert.doesNotMatch(read('src/registry.js'), /ContactHoursReport/)
})

test('a range bound becomes the local calendar day the endpoint reads', async () => {
	const { dayOf } = await import('../../src/services/contactHoursCsv.js')
	assert.equal(dayOf('2026-08-01'), '2026-08-01')
	const local = new Date(2026, 9, 3, 0, 0, 0)
	assert.equal(dayOf(local.toISOString()), '2026-10-03')
	assert.equal(dayOf(''), '')
	assert.equal(dayOf(null), '')
	assert.equal(dayOf('not a date'), '')
})

test('the request carries the window days and the group, and waits for both days', async () => {
	const { rangeDays, reportSource } =
		await import('../../src/services/contactHoursCsv.js')
	const declared = { url: '/apps/learniq/api/reports/contact-hours' }
	const local = (y, m, d) => new Date(y, m - 1, d).toISOString()
	assert.deepEqual(
		rangeDays({ from: local(2026, 8, 1), to: local(2026, 12, 31) }),
		{ from: '2026-08-01', to: '2026-12-31' },
	)
	assert.deepEqual(rangeDays(null), { from: '', to: '' })
	assert.equal(
		reportSource({ declared, from: '', to: '2026-12-31', group: '' }),
		null,
	)
	assert.equal(
		reportSource({
			declared: null,
			from: '2026-08-01',
			to: '2026-12-31',
			group: '',
		}),
		null,
	)
	assert.deepEqual(
		reportSource({ declared, from: '2026-08-01', to: '2026-12-31', group: '' }),
		{ ...declared, params: { from: '2026-08-01', to: '2026-12-31' } },
	)
	assert.deepEqual(
		reportSource({ declared, from: '2026-08-01', to: '2026-12-31', group: 'c1' })
			.params.cohortId,
		'c1',
	)
})
