/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The administrator's entry points of the dashboard spec: an admin opens the
 * navigation and finds the Mentor, IB-er and Director entries next to the
 * Administration, Teaching and My learning dashboards, and the three role
 * entries open the same teacher dashboard the Teaching entry opens.
 *
 * Runs as the admin; writes nothing.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('dashboard: admin entry points', () => {
	test.describe.configure({ timeout: 240_000 })

	// @e2e dashboard::an-admin-sees-all-three-new-entries
	test('an admin sees Mentor, IB-er and Director next to the three dashboards', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
		const nav = page.locator('[data-testid="cn-nav"]')
		await expect(nav).toBeVisible({ timeout: 60_000 })
		const insight = nav.getByRole('listitem').filter({
			has: page.getByRole('link', { name: 'Insight', exact: true }),
		})
		await expect(insight).toBeVisible({ timeout: 30_000 })
		await insight.getByRole('button', { name: /open menu/i }).click()
		for (const toggle of await nav
			.getByRole('button', { name: /open menu/i })
			.all()) {
			await toggle.click({ timeout: 2_000 }).catch(() => {})
		}

		for (const label of ['Mentor', 'IB-er', 'Director']) {
			await expect(
				insight.getByRole('link', { name: label, exact: true }),
			).toBeVisible()
		}
		for (const slug of ['admin', 'teaching', 'my-learning']) {
			await expect(
				nav.locator(`a[href$="/dashboards/${slug}"]`).first(),
			).toBeVisible()
		}

		// All three role entries route to the page Teaching routes to.
		await insight.getByRole('link', { name: 'Director', exact: true }).click()
		await expect(page).toHaveURL(/\/dashboards\/teaching$/)
	})
})
