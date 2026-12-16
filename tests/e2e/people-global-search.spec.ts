/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The fast finder on the People dashboard (dashboard spec, "A fast-finder
 * widget on the People dashboard"): one name typed in the box finds a
 * learner, a staff member and a cohort, each under its own heading, and a
 * result reached with the keyboard opens its detail page.
 *
 * Seeds one learner, one staff member and one cohort sharing a name made for
 * this run, and removes them in afterAll.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * The result group under one heading of the fast finder.
 *
 * @param finder The fast finder widget.
 * @param heading The group heading.
 */
function group(finder: Locator, heading: string): Locator {
	return finder.locator('.learniq-global-search__group').filter({
		has: finder.page().getByRole('heading', { name: heading, exact: true }),
	})
}

/**
 * Open the People dashboard and type a term into the fast finder.
 *
 * @param page The signed-in page.
 * @param term What to type.
 * @return The fast finder widget.
 */
async function search(page: Page, term: string): Promise<Locator> {
	await page.goto(`${APP}/people`, { waitUntil: 'domcontentloaded' })
	const finder = page.locator('.learniq-global-search')
	const box = finder.getByRole('textbox', {
		name: 'Search learners, staff and cohorts',
	})
	await expect(box).toBeVisible({ timeout: 60_000 })
	await box.fill(term)
	return finder
}

test.describe('dashboard: the People fast finder', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const fx = new LiveFixtures()
	const name = `Vink${fx.run}`
	const ids: Record<string, string> = {}

	test.beforeAll(async () => {
		ids.learner = await fx.object('learner-profile', {
			ncUserId: `e2e-learner-${fx.run}`,
			givenName: name,
			familyName: 'Leerling',
			roles: ['learner'],
		})
		ids.staff = await fx.object('learner-profile', {
			ncUserId: `e2e-staff-${fx.run}`,
			givenName: name,
			familyName: 'Docent',
			roles: ['instructor'],
		})
		ids.cohort = await fx.object('cohort', {
			name: `${name} groep`,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: [],
			teacherIds: [],
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e dashboard::a-search-finds-a-learner-a-staff-member-and-a-cohort-in-one-box
	test('one name finds the learner, the staff member and the cohort, grouped, and Enter opens one', async ({
		page,
	}) => {
		const finder = await search(page, name)

		const learners = group(finder, 'Learners')
		const staff = group(finder, 'Staff')
		const cohorts = group(finder, 'Cohorts')
		await expect(
			learners.getByRole('link', { name: `${name} Leerling` }),
		).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			staff.getByRole('link', { name: `${name} Docent` }),
		).toBeVisible()
		await expect(
			cohorts.getByRole('link', { name: `${name} groep` }),
		).toBeVisible()
		// Each in its own group only.
		await expect(
			learners.getByRole('link', { name: `${name} Docent` }),
		).toHaveCount(0)
		await expect(
			staff.getByRole('link', { name: `${name} Leerling` }),
		).toHaveCount(0)

		// Keyboard: Tab reaches a result, Enter opens its detail page.
		const staffLink = staff.getByRole('link', { name: `${name} Docent` })
		await finder.getByRole('textbox').focus()
		let reached = false
		for (let i = 0; i < 20 && !reached; i++) {
			await page.keyboard.press('Tab')
			reached = await staffLink.evaluate(
				(el) =>
					el === document.activeElement
					|| el.contains(document.activeElement),
			)
		}
		expect(reached, 'Tab reaches the staff result').toBe(true)
		await page.keyboard.press('Enter')
		await expect(page).toHaveURL(new RegExp(`/learner-profiles/${ids.staff}$`), {
			timeout: 30_000,
		})

		// The cohort result opens the cohort.
		const again = await search(page, name)
		await group(again, 'Cohorts')
			.getByRole('link', { name: `${name} groep` })
			.click()
		await expect(page).toHaveURL(new RegExp(`/cohorts/${ids.cohort}$`), {
			timeout: 30_000,
		})
	})
})
