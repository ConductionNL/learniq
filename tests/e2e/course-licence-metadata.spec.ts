/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A course's licence and sharing metadata (course-management).
 *
 * A teacher opens the course form, sets the licence "CC BY-SA 4.0", the
 * author, the subject and the education levels HAVO and VWO, saves, and the
 * stored course holds all four values. A Dutch-language user opens the same
 * form and the licence "All rights reserved" reads "Alle rechten voorbehouden".
 *
 * Runs as admin; every object is removed in afterAll and the admin's language
 * is put back.
 *
 * @e2e course-management::a-teacher-marks-a-course-as-openly-licensed
 * @e2e course-management::a-dutch-teacher-picks-a-licence
 * @spec openspec/specs/course-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Set the signed-in admin's language; the page reads it on the next load.
 *
 * @param page The admin's page.
 * @param lang The language code.
 */
async function setLanguage(page: Page, lang: string): Promise<void> {
	const res = await page.request.put('/ocs/v2.php/cloud/users/admin?format=json', {
		headers: { 'OCS-APIRequest': 'true' },
		form: { key: 'language', value: lang },
	})
	expect(res.ok()).toBeTruthy()
}

test.describe('course-management: licence metadata in the course form', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('the licence, author, subject and education levels entered in the form are stored', async ({
		loggedInPage: page,
	}) => {
		const name = `Rekenen havo ${fx.run}`
		const courseId = await fx.object('course', {
			code: `REK-${fx.run}`,
			name,
			level: 'vo',
			language: 'nl',
		})
		await page.goto(`${APP}/courses/${courseId}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByRole('heading', { name }).first()).toBeVisible({
			timeout: 60_000,
		})
		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible()

		await dialog.getByLabel(/^Author/).fill('Sectie wiskunde, OSG De Vaart')
		await dialog.getByLabel(/^Subject/).fill('Rekenen/wiskunde')
		await dialog.getByRole('combobox', { name: 'Licence (optional)' }).click()
		await page.getByRole('option', { name: /^CC BY-SA 4\.0/ }).click()
		const levels = dialog.getByRole('combobox', {
			name: 'Education levels (optional)',
		})
		await levels.click()
		await page.getByRole('option', { name: 'HAVO', exact: true }).click()
		await levels.click()
		await page.getByRole('option', { name: 'VWO', exact: true }).click()
		await page.keyboard.press('Escape')
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(async () => (await fx.read('course', courseId)).license, {
				timeout: 30_000,
			})
			.toBe('CC-BY-SA-4.0')
		const stored = await fx.read('course', courseId)
		expect(stored.author).toBe('Sectie wiskunde, OSG De Vaart')
		expect(stored.subject).toBe('Rekenen/wiskunde')
		expect([...(stored.educationalLevels as string[])].sort()).toEqual([
			'havo',
			'vwo',
		])
	})

	test('a Dutch user reads "All rights reserved" as "Alle rechten voorbehouden" in the licence picker', async ({
		loggedInPage: page,
	}) => {
		const name = `Engels vwo ${fx.run}`
		const courseId = await fx.object('course', {
			code: `ENG-${fx.run}`,
			name,
			level: 'vo',
			language: 'nl',
		})
		await setLanguage(page, 'nl')
		try {
			await page.goto(`${APP}/courses/${courseId}`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(page.getByRole('heading', { name }).first()).toBeVisible({
				timeout: 60_000,
			})
			await page
				.getByRole('button', { name: 'Bewerken', exact: true })
				.first()
				.click()
			const dialog = page.getByRole('dialog')
			await expect(dialog).toBeVisible()
			await dialog.locator('#cn-form-license').click()
			await expect(
				page.getByRole('option', {
					name: 'Alle rechten voorbehouden',
					exact: true,
				}),
			).toHaveCount(1, { timeout: 30_000 })
			await expect(
				page.getByRole('option', {
					name: 'All rights reserved',
					exact: true,
				}),
			).toHaveCount(0)
		} finally {
			await setLanguage(page, 'en')
		}
	})
})
