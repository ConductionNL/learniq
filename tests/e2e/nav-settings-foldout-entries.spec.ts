/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The navigation scenario that App health has no entry anywhere in the left
 * navigation (menu, settings foldout, footer).
 *
 * @e2e navigation::no-app-health-menu-entry-renders
 *
 * Selectors are scoped to `[data-testid="cn-nav"]`: Nextcloud's own user menu
 * is attached-but-hidden and matches unscoped selectors.
 */

import { expect, test } from './fixtures.ts'

const APP_BASE = '/apps/learniq'

test.describe('navigation: settings foldout entries (admin)', () => {
	test.beforeEach(async ({ page }) => {
		await page.goto(`${APP_BASE}/`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
			timeout: 30_000,
		})
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
			await expect(modal).toHaveCount(0, { timeout: 15_000 })
		}
	})

	test('no App health entry renders in the navigation, the foldout or the footer', async ({
		page,
	}) => {
		const nav = page.locator('[data-testid="cn-nav"]')
		await nav.locator('[data-testid="cn-nav-settings"]').click()
		// The nav must have real entries, or "none matches" proves nothing.
		expect(
			await nav.locator('[data-testid^="cn-nav-entry-"]').count(),
		).toBeGreaterThan(5)
		await expect(
			nav.locator('[data-testid="cn-nav-entry-AdminHealthMenu"]'),
		).toHaveCount(0)
		await expect(nav.getByText(/app[ -]?health/i)).toHaveCount(0)
		await expect(
			nav.locator('.cn-app-nav__footer-list').getByText(/app[ -]?health/i),
		).toHaveCount(0)
	})
})
