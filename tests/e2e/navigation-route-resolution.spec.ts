/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every route that existed before the manifest pipeline refactor still
 * resolves in a browser, and a direct deep link is not rewritten to the
 * dashboard.
 *
 *   @e2e navigation::all-pre-existing-routes-resolve-after-refactor
 *   @e2e navigation::deep-link-to-a-page-survives-the-pipeline-refactor
 *
 * A route that is declared but whose page component is missing renders the
 * page renderer's empty state, and an unknown route is redirected to the
 * dashboard. Both leave the nav on screen, so the nav alone proves nothing:
 * each test asserts the URL stayed put AND that the renderer's empty state is
 * absent AND that the main area holds content.
 */

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

/** Routes the scenario names (the dashboard `/` is covered separately). */
const ROUTES = [
	'/courses',
	'/enrolments',
	'/attendance/records',
	'/grades/entries',
	'/learning-plans',
	'/assessments',
	'/credentials',
	'/learner-profiles',
	'/data-exchange/jobs',
	'/xapi-statements',
	'/structure/rollover',
]

/**
 * Escape a literal for use in a RegExp.
 *
 * @param literal The string to match literally.
 * @return The escaped pattern source.
 */
function escapeRegExp(literal: string): string {
	return literal.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')
}

test.describe('navigation: routes survive the manifest pipeline', () => {
	test('every pre-existing route resolves to its own page, not the dashboard', async ({
		loggedInPage: page,
	}) => {
		test.slow()

		for (const path of ROUTES) {
			// domcontentloaded: Nextcloud's notification poll never lets `load` settle.
			await page.goto(`${APP}${path}`, { waitUntil: 'domcontentloaded' })
			await expect(page.locator('[data-testid="cn-nav"]'), path).toBeVisible({
				timeout: 60_000,
			})
			await expect(page, `${path} stays on its own URL`).toHaveURL(
				new RegExp(`${escapeRegExp(path)}(\\?|$)`),
				{ timeout: 15_000 },
			)
			await expect(
				page.locator('.cn-page-renderer__empty'),
				`${path} has a page component`,
			).toHaveCount(0)
			await expect(
				page.locator('main').first(),
				`${path} renders content`,
			).not.toBeEmpty()
		}

		// The root route resolves to the dashboard.
		await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
			timeout: 60_000,
		})
		await expect(page.locator('.cn-page-renderer__empty')).toHaveCount(0)
	})

	test('a deep link to a detail page is not redirected to the dashboard', async ({
		loggedInPage: page,
	}) => {
		const path = '/courses/some-uuid'
		await page.goto(`${APP}${path}`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
			timeout: 60_000,
		})
		await expect(page).toHaveURL(new RegExp(`${escapeRegExp(path)}(\\?|$)`), {
			timeout: 15_000,
		})
		// The detail page mounted for that id: no empty renderer, no 404 shell.
		await expect(page.locator('.cn-page-renderer__empty')).toHaveCount(0)
		await expect(page.locator('main').first()).not.toBeEmpty()
		await expect(page.getByText(/page not found|404/i)).toHaveCount(0)
	})
})
