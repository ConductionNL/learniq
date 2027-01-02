/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contact hours report is a declared reports page (learniq#4622): the
 * window is the page's date range, the per-group tables, the learner list and
 * the group filter are its registered widget, and Export CSV is a header
 * button. The endpoint keeps its rights check.
 *
 * Covers:
 *   @e2e attendance::the-report-keeps-its-functions-and-its-rights-check
 */

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'
const ENDPOINT = `${APP}/api/reports/contact-hours`

test.describe('contact hours: the declared report keeps its functions', () => {
	test('the window, the group filter, the tables and the export are on the page', async ({
		page,
	}) => {
		const answer = page.waitForResponse((r) =>
			r.url().includes('/api/reports/contact-hours'),
		)
		await page.goto(`${APP}/reports/contact-hours`)

		await expect(
			page.getByRole('heading', { name: 'Contact hours' }).first(),
		).toBeVisible()
		await expect(page.getByTestId('cn-dashboard-page-date-range')).toBeVisible()
		await expect(page.getByRole('button', { name: 'Export CSV' })).toBeVisible()

		const widget = page.getByTestId('contact-hours-cohorts')
		await expect(widget).toBeVisible()
		await expect(widget.getByLabel('Group (optional)')).toBeVisible()

		const response = await answer
		expect(response.status()).toBe(200)
		const url = new URL(response.url())
		expect(url.searchParams.get('from')).toMatch(/^\d{4}-\d{2}-\d{2}/)
		expect(url.searchParams.get('to')).toMatch(/^\d{4}-\d{2}-\d{2}/)

		const cohorts = (await response.json()).cohorts ?? []
		if (cohorts.length > 0) {
			const first = widget.getByTestId('contact-hours-cohort').first()
			await expect(
				first.getByRole('columnheader', { name: 'Owed' }),
			).toBeVisible()
			await first.getByRole('button', { name: 'Show learners' }).click()
			await expect(first.getByTestId('contact-hours-learners')).toBeVisible()
		}

		const download = page.waitForEvent('download')
		await page.getByRole('button', { name: 'Export CSV' }).click()
		expect((await download).suggestedFilename()).toMatch(
			/^contact-hours-.*\.csv$/,
		)
	})

	test('the endpoint still refuses a read without its window', async ({
		page,
	}) => {
		const response = await page.request.get(ENDPOINT, {
			headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
		})
		expect(response.ok()).toBe(false)
	})
})
