/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Esdoornveen invites training companies with links, not a second sign-in
 * card (example-sets): on the home of the mbo set's portal a signed-out
 * visitor sees one dark sign-in card, "Mijn Esdoornveen", and "Voor
 * leerbedrijven" as a light card with the two links "Inloggen als
 * leerbedrijf" and "Leerbedrijf worden".
 *
 * Real site: `occ learniq:example-set:load mbo` with portaliq and the theme
 * app. Skips when the portal is not on the instance.
 *
 *     PLAYWRIGHT_BASE_URL=http://localhost:8095 npx playwright test example-set-mbo-esdoornveen-home
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-the-homes-mark-the-lead-photo-and-esdoornveen-invites-training-companies-with-links
 */

import type { Locator } from '@playwright/test'

import { expect, test } from '@playwright/test'

const SITE = '/index.php/apps/portaliq/site?portal=esdoornveen'

test.use({
	storageState: { cookies: [], origins: [] },
	viewport: { width: 1440, height: 1200 },
	locale: 'nl-NL',
})

/**
 * The relative luminance of the ground an element is painted on, 0 (black)
 * to 1 (white): its own background, else the first ancestor's that paints one.
 *
 * @param locator The element.
 */
async function groundLuminance(locator: Locator): Promise<number> {
	const colour = await locator.evaluate((element) => {
		for (let at: Element | null = element; at; at = at.parentElement) {
			const ground = getComputedStyle(at).backgroundColor
			if (!/^(rgba\(0, 0, 0, 0\)|transparent)$/.test(ground)) {
				return ground
			}
		}
		return 'rgb(255, 255, 255)'
	})
	const [r, g, b] = (colour.match(/[\d.]+/g) || []).map(Number).map((value) => {
		const channel = value / 255
		return channel <= 0.03928
			? channel / 12.92
			: ((channel + 0.055) / 1.055) ** 2.4
	})
	return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

test('Esdoornveen\'s home shows one dark sign-in card and "Voor leerbedrijven" as a light card with two links', async ({
	page,
}) => {
	// @e2e example-sets::esdoornveens-home
	const answer = await page.request.get(SITE)
	test.skip(
		!(await answer.text()).includes('Esdoornveen'),
		'the mbo example set is not loaded',
	)
	await page.goto(SITE)
	await expect(page.getByTestId('site-header')).toBeVisible()

	const signIn = page.locator('.nl-signin-card')
	await expect(signIn).toHaveCount(1)
	await expect(
		signIn.getByRole('heading', { name: 'Mijn Esdoornveen' }),
	).toBeVisible()
	await expect(signIn).toHaveClass(/nl-signin-card--inverse/)
	expect(await groundLuminance(signIn), 'the sign-in card is dark').toBeLessThan(
		0.2,
	)

	const companies = page.getByRole('heading', { name: 'Voor leerbedrijven' })
	await expect(companies).toBeVisible()
	const card = page.locator('.nl-link-list--card').filter({ has: companies })
	await expect(card).toHaveCount(1)
	expect(
		Number.parseFloat(
			await card.evaluate(
				(element) => getComputedStyle(element).borderTopWidth,
			),
		),
		'a bordered card',
	).toBeGreaterThan(0)
	expect(
		await groundLuminance(card),
		'the companies card is light',
	).toBeGreaterThan(0.7)
	await expect(card.getByRole('link')).toHaveText([
		'Inloggen als leerbedrijf',
		'Leerbedrijf worden',
	])
	await expect(card.locator('.nl-signin-card')).toHaveCount(0)
})
