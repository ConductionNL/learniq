/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The setup answer refuses what is not a known example set or segment: a path
 * in `example_profile` and an unknown `segment` both answer HTTP 400 and
 * leave the stored answers untouched.
 *
 * Covers:
 *   @e2e openspec/specs/example-sets/spec.md#scenario-a-path-in-the-answer-is-refused
 *   @e2e openspec/specs/example-sets/spec.md#scenario-an-unknown-segment-is-refused
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'
const API = '/apps/learniq/api/setup'

/** One authenticated JSON call from inside the logged-in page. */
async function api(
	page: Page,
	method: string,
	url: string,
	body?: unknown,
): Promise<{ status: number; json: any }> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const res = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken: (window as any).OC?.requestToken || '',
					'OCS-APIREQUEST': 'true',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			let json: any
			try {
				json = await res.json()
			} catch {
				json = null
			}
			return { status: res.status, json }
		},
		{ method, url, body },
	)
}

/** Open the app so `OC.requestToken` exists for api(). */
async function openApp(page: Page): Promise<void> {
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
	await page.waitForFunction(() => (window as any).OC?.requestToken, null, {
		timeout: 30_000,
	})
}

/** The wizard's stored answers as the status document reports them. */
async function status(page: Page): Promise<string> {
	const res = await api(page, 'GET', `${API}/status`)
	expect(res.status).toBe(200)
	return JSON.stringify(res.json)
}

test.describe('the setup answer refuses unknown values', () => {
	test('a path in the example set answer is refused and nothing changes', async ({
		loggedInPage: page,
	}) => {
		await openApp(page)
		const before = await status(page)
		const res = await api(page, 'POST', `${API}/config`, {
			example_profile: '../../config/config',
		})
		expect(res.status, JSON.stringify(res.json)).toBe(400)
		expect(await status(page)).toBe(before)
	})

	test('an unknown segment is refused and nothing is written', async ({
		loggedInPage: page,
	}) => {
		await openApp(page)
		const before = await status(page)
		const res = await api(page, 'POST', `${API}/config`, {
			segment: 'kindergarten',
		})
		expect(res.status, JSON.stringify(res.json)).toBe(400)
		expect(await status(page)).toBe(before)
	})
})
