/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A course's way into the catalogue, and its Dutch name (course-management).
 *
 * A new course "Excel basis" open for sign-up stays in `draft` and a learner
 * searching the catalogue does not find it. The admin publishes it from the
 * course page (More, Publish): it is `published` and the learner finds it.
 * On another course "Working at height" the admin enters the Dutch name
 * "Werken op hoogte" in the course form and saves: both names are stored.
 *
 * Runs as admin plus a temporary learner; every object and the user are
 * removed in afterAll.
 *
 * @e2e course-management::a-new-course-stays-out-of-sight-until-it-is-published
 * @e2e course-management::publishing-makes-the-course-available
 * @e2e course-management::a-teacher-gives-a-course-its-dutch-name
 * @spec openspec/specs/course-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Search the catalogue for a name and return the matching cards.
 *
 * @param page The learner's page.
 * @param name The course name.
 * @return The card locator.
 */
async function searchCatalogue(page: Page, name: string) {
	await page.goto(`${APP}/catalogue`, { waitUntil: 'domcontentloaded' })
	await page.getByLabel('Search courses').fill(name)
	await page.getByRole('button', { name: 'Search', exact: true }).click()
	return page.locator('.course-catalogue__card', { hasText: name })
}

test.describe('course-management: draft until published, and a Dutch name', () => {
	test.describe.configure({ mode: 'serial', timeout: 300_000 })

	const fx = new LiveFixtures()
	const excel = `Excel basis ${fx.run}`
	const control = `Word vervolg ${fx.run}`

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('a new course is out of the catalogue in draft, and in it once published', async ({
		browser,
		loggedInPage: page,
	}) => {
		const courseId = await fx.object('course', {
			code: `EXB-${fx.run}`,
			name: excel,
			level: 'corporate',
			language: 'nl',
			selfEnrolment: 'open',
		})
		// CoursePublishGuard wants a published lesson.
		await fx.object('lesson', {
			courseId,
			name: `Les 1 ${fx.run}`,
			order: 1,
			contentType: 'text',
			lifecycle: 'published',
		})
		expect((await fx.read('course', courseId)).lifecycle).toBe('draft')
		await fx.object('course', {
			code: `WVV-${fx.run}`,
			name: control,
			level: 'corporate',
			language: 'nl',
			selfEnrolment: 'open',
			lifecycle: 'published',
		})

		const learner = await fx.user('learner', ['learners'])
		await fx.object('learner-profile', { ncUserId: learner.id })
		const learnerPage = await signInAs(browser, learner)
		try {
			// Draft: the learner does not find it, while a published control
			// course of this run, found by the same search, is listed.
			await searchCatalogue(learnerPage, fx.run)
			await expect(
				learnerPage.locator('.course-catalogue__card', { hasText: control }),
			).toHaveCount(1, { timeout: 60_000 })
			await expect(
				learnerPage.locator('.course-catalogue__card', { hasText: excel }),
			).toHaveCount(0)

			// The admin publishes it from the course page.
			await page.goto(`${APP}/courses/${courseId}`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(
				page.getByRole('heading', { name: excel }).first(),
			).toBeVisible({ timeout: 60_000 })
			await page
				.getByRole('button', { name: 'More', exact: true })
				.first()
				.click()
			await page
				.getByRole('menuitem', { name: 'Publish', exact: true })
				.click()
			const confirm = page
				.getByRole('dialog')
				.getByRole('button', { name: /^Publish$/ })
			if (await confirm.isVisible({ timeout: 5_000 }).catch(() => false)) {
				await confirm.click()
			}
			await expect
				.poll(async () => (await fx.read('course', courseId)).lifecycle, {
					timeout: 30_000,
				})
				.toBe('published')

			// Published: the learner finds it.
			const cards = await searchCatalogue(learnerPage, excel)
			await expect(cards).toHaveCount(1, { timeout: 60_000 })
		} finally {
			await learnerPage.close()
		}
	})

	test('the Dutch name entered in the course form is stored next to the English name', async ({
		loggedInPage: page,
	}) => {
		const courseId = await fx.object('course', {
			code: `WAH-${fx.run}`,
			name: `Working at height ${fx.run}`,
			level: 'corporate',
			language: 'en',
		})
		await page.goto(`${APP}/courses/${courseId}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(
			page
				.getByRole('heading', { name: `Working at height ${fx.run}` })
				.first(),
		).toBeVisible({ timeout: 60_000 })
		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog')
		await dialog.getByLabel(/Course Name \(Dutch\)/).fill('Werken op hoogte')
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(async () => (await fx.read('course', courseId)).name_nl, {
				timeout: 30_000,
			})
			.toBe('Werken op hoogte')
		expect((await fx.read('course', courseId)).name).toBe(
			`Working at height ${fx.run}`,
		)
	})
})
