/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The per-role dashboard menu items of the dashboard spec: a learner, an
 * instructor and an admin each open the app and find exactly the dashboard
 * items their role resolves to (My learning for everyone, Teaching for staff,
 * Administration for the admin), and the admin finds the Compliance item and
 * opens it.
 *
 * Runs on the full structure (ci-seed.sh sets it), as temporary users that
 * afterAll removes, and as the admin for the admin scenarios.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Open the app and wait for the main navigation.
 *
 * @param page A signed-in page.
 * @return The navigation.
 */
async function openNav(page: Page) {
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	// The role-gated items load after the shell; wait for the first foldout.
	await expect(
		nav.getByRole('button', { name: /open menu/i }).first(),
	).toBeVisible({
		timeout: 60_000,
	})
	for (const toggle of await nav
		.getByRole('button', { name: /open menu/i })
		.all()) {
		await toggle.click({ timeout: 2_000 }).catch(() => {})
	}
	return nav
}

/**
 * The dashboard link of one role in the navigation.
 *
 * @param nav The navigation.
 * @param slug The dashboard route segment.
 * @return The link.
 */
function dashboardLink(nav: ReturnType<Page['locator']>, slug: string) {
	return nav.locator(`a[href$="/dashboards/${slug}"]`).first()
}

test.describe('dashboard: per-role dashboard menu items', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e dashboard::learner-sees-only-the-my-learning-item-and-lands-on-it
	test('a learner sees only My learning and lands on it', async ({ browser }) => {
		const user = await fx.user('learner', [])
		const page = await signInAs(browser, user)
		try {
			const nav = await openNav(page)
			await expect(dashboardLink(nav, 'my-learning')).toBeVisible()
			await expect(dashboardLink(nav, 'teaching')).toHaveCount(0)
			await expect(dashboardLink(nav, 'admin')).toHaveCount(0)
			// The app root lands on the learner's own dashboard.
			await expect(page).toHaveURL(
				/\/apps\/learniq\/(dashboards\/my-learning)?$/,
			)
			await dashboardLink(nav, 'my-learning').click()
			await expect(page).toHaveURL(/\/dashboards\/my-learning$/)
			await expect(page.getByRole('main').first()).toBeVisible()
		} finally {
			await page.context().close()
		}
	})

	// @e2e dashboard::instructor-sees-teaching-my-learning
	test('an instructor sees Teaching and My learning, not Administration', async ({
		browser,
	}) => {
		const user = await fx.user('instructor', ['instructors'])
		const page = await signInAs(browser, user)
		try {
			const nav = await openNav(page)
			await expect(dashboardLink(nav, 'teaching')).toBeVisible()
			await expect(dashboardLink(nav, 'my-learning')).toBeVisible()
			await expect(dashboardLink(nav, 'admin')).toHaveCount(0)
			await dashboardLink(nav, 'teaching').click()
			await expect(page).toHaveURL(/\/dashboards\/teaching$/)
		} finally {
			await page.context().close()
		}
	})

	// @e2e dashboard::admin-sees-all-three-dashboard-items
	test('an admin sees the Administration, Teaching and My learning dashboards', async ({
		loggedInPage: page,
	}) => {
		const nav = await openNav(page)
		await expect(dashboardLink(nav, 'admin')).toBeVisible()
		await expect(dashboardLink(nav, 'teaching')).toBeVisible()
		await expect(dashboardLink(nav, 'my-learning')).toBeVisible()
		await dashboardLink(nav, 'admin').click()
		await expect(page).toHaveURL(/\/dashboards\/admin$/)
	})

	// @e2e dashboard::admin-sees-the-compliance-item
	test('an admin finds the Compliance item and opens it', async ({
		loggedInPage: page,
	}) => {
		const nav = await openNav(page)
		const compliance = nav.locator('a[href$="/compliance-overview"]')
		await expect(compliance).toBeVisible()
		await compliance.click()
		await expect(page).toHaveURL(/\/compliance-overview$/)
		await expect(
			page.getByRole('heading', { name: 'Compliance', exact: true, level: 1 }),
		).toBeVisible({ timeout: 60_000 })
	})
})
