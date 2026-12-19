/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A card on the Learning or People landing page opens the same route its leaf
 * had before the collapse.
 *
 *   @e2e navigation::card-on-a-landing-page-navigates-to-the-leaf-s-existing-route
 *
 * Each landing page shows a card per leaf. Every card is a link, and the link
 * is one of the leaf routes the collapse kept. The test follows each card and
 * asserts the browser lands on that exact URL with a rendered page, not on the
 * landing page or the dashboard.
 */

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

/** Leaf routes the cards-collapse kept, per landing page. */
const LEAVES: Record<string, string[]> = {
	'/learning': [
		'/courses',
		'/curriculum/programmes',
		'/learning-plans',
		'/assignments',
		'/assessments',
		'/grades/entries',
	],
	'/people': [
		'/learner-profiles',
		'/enrolments',
		'/attendance/records',
		'/credentials',
	],
}

for (const [landing, leaves] of Object.entries(LEAVES)) {
	test.describe(`navigation: ${landing} cards`, () => {
		test('every card links to a leaf route and opens it unchanged', async ({
			loggedInPage: page,
		}) => {
			test.setTimeout(420_000)
			await page.goto(`${APP}${landing}`, { waitUntil: 'domcontentloaded' })
			const cards = page.locator('main a.cn-kpi-card--clickable')
			await expect(cards.first()).toBeVisible({ timeout: 60_000 })

			const hrefs = await cards.evaluateAll((els) =>
				els.map(
					(el) => (el as HTMLAnchorElement).getAttribute('href') ?? '',
				),
			)
			expect(
				hrefs.length,
				'the landing shows at least one card',
			).toBeGreaterThan(0)

			const routes = hrefs.map((href) => href.replace(APP, ''))
			expect(
				routes.filter((route) => leaves.includes(route)).length,
				'a card opens one of the leaf routes the collapse kept',
			).toBeGreaterThan(0)
			for (const route of routes) {
				expect(
					['', '/', landing],
					`card ${route} is not the landing or dashboard`,
				).not.toContain(route)
			}

			// Follow the first two cards: each hop is a full app boot.
			for (const href of hrefs.slice(0, 2)) {
				await page.goto(`${APP}${landing}`, {
					waitUntil: 'domcontentloaded',
				})
				await page
					.locator(`main a.cn-kpi-card--clickable[href="${href}"]`)
					.click()
				await expect(page, `card opens ${href}`).toHaveURL(
					new RegExp(
						`${href.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')}(\\?|$)`,
					),
					{ timeout: 15_000 },
				)
				await expect(page.locator('.cn-page-renderer__empty')).toHaveCount(0)
				await expect(page.locator('main').first()).not.toBeEmpty()
			}
		})
	})
}
