/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The school's segment setting of the nextcloud-app spec: an administrator
 * opens the App settings page, finds the one settings record with its
 * Segment, and picks another segment, which is still there after a reload.
 *
 * Runs as the admin against the seeded instance (ci-seed.sh records the
 * segment); the original segment is put back in a finally block.
 *
 * @spec openspec/specs/nextcloud-app/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Open the settings record from the App settings list.
 *
 * @param page A signed-in admin page.
 */
async function openSettingsRecord(page: Page) {
	await page.goto(`${APP}/settings/learniq`, { waitUntil: 'domcontentloaded' })
	const row = page.locator('tbody tr').first()
	await expect(row).toBeVisible({ timeout: 60_000 })
	await row.click()
	await expect(page).toHaveURL(/\/settings\/learniq\/[0-9a-f-]{36}/)
	await expect(page.getByRole('button', { name: 'Edit Segment' })).toBeVisible({
		timeout: 60_000,
	})
}

/**
 * Pick a segment in the record's data widget.
 *
 * @param page A page on the settings record.
 * @param label The segment as the select names it.
 */
async function chooseSegment(page: Page, label: string) {
	await page.getByRole('button', { name: 'Edit Segment' }).click()
	await page.getByRole('combobox', { name: 'Segment' }).click()
	await page.getByRole('option', { name: label }).click()
}

test.describe('nextcloud-app: the segment setting', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	// @e2e nextcloud-app::an-administrator-opens-the-segment-setting
	test('an administrator opens the segment setting on the App settings page', async ({
		loggedInPage: page,
	}) => {
		await openSettingsRecord(page)
		const widget = page.locator('.cn-object-data-widget__grid').first()
		await expect(widget.getByText('Segment', { exact: true })).toBeVisible()
		await expect(widget.getByText('Set By', { exact: true })).toBeVisible()
		await expect(widget.getByText('Set At', { exact: true })).toBeVisible()
	})

	// @e2e nextcloud-app::an-administrator-records-the-schools-segment
	test('an administrator records the school segment and it persists', async ({
		loggedInPage: page,
	}) => {
		await openSettingsRecord(page)
		const original = (
			await page.locator('.cn-object-data-widget__cell').first().innerText()
		)
			.replace(/^Segment\s*/, '')
			.replace(/\s*Edit Segment\s*$/, '')
			.trim()
		try {
			await chooseSegment(page, 'Primary school')
			await expect(
				page
					.locator('.cn-object-data-widget__grid')
					.first()
					.getByText('Primary school'),
			).toBeVisible()
			await page.reload({ waitUntil: 'domcontentloaded' })
			await expect(
				page
					.locator('.cn-object-data-widget__grid')
					.first()
					.getByText('Primary school'),
			).toBeVisible({ timeout: 60_000 })
		} finally {
			await page.goto(`${APP}/settings/learniq`, {
				waitUntil: 'domcontentloaded',
			})
			await page.locator('tbody tr').first().click()
			await expect(
				page.getByRole('button', { name: 'Edit Segment' }),
			).toBeVisible({ timeout: 60_000 })
			await chooseSegment(page, original || 'Company')
			await expect(
				page
					.locator('.cn-object-data-widget__grid')
					.first()
					.getByText(original || 'Company'),
			).toBeVisible()
		}
	})
})
