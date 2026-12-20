/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The course package export screen (course-management, sharing outside the
 * school and the course store).
 *
 * A team lead (a teacher in `team-leads`: the share action is granted to
 * admin and team-leads only, so a user in `instructors` alone is refused
 * before the gate runs) picks a course that has an open licence but no
 * author, turns "Share outside the school" on, ticks both confirmations and
 * asks for the download: the screen lists "Name the author on the course, so
 * others can credit them." and no package is downloaded.
 *
 * Runs as temporary users; they and every object are removed in afterAll.
 *
 * @e2e course-management::a-teacher-sees-why-sharing-is-refused
 * @spec openspec/specs/course-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Open the export screen, pick a course and turn sharing on.
 *
 * @param page A signed-in page.
 * @param course The course name.
 */
async function shareCourse(page: Page, course: string): Promise<void> {
	await page.goto(`${APP}/course-packages/export`, {
		waitUntil: 'domcontentloaded',
	})
	const courseSelect = page.getByRole('combobox', { name: 'Course' })
	await expect(courseSelect).toBeVisible({ timeout: 60_000 })
	await courseSelect.click()
	await page.keyboard.type(course)
	await page.getByRole('option').filter({ hasText: course }).first().click()
	await page.getByText('Share outside the school', { exact: true }).click()
	await expect(
		page.getByText('This package holds no pupil names', { exact: false }),
	).toBeVisible()
}

test.describe('course package export: a share refusal names its reason', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()
	const course = `Nederlands havo 4 ${fx.run}`

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('a teacher sharing a course without an author is told to name the author', async ({
		browser,
	}) => {
		await fx.object('course', {
			code: `NLH4-${fx.run}`,
			name: course,
			level: 'vo',
			language: 'nl',
			license: 'CC-BY-SA-4.0',
		})
		const teacher = await fx.user('teacher', ['team-leads'])
		const page = await signInAs(browser, teacher)
		try {
			await shareCourse(page, course)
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
			await expect(
				page.locator('.export-request__blockers li', {
					hasText:
						'Name the author on the course, so others can credit them.',
				}),
			).toHaveCount(1)
			expect(downloaded).toBe(false)
		} finally {
			await page.close()
		}
	})
})
