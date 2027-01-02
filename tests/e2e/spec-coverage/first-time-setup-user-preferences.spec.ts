/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Gate-19 e2e coverage: the page carries the reader's stored preferences.
 *
 * Covers:
 *   @e2e openspec/specs/first-time-setup/spec.md#scenario-stored-preferences-travel-with-the-page
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

import { apiUrl } from '../base-url.ts'
import { expect, test } from '../fixtures.ts'

const PREFS = '/index.php/apps/learniq/api/preferences'
const HEADERS = { 'OCS-APIRequest': 'true' }
// The endpoint stores a key sanitised to [a-z0-9-], so the carried key drops the underscores.
const STORED = { cn_date_display: 'relative', cn_landing_page: 'ag-landing' }
const CARRIED = { cndatedisplay: 'relative', cnlandingpage: 'ag-landing' }

test.describe('first-time-setup: stored preferences travel with the page', () => {
	// @e2e openspec/specs/first-time-setup/spec.md#scenario-stored-preferences-travel-with-the-page
	test('stored-preferences-travel-with-the-page: initial state holds them and the shell does not ask the endpoint', async ({
		loggedInPage: page,
	}) => {
		test.setTimeout(120_000)
		for (const [key, value] of Object.entries(STORED)) {
			const saved = await page.request.put(apiUrl(`${PREFS}/${key}`), {
				headers: HEADERS,
				data: { value },
			})
			expect(saved.status()).toBe(200)
		}
		// A key never set must be absent from the carried values.
		await page.request.put(apiUrl(`${PREFS}/cn_menu_order`), {
			headers: HEADERS,
			data: { value: '' },
		})

		try {
			const reads: string[] = []
			page.on('request', (request) => {
				const url = new URL(request.url())
				if (
					request.method() === 'GET'
					&& url.pathname.includes('/api/preferences/')
				) {
					reads.push(url.pathname.split('/api/preferences/')[1])
				}
			})

			await page.goto('/index.php/apps/learniq/', {
				waitUntil: 'domcontentloaded',
			})
			await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
				timeout: 60_000,
			})

			const carried = await page.evaluate(() => {
				const el = document.getElementById(
					'initial-state-learniq-user_preferences',
				) as HTMLInputElement | null
				return el === null ? null : JSON.parse(atob(el.value))
			})
			expect(carried).not.toBeNull()
			expect(carried.values).toMatchObject(CARRIED)
			expect(carried.values).not.toHaveProperty('cnmenuorder')

			// The shell answers these reads from the page, not from the endpoint.
			await page.waitForTimeout(2_000)
			for (const key of [...Object.keys(STORED), ...Object.keys(CARRIED)]) {
				expect(reads, `GET /api/preferences/${key}`).not.toContain(key)
			}
		} finally {
			for (const key of Object.keys(STORED)) {
				await page.request.put(apiUrl(`${PREFS}/${key}`), {
					headers: HEADERS,
					data: { value: '' },
				})
			}
		}
	})
})
