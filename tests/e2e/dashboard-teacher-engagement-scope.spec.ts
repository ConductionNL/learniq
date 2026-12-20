/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The engagement tiles of a group teacher (dashboard spec): a teacher who
 * teaches no cohort, so has no pupils, gets no number on "Avg. engagement
 * score" and "Open engagement flags", and the page never asks the server for
 * a school-wide engagement aggregate on their behalf. A coordinator who
 * reaches the same dashboard keeps the school-wide tiles, which hold a number.
 *
 * Runs as temporary users that afterAll removes; writes no learniq data.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const TEACHING = '/index.php/apps/learniq/dashboards/teaching'

/**
 * The text of one KPI tile on the teacher dashboard, by its label.
 *
 * @param page A signed-in page on the teacher dashboard.
 * @param label The tile's label.
 */
function tile(page: Page, label: string) {
	return page
		.getByRole('region', { name: label, exact: true })
		.locator('.cn-kpi-card')
}

test.describe('dashboard: engagement tiles of a group teacher', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e dashboard::a-teacher-without-pupils-gets-no-school-wide-number
	test('a teacher without pupils gets no number on either engagement tile', async ({
		browser,
	}) => {
		const teacher = await fx.user('teacher-nopupils', ['instructors'])
		const page = await signInAs(browser, teacher)
		const engagementReads: string[] = []
		page.on('request', (request) => {
			if (/engagement/i.test(request.url())) {
				engagementReads.push(request.url())
			}
		})
		try {
			await page.goto(TEACHING, { waitUntil: 'domcontentloaded' })
			await expect(tile(page, 'Avg. engagement score')).toBeVisible({
				timeout: 60_000,
			})
			await expect(tile(page, 'Open engagement flags')).toBeVisible()
			// Give a late unfiltered aggregate the time to be asked for.
			await page.waitForTimeout(8_000)
			await expect(tile(page, 'Avg. engagement score')).toHaveText(/—\s*$/)
			await expect(tile(page, 'Open engagement flags')).toHaveText(/—\s*$/)
			expect(engagementReads).toEqual([])
			for (const label of ['Avg. engagement score', 'Open engagement flags']) {
				await expect(tile(page, label)).not.toHaveText(/\d/)
			}
		} finally {
			await page.context().close()
		}
	})

	// @e2e dashboard::a-coordinator-keeps-the-school-wide-tiles
	test('a coordinator keeps a school-wide number on the open-flags tile', async ({
		browser,
	}) => {
		const coordinator = await fx.user('coordinator-wide', ['coordinators'])
		const page = await signInAs(browser, coordinator)
		try {
			await page.goto(TEACHING, { waitUntil: 'domcontentloaded' })
			await expect(tile(page, 'Open engagement flags')).toHaveText(/\d/, {
				timeout: 60_000,
			})
		} finally {
			await page.context().close()
		}
	})
})
