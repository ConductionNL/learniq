/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Loading the primary school set with the Load button on its card in the
 * setup wizard: the answer names how many objects the po descriptor carries
 * (counted from the file on disk here), and the set's own rows are then in
 * OpenRegister, so it was the po descriptor that was imported.
 *
 * A first load of the po set takes a few minutes on a small instance; a
 * second load in the same week writes nothing and answers quickly, with the
 * same count.
 *
 * Covers:
 *   @e2e openspec/specs/example-sets/spec.md#scenario-loading-the-primary-school-set
 */

import type { Page } from '@playwright/test'

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'
const PO_FILE = join(__dirname, '..', '..', 'lib', 'Settings', 'profiles', 'po.json')

/** A credential the po set ships, and only the po set. */
const PO_CREDENTIAL = 'ee010025-0000-4000-8000-000000000001'

/** How many objects the shipped po descriptor carries. */
function poObjects(): number {
	const data = JSON.parse(readFileSync(PO_FILE, 'utf8'))
	const objects: Record<string, unknown[]> =
		data['x-openregister'].seedData.objects
	return Object.values(objects).reduce((sum, rows) => sum + rows.length, 0)
}

/** One authenticated GET from inside the logged-in page. */
async function status(page: Page, url: string): Promise<number> {
	return await page.evaluate(async (url) => {
		const res = await fetch(url, {
			headers: {
				requesttoken: (window as any).OC?.requestToken || '',
				'OCS-APIREQUEST': 'true',
			},
		})
		return res.status
	}, url)
}

test.describe('the Load button on the primary school card', () => {
	test.setTimeout(15 * 60_000)

	test('imports the po set and answers with its object count', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/?setup=example-set`, {
			waitUntil: 'domcontentloaded',
		})
		const wizard = page
			.getByRole('dialog')
			.filter({ has: page.locator('.cn-stepper__item') })
		await expect(wizard).toBeVisible({ timeout: 30_000 })
		await expect(
			wizard.locator('[data-step-id="example-set"][aria-current="step"]'),
		).toBeVisible()

		const card = wizard.locator('.cn-choice-cards__cell').filter({
			has: page.locator('input.cn-choice-cards__input[value="po"]'),
		})
		await expect(card).toHaveCount(1)

		const loaded = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& res.url().includes('/api/setup/action/load-example-set'),
			{ timeout: 14 * 60_000 },
		)
		await card.getByTestId('cn-setup-load-dataset').click()
		const answer = await (await loaded).json()

		const count = poObjects()
		expect(answer.success, JSON.stringify(answer)).toBe(true)
		expect(answer.objects).toBe(count)
		expect(answer.skipped).toBe(0)

		const result = card.getByTestId('cn-setup-load-result')
		await expect(result).toHaveText(`Imported ${count} example object(s).`, {
			timeout: 30_000,
		})
		await expect(result).toHaveClass(/cn-setup-load-result--success/)

		// The rows that arrived are the po set's own.
		expect(
			await status(
				page,
				`/index.php/apps/openregister/api/objects/learniq/credential/${PO_CREDENTIAL}`,
			),
		).toBe(200)
	})
})
