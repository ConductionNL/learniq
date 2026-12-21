/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The fast finder on the People dashboard: an HR officer opens the page, sees
 * the four counts and finds a learner by typing a name.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('dashboard: people fast finder', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e dashboard::an-hr-officer-searches-the-people-dashboard
	test('an HR officer types a learner name and gets the four counts and the learner', async ({
		browser,
	}) => {
		const user = await fx.user('hr', ['hr'])
		const page = await signInAs(browser, user)
		try {
			await page.goto(`${APP}/people`, { waitUntil: 'domcontentloaded' })
			await expect(page.getByTestId('cn-dashboard-page')).toBeVisible({
				timeout: 60_000,
			})
			for (const label of [
				'Learners',
				'Active enrolments',
				'Cohorts',
				'Open attendance flags',
			]) {
				await expect(
					page
						.getByRole('region', { name: label, exact: true })
						.locator('.cn-kpi-card'),
					`${label} tile`,
				).toHaveText(/\d/, { timeout: 60_000 })
			}

			// A learner that exists: the first row of the Learners list.
			const row = page
				.locator('.cn-widget-wrapper')
				.filter({
					has: page.locator('.cn-widget-wrapper__title', {
						hasText: /^Learners$/,
					}),
				})
				.getByTestId('cn-object-row')
				.first()
			await expect(row).toBeVisible({ timeout: 60_000 })
			const name = ((await row.innerText()).split('\n')[0] ?? '').trim()
			expect(name.length).toBeGreaterThan(1)

			const search = page.getByRole('textbox', {
				name: 'Search learners, staff and cohorts',
			})
			await search.fill(name)
			const finder = page.locator('.learniq-global-search')
			const hit = finder.getByRole('link', { name, exact: true }).first()
			await expect(hit).toBeVisible({ timeout: 30_000 })
			await expect(hit).toHaveAttribute(
				'href',
				/\/learner-profiles\/[0-9a-f-]+$/,
			)

			// A term nobody carries finds nothing.
			await search.fill('zzqx-no-such-person')
			await expect(finder.getByText('No matches found.')).toBeVisible({
				timeout: 30_000,
			})
		} finally {
			await page.context().close()
		}
	})
})
