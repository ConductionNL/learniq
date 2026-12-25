/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin half of the role-gated "Book a conversation" menu item of the
 * dashboard spec: once an organisation has chosen what kind of school it is,
 * an administrator finds Book a conversation in the navigation (the item is
 * gated on a chosen segment other than the corporate default, and the admin
 * role is in every role-gated list) and opens it.
 *
 * Runs on the full structure (ci-seed.sh sets it). The seed's `corporate`
 * segment hides the school items, so the spec chooses `vo` first and puts the
 * seed's segment back afterwards, as the setup-wizard specs do.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { apiAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const SETUP = `${APP}/api/setup/config`

/**
 * Choose the kind of organisation.
 *
 * @param admin An admin API context.
 * @param segment The segment code to store.
 */
async function chooseSegment(admin: APIRequestContext, segment: string) {
	const saved = await admin.post(SETUP, {
		data: { segment },
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(saved.status(), await saved.text()).toBe(200)
}

test.describe('dashboard: Book a conversation for an admin', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	let admin: APIRequestContext

	test.beforeAll(async () => {
		admin = await apiAs(
			process.env.NC_ADMIN_USER ?? 'admin',
			process.env.NC_ADMIN_PASS ?? 'admin',
		)
		await chooseSegment(admin, 'vo')
	})

	test.afterAll(async () => {
		// Leave the kind of organisation as the seed chose it: the menus of
		// every other spec depend on it.
		await chooseSegment(admin, 'corporate')
		await admin.dispose()
	})

	// @e2e dashboard::admin-sees-book-conference-slots
	test('an admin finds Book a conversation in the navigation and opens it', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
		const nav = page.locator('[data-testid="cn-nav"]')
		await expect(nav).toBeVisible({ timeout: 60_000 })
		// The role-gated items load after the shell; fold every group open.
		await expect(
			nav.getByRole('button', { name: /open menu/i }).first(),
		).toBeVisible({ timeout: 60_000 })
		for (const toggle of await nav
			.getByRole('button', { name: /open menu/i })
			.all()) {
			await toggle.click({ timeout: 2_000 }).catch(() => {})
		}
		const book = nav.getByRole('link', {
			name: 'Book a conversation',
			exact: true,
		})
		await expect(book).toBeVisible({ timeout: 30_000 })
		await book.click()
		await expect(page).toHaveURL(/\/conferences\/book$/)
		await expect(
			page.getByRole('heading', {
				name: 'Book a parent-teacher conversation',
				level: 1,
			}),
		).toBeVisible({ timeout: 60_000 })
	})
})
