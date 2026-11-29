/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page as one tabbed page (hydra ADR-004 Settings; boards
 * LqInstellingen, LqAppInstellingen, LqBeheerRechten): the strip opens on
 * General, a link to `#<tab>` opens that tab and a reload keeps it, an old
 * `?tab=` link lands on its tab, and the page has no axe violations on the
 * second tab.
 *
 * Covers:
 *   @e2e openspec/changes/admin-settings-tabs/specs/navigation/spec.md#scenario-the-page-opens-on-general
 *   @e2e openspec/changes/admin-settings-tabs/specs/navigation/spec.md#scenario-a-link-opens-its-tab-and-a-reload-keeps-it
 *   @e2e openspec/changes/admin-settings-tabs/specs/navigation/spec.md#scenario-an-old-link-still-opens-its-tab
 */
import AxeBuilder from '@axe-core/playwright'
import { expect, test } from './fixtures.ts'

const PAGE = '/index.php/settings/admin/learniq'

test.describe('admin settings tabs', () => {
	test('the page opens on General with the version card first', async ({ loggedInPage: page }) => {
		await page.goto(PAGE)
		const strip = page.getByRole('tablist')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		const tabs = strip.getByRole('tab')
		await expect(tabs.first()).toHaveAttribute('aria-selected', 'true')
		await expect(tabs.first()).toHaveText(/General|Algemeen/)
		await expect(tabs.last()).toHaveText(/Action authorization|Actierechten/)
		await expect(page.getByText(/Version Information|Versie-informatie/).first()).toBeVisible()
	})

	test('#menu opens the second tab, a reload keeps it and General leaves it', async ({ loggedInPage: page }) => {
		await page.goto(`${PAGE}#menu`)
		const menu = page.getByRole('tab', { name: /^(Menu)$/ })
		await expect(menu).toHaveAttribute('aria-selected', 'true', { timeout: 30_000 })
		await expect(page.locator('#section-menu-structure')).toBeVisible()
		await page.reload()
		await expect(menu).toHaveAttribute('aria-selected', 'true', { timeout: 30_000 })
		await page.getByRole('tab', { name: /General|Algemeen/ }).click()
		await expect(page).toHaveURL(/#general$/)
		await expect(page.locator('#section-menu-structure')).toHaveCount(0)

		// WCAG 2.1 A and AA, as accessibility-axe-scan.spec.ts scans; axe's
		// best-practice rules (heading-order in the shared version card) are not
		// WCAG criteria.
		const axe = await new AxeBuilder({ page })
			.include('#learniq-settings')
			.withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
			.analyze()
		expect(axe.violations).toEqual([])
	})

	test('an old ?tab= link lands on its tab with #<id>', async ({ loggedInPage: page }) => {
		await page.goto(`${PAGE}?tab=lti#section-lti`)
		await expect(page).toHaveURL(/learniq#lti$/, { timeout: 30_000 })
		await expect(page.locator('#section-lti')).toBeVisible()
	})
})
