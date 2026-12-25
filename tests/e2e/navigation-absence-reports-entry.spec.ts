/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The absence-reports requirement of the navigation spec: every role that
 * reads absence reports reaches the list (`ExcuseRequests`,
 * `/attendance/excuses`) from the menu, and every other role does not.
 *
 * - A group teacher (primary role `instructor`) in a primary school finds
 *   "Absence reports" next to Attendance and it opens `/attendance/excuses`.
 * - A compliance officer finds it under Compliance.
 * - hr, team lead, learner and guardian users get no entry, and neither does
 *   the admin of a school that chose the `corporate` segment.
 *
 * The entry is hidden for the `corporate` segment that ci-seed.sh stores, so
 * the spec chooses `po` (primary school) first and puts the seed's segment
 * back afterwards, as the setup-wizard specs do. Runs as temporary users that
 * afterAll removes.
 *
 * @spec openspec/specs/navigation/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { apiAs, LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const SETUP = `${APP}/api/setup/config`
const EXCUSES = 'a[href$="/attendance/excuses"]'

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

/**
 * Open the app, wait for the navigation and unfold every group.
 *
 * @param page A signed-in page.
 * @return The navigation.
 */
async function openNav(page: Page): Promise<Locator> {
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	// The role-gated items load after the shell; wait for the dashboard link.
	await expect(nav.locator('a[href*="/apps/learniq"]').first()).toBeVisible({
		timeout: 60_000,
	})
	for (const toggle of await nav
		.getByRole('button', { name: /open menu/i })
		.all()) {
		await toggle.click({ timeout: 2_000 }).catch(() => {})
	}
	return nav
}

test.describe('navigation: absence reports in the menu', () => {
	test.describe.configure({ mode: 'serial', timeout: 300_000 })

	const fx = new LiveFixtures()
	let admin: APIRequestContext

	test.beforeAll(async () => {
		admin = await apiAs(
			process.env.NC_ADMIN_USER ?? 'admin',
			process.env.NC_ADMIN_PASS ?? 'admin',
		)
		await chooseSegment(admin, 'po')
	})

	test.afterAll(async () => {
		// Leave the kind of organisation as the seed chose it: the menus of
		// every other spec depend on it.
		await chooseSegment(admin, 'corporate')
		await admin.dispose()
		await fx.teardown()
	})

	// @e2e navigation::a-group-teacher-opens-the-absence-reports-from-the-menu
	test('a group teacher opens the absence reports from the menu', async ({
		browser,
	}) => {
		const user = await fx.user('teacher', ['instructors'])
		const page = await signInAs(browser, user)
		try {
			const nav = await openNav(page)
			// The attendance entry and the absence reports beside it.
			await expect(
				nav.getByRole('link', { name: 'Attendance', exact: true }),
			).toBeVisible()
			const entry = nav.locator(EXCUSES)
			await expect(entry).toHaveCount(1)
			await expect(entry).toHaveText(/Absence reports/)
			await entry.click()
			await expect(page).toHaveURL(/\/apps\/learniq\/attendance\/excuses$/)
			await expect(
				page.getByRole('heading', { name: /Excuse requests/i }).first(),
			).toBeVisible({ timeout: 60_000 })
		} finally {
			await page.context().close()
		}
	})

	// @e2e navigation::a-compliance-officer-finds-the-reports-under-compliance
	test('a compliance officer finds the absence reports under Compliance', async ({
		browser,
	}) => {
		const user = await fx.user('compliance', ['compliance-officers'])
		const page = await signInAs(browser, user)
		try {
			const nav = await openNav(page)
			const compliance = nav
				.getByRole('listitem')
				.filter({
					has: page.getByRole('link', { name: 'Compliance', exact: true }),
				})
				.first()
			await expect(compliance).toBeVisible()
			// Open the Compliance group, as the officer does.
			const unfold = compliance.getByRole('button', { name: /open menu/i })
			if ((await unfold.count()) > 0) {
				await unfold.first().click()
			}
			await expect(compliance.locator(EXCUSES)).toBeVisible()
			const entry = compliance.locator(EXCUSES)
			await expect(entry).toHaveCount(1)
			await expect(entry).toHaveText(/Absence reports/)
			// Offered once, and only there.
			await expect(nav.locator(EXCUSES)).toHaveCount(1)
		} finally {
			await page.context().close()
		}
	})

	// @e2e navigation::roles-without-read-access-get-no-entry
	test('roles without read access, and a corporate install, get no entry', async ({
		browser,
		loggedInPage: adminPage,
	}) => {
		const roles: Array<[string, string[]]> = [
			['hr', ['hr']],
			['teamlead', ['team-leads']],
			['learner', ['learners']],
			['guardian', ['guardians']],
		]
		for (const [role, groups] of roles) {
			const user = await fx.user(role, groups)
			const page = await signInAs(browser, user)
			try {
				const nav = await openNav(page)
				await expect(nav.locator(EXCUSES), role).toHaveCount(0)
			} finally {
				await page.context().close()
			}
		}

		// The admin reaches the list in a school, but not once the install
		// chose corporate.
		let nav = await openNav(adminPage)
		await expect(nav.locator(EXCUSES).first()).toBeVisible()
		await chooseSegment(admin, 'corporate')
		nav = await openNav(adminPage)
		await expect(nav.locator(EXCUSES)).toHaveCount(0)
	})
})
