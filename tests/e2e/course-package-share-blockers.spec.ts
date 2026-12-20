/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The course package export screen names every licence reason that keeps a
 * course inside the school (course-management, sharing outside the school).
 *
 * A team lead picks a course, turns "Share outside the school" on, ticks both
 * confirmations and asks for the download; the screen lists the reason in
 * words and no package is downloaded.
 *
 * Runs as temporary users; they and every object are removed in afterAll.
 *
 * @e2e course-management::a-course-with-no-licence-is-refused
 * @e2e course-management::all-rights-reserved-is-refused
 * @e2e course-management::a-publisher-licensed-material-blocks-the-course
 * @spec openspec/specs/course-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Open the export screen, share the course and ask for the download.
 *
 * @param page A signed-in page.
 * @param course The course name.
 * @return Whether a file was downloaded.
 */
async function askForShare(page: Page, course: string): Promise<() => boolean> {
	await page.goto(`${APP}/course-packages/export`, {
		waitUntil: 'domcontentloaded',
	})
	const courseSelect = page.getByRole('combobox', { name: 'Course' })
	await expect(courseSelect).toBeVisible({ timeout: 60_000 })
	await courseSelect.click()
	await page.keyboard.type(course)
	await page.getByRole('option').filter({ hasText: course }).first().click()
	await page.getByText('Share outside the school', { exact: true }).click()
	await page
		.getByText('This package holds no pupil names', { exact: false })
		.click()
	await page
		.getByText('The school may share everything in it', { exact: false })
		.click()

	let downloaded = false
	page.on('download', () => {
		downloaded = true
	})
	await page.getByRole('button', { name: 'Download', exact: true }).click()
	await expect(
		page.getByText('This course may not leave the school yet:'),
	).toBeVisible({ timeout: 60_000 })
	return () => downloaded
}

/**
 * The listed reasons.
 *
 * @param page A signed-in page.
 * @return The reason items.
 */
function reasons(page: Page) {
	return page.locator('.export-request__blockers li')
}

test.describe('course package export: a licence that keeps the course in the school is named', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('a course with an author and no licence is told to set one', async ({
		browser,
	}) => {
		const course = `Geschiedenis havo 4 ${fx.run}`
		await fx.object('course', {
			code: `GSH4-${fx.run}`,
			name: course,
			level: 'vo',
			language: 'nl',
			author: 'Docent Voorbeeld',
		})
		const teacher = await fx.user('teacher-nolicence', ['team-leads'])
		const page = await signInAs(browser, teacher)
		try {
			const downloaded = await askForShare(page, course)
			await expect(reasons(page)).toHaveCount(1)
			await expect(reasons(page).first()).toHaveText(
				'Set a licence on the course first.',
			)
			expect(downloaded()).toBe(false)
		} finally {
			await page.close()
		}
	})

	test('a course held under all rights reserved is told to choose an open licence', async ({
		browser,
	}) => {
		const course = `Aardrijkskunde havo 4 ${fx.run}`
		await fx.object('course', {
			code: `AKH4-${fx.run}`,
			name: course,
			level: 'vo',
			language: 'nl',
			author: 'Docent Voorbeeld',
			license: 'all-rights-reserved',
		})
		const teacher = await fx.user('teacher-closed', ['team-leads'])
		const page = await signInAs(browser, teacher)
		try {
			const downloaded = await askForShare(page, course)
			await expect(reasons(page)).toHaveCount(1)
			await expect(reasons(page).first()).toHaveText(
				'The course licence does not allow sharing. Choose an open licence.',
			)
			expect(downloaded()).toBe(false)
		} finally {
			await page.close()
		}
	})

	test('an openly licensed course with a publisher-licensed material names that material', async ({
		browser,
	}) => {
		const course = `Biologie havo 4 ${fx.run}`
		const material = `Werkboek hoofdstuk 3 ${fx.run}`
		const courseId = await fx.object('course', {
			code: `BIH4-${fx.run}`,
			name: course,
			level: 'vo',
			language: 'nl',
			author: 'Docent Voorbeeld',
			license: 'CC-BY-SA-4.0',
		})
		await fx.object('material', {
			courseId,
			title: material,
			kind: 'link',
			url: 'https://uitgeverij.example.org/werkboek-3',
			license: '© Uitgeverij Voorbeeld',
		})
		const teacher = await fx.user('teacher-publisher', ['team-leads'])
		const page = await signInAs(browser, teacher)
		try {
			const downloaded = await askForShare(page, course)
			await expect(reasons(page)).toHaveCount(1)
			await expect(reasons(page).first()).toHaveText(
				`Material ${material} has a licence that does not allow sharing.`,
			)
			expect(downloaded()).toBe(false)
		} finally {
			await page.close()
		}
	})
})
