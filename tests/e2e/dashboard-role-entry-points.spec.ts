/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The role-gated dashboard entry points of the dashboard spec: a member of
 * `instructors`, `coordinators` or `administration-managers` signs in and
 * finds the one Insight entry their resolved role opens (Mentor, IB-er,
 * Director), each landing on the teacher dashboard, and not the entries of
 * the other roles. And the Compliance overview hands its heavy analytics to
 * launchpad instead of drawing them itself.
 *
 * Runs on the full structure (ci-seed.sh sets it), as an admin for the
 * launchpad link and as temporary users for the role entries; the users are
 * removed in afterAll.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Open the app and unfold the Insight group of the main navigation.
 *
 * @param page A signed-in page.
 * @return The Insight list item.
 */
async function openInsight(page: Page) {
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	const insight = nav.getByRole('listitem').filter({
		has: page.getByRole('link', { name: 'Insight', exact: true }),
	})
	await expect(insight).toBeVisible({ timeout: 30_000 })
	await insight.getByRole('button', { name: /open menu/i }).click()
	await expect(insight.getByRole('list')).toBeVisible()
	return insight
}

test.describe('dashboard: role-gated entry points', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e dashboard::an-instructor-sees-the-mentor-entry-point
	test('an instructor finds Mentor, and it opens the teacher dashboard', async ({
		browser,
	}) => {
		const user = await fx.user('instructor', ['instructors'])
		const page = await signInAs(browser, user)
		try {
			const insight = await openInsight(page)
			const mentor = insight.getByRole('link', { name: 'Mentor', exact: true })
			await expect(mentor).toBeVisible()
			// The other roles' entries are not this user's.
			await expect(
				insight.getByRole('link', { name: 'IB-er', exact: true }),
			).toHaveCount(0)
			await expect(
				insight.getByRole('link', { name: 'Director', exact: true }),
			).toHaveCount(0)
			await mentor.click()
			// Teaching routes to DashboardTeacher; Mentor lands on that same page.
			await expect(page).toHaveURL(/\/dashboards\/teaching$/)
		} finally {
			await page.context().close()
		}
	})

	// @e2e dashboard::a-coordinator-sees-the-ib-er-entry-point-and-an-administration-manager-sees-the-director-entry-point
	test('a coordinator finds IB-er, an administration manager finds Director', async ({
		browser,
	}) => {
		const coordinator = await fx.user('coordinator', ['coordinators'])
		const ib = await signInAs(browser, coordinator)
		try {
			const insight = await openInsight(ib)
			await expect(
				insight.getByRole('link', { name: 'IB-er', exact: true }),
			).toBeVisible()
			await expect(
				insight.getByRole('link', { name: 'Director', exact: true }),
			).toHaveCount(0)
			await expect(
				insight.getByRole('link', { name: 'Mentor', exact: true }),
			).toHaveCount(0)
			await insight.getByRole('link', { name: 'IB-er', exact: true }).click()
			await expect(ib).toHaveURL(/\/dashboards\/teaching$/)
		} finally {
			await ib.context().close()
		}

		const manager = await fx.user('director', ['administration-managers'])
		const director = await signInAs(browser, manager)
		try {
			const insight = await openInsight(director)
			await expect(
				insight.getByRole('link', { name: 'Director', exact: true }),
			).toBeVisible()
			await expect(
				insight.getByRole('link', { name: 'IB-er', exact: true }),
			).toHaveCount(0)
			await expect(
				insight.getByRole('link', { name: 'Mentor', exact: true }),
			).toHaveCount(0)
			await insight
				.getByRole('link', { name: 'Director', exact: true })
				.click()
			await expect(director).toHaveURL(/\/dashboards\/teaching$/)
		} finally {
			await director.context().close()
		}
	})

	// @e2e dashboard::heavy-analytics-deep-link-to-launchpad
	test('the Compliance overview hands its analytics to launchpad', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/compliance`, { waitUntil: 'domcontentloaded' })
		await expect(
			page.getByRole('heading', { name: 'Compliance overview', level: 1 }),
		).toBeVisible({ timeout: 60_000 })
		const opened = page.context().waitForEvent('page')
		await page.getByRole('button', { name: 'View in LaunchPad' }).click()
		const launchpad = await opened
		await launchpad.waitForLoadState('domcontentloaded').catch(() => {})
		expect(new URL(launchpad.url()).pathname).toMatch(
			/^(\/index\.php)?\/apps\/launchpad\/?$/,
		)
		await launchpad.close()
	})
})
