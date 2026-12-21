/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the curriculum coverage report lives (competency, requirement "A
 * coverage matrix shows goals by year"): it is an entry in the Learning menu
 * that opens the coverage page, and the Reports page carries no card for it.
 *
 * Covers:
 *   @e2e openspec/specs/competency/spec.md#scenario-the-report-is-a-menu-entry-not-a-card
 */

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('curriculum coverage placement', () => {
	// @e2e openspec/specs/competency/spec.md#scenario-the-report-is-a-menu-entry-not-a-card
	test('the Learning menu has a Curriculum coverage entry that opens the coverage page, and the Reports page has no card for it', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/reports`)
		const main = page.locator('main, .app-content').first()
		await expect(main).toBeVisible({ timeout: 30_000 })

		// Liveness control: the Reports page rendered its other cards, so the
		// absence below is a decision and not a page that never loaded.
		await expect(main.locator('a[href*="/apps/learniq/"]')).not.toHaveCount(0)
		await expect(main.locator('a[href*="/curriculum/coverage"]')).toHaveCount(0)

		const nav = page.getByRole('navigation', { name: 'Main navigation' })
		// The Learning group starts collapsed on this page: open it.
		await nav
			.getByRole('listitem')
			.filter({
				has: page.getByRole('link', { name: 'Learning', exact: true }),
			})
			.first()
			.getByRole('button', { name: 'Open menu' })
			.first()
			.click()
		const entry = nav.getByRole('link', {
			name: 'Curriculum coverage',
			exact: true,
		})
		await expect(entry).toBeVisible({ timeout: 30_000 })
		await entry.click()

		await expect(page).toHaveURL(/\/apps\/learniq\/curriculum\/coverage(\?|$)/)
		await expect(
			page.getByRole('heading', { name: 'Curriculum coverage', level: 1 }),
		).toBeVisible({ timeout: 30_000 })
	})
})
