/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The AI surface of the app shell (ai-surface): Learniq ships no assistant of
 * its own. There is no Assistant menu entry, no /assistant chat page and no
 * "Open AI chat" button on any page.
 *
 * Covers:
 *   @e2e openspec/specs/ai-surface/spec.md#scenario-assistant-menu-entry-is-absent
 *   @e2e openspec/specs/ai-surface/spec.md#scenario-assistant-chat-page-is-absent
 *   @e2e openspec/specs/ai-surface/spec.md#scenario-no-open-ai-chat-fab-is-rendered
 */

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('no assistant of its own', () => {
	// @e2e openspec/specs/ai-surface/spec.md#scenario-assistant-menu-entry-is-absent
	test('the main navigation has no Assistant entry', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/`)
		const nav = page.getByRole('navigation', { name: 'Main navigation' })
		// Liveness control: the menu rendered, so the absence is a decision.
		await expect(
			nav.getByRole('link', { name: 'Learning', exact: true }),
		).toBeVisible({
			timeout: 30_000,
		})
		// Open every group so nested entries are in the tree too.
		const toggles = nav.getByRole('button', { name: 'Open menu' })
		for (let i = (await toggles.count()) - 1; i >= 0; i--) {
			await toggles.nth(i).click()
		}
		await expect(nav.getByRole('link', { name: /assistant/i })).toHaveCount(0)
		await expect(
			nav.getByRole('link', { name: 'Curriculum coverage', exact: true }),
		).toBeVisible()
		await expect(nav.locator('a[href*="/assistant"]')).toHaveCount(0)
	})

	// @e2e openspec/specs/ai-surface/spec.md#scenario-assistant-chat-page-is-absent
	test('the /assistant route renders no chat page', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/assistant`)
		const nav = page.getByRole('navigation', { name: 'Main navigation' })
		await expect(
			nav.getByRole('link', { name: 'Learning', exact: true }),
		).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByRole('heading', { name: /assistant/i })).toHaveCount(
			0,
		)
		await expect(
			page.getByRole('textbox', { name: /message|ask|chat/i }),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/ai-surface/spec.md#scenario-no-open-ai-chat-fab-is-rendered
	for (const route of ['/', '/reports', '/curriculum/coverage']) {
		test(`no "Open AI chat" button on ${route}`, async ({
			loggedInPage: page,
		}) => {
			await page.goto(`${APP}${route}`)
			await expect(
				page
					.getByRole('navigation', { name: 'Main navigation' })
					.getByRole('link', {
						name: 'Learning',
						exact: true,
					}),
			).toBeVisible({ timeout: 30_000 })
			await expect(
				page.getByRole('button', { name: /open ai chat/i }),
			).toHaveCount(0)
			await expect(page.getByText(/open ai chat/i)).toHaveCount(0)
		})
	}
})
