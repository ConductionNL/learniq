/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The course marketplace: who may publish, and how an administrator connects
 * the registry (course-management).
 *
 * A team lead who shares a course on the export screen is offered "Publish to
 * the course marketplace"; a teacher in `instructors` only is not. The
 * administrator enters a registry address, register and token on the admin
 * settings page, saves, and the section then says a token is set without
 * showing it; an address with another scheme is refused and not stored.
 *
 * Runs as admin plus temporary users; every object and user is removed in
 * afterAll and the registry connection is cleared again.
 *
 * @e2e course-management::a-team-lead-opens-the-export-screen
 * @e2e course-management::an-administrator-connects-a-registry
 * @e2e course-management::a-malformed-address-is-refused
 * @spec openspec/specs/course-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const REGISTRY_API = `${APP}/api/admin/store-registry`
const SETTINGS = '/index.php/settings/admin/learniq'

/**
 * Open the export screen and turn "Share outside the school" on for a course.
 *
 * @param page A signed-in page.
 * @param course The course name.
 */
async function openShare(page: Page, course: string): Promise<void> {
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

test.describe('course marketplace: publishing rights and the registry connection', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		const api = await fx.api()
		await api
			.put(REGISTRY_API, {
				headers: {
					'OCS-APIRequest': 'true',
					'Content-Type': 'application/json',
				},
				data: { url: '', register: '', clearToken: true },
			})
			.catch(() => null)
		await fx.teardown()
	})

	test('a team lead who shares a course is offered the marketplace, a teacher is not', async ({
		browser,
	}) => {
		const course = `Frans havo 4 ${fx.run}`
		await fx.object('course', {
			code: `FRH4-${fx.run}`,
			name: course,
			level: 'vo',
			language: 'nl',
			author: 'Docent Voorbeeld',
			license: 'CC-BY-SA-4.0',
		})
		const lead = await fx.user('lead', ['team-leads'])
		const leadPage = await signInAs(browser, lead)
		try {
			await openShare(leadPage, course)
			await expect(
				leadPage.getByRole('button', {
					name: 'Publish to the course marketplace',
				}),
			).toBeVisible()
		} finally {
			await leadPage.close()
		}

		const teacher = await fx.user('teacher', ['instructors'])
		const teacherPage = await signInAs(browser, teacher)
		try {
			await teacherPage.goto(`${APP}/course-packages/export`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(
				teacherPage.getByRole('combobox', { name: 'Course' }),
			).toBeVisible({ timeout: 60_000 })
			await expect(
				teacherPage.getByRole('button', {
					name: 'Publish to the course marketplace',
				}),
			).toHaveCount(0)
		} finally {
			await teacherPage.close()
		}
	})

	test('an administrator connects a registry and the section reports a token without showing it', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${SETTINGS}#store`, { waitUntil: 'domcontentloaded' })
		const url = page.getByTestId('store-registry-url')
		await expect(url).toBeVisible({ timeout: 60_000 })
		await url.fill('https://store.example.nl')
		await page.getByLabel('Register', { exact: true }).fill('learniq')
		await page.getByLabel('Token', { exact: true }).fill('YOUR_TOKEN_HERE')
		await page.getByRole('button', { name: 'Save', exact: true }).last().click()

		await expect(
			page.getByText('A token is set.', { exact: false }),
		).toBeVisible({ timeout: 30_000 })
		await page.reload()
		await expect(page.getByTestId('store-registry-url')).toHaveValue(
			'https://store.example.nl',
			{ timeout: 60_000 },
		)
		await expect(
			page.getByText('A token is set.', { exact: false }),
		).toBeVisible()
		await expect(page.locator('input[value="YOUR_TOKEN_HERE"]')).toHaveCount(0)
	})

	test('an address that is not http or https is refused and nothing is stored', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${SETTINGS}#store`, { waitUntil: 'domcontentloaded' })
		const url = page.getByTestId('store-registry-url')
		await expect(url).toHaveValue('https://store.example.nl', {
			timeout: 60_000,
		})
		await url.fill('ftp://store.example.nl')
		await page.getByRole('button', { name: 'Save', exact: true }).last().click()
		await expect(
			page
				.getByText(
					'The registry address must be a full http or https address.',
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await page.reload()
		await expect(page.getByTestId('store-registry-url')).toHaveValue(
			'https://store.example.nl',
			{ timeout: 60_000 },
		)
	})
})
