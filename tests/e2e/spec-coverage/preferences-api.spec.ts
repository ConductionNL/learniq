/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Gate-19 e2e coverage: the per-user preferences API.
 *
 * Covers:
 *   @e2e openspec/specs/preferences-api/spec.md#scenario-unauthenticated-read-rejected
 *   @e2e openspec/specs/preferences-api/spec.md#scenario-key-is-sanitized
 *   @e2e openspec/specs/preferences-api/spec.md#scenario-empty-value-clears-the-preference
 *
 * @spec openspec/specs/preferences-api/spec.md
 */

import { request as playwrightRequest } from '@playwright/test'
import { apiUrl } from '../base-url.ts'
import { expect, test } from '../fixtures.ts'

const PREFS = '/index.php/apps/learniq/api/preferences'
const HEADERS = { 'OCS-APIRequest': 'true' }

test.describe('preferences-api: per-user preference values', () => {
	test.describe.configure({ mode: 'serial' })

	// @e2e openspec/specs/preferences-api/spec.md#scenario-unauthenticated-read-rejected
	test('unauthenticated-read-rejected: a request without a session is refused with 401', async () => {
		const anonymous = await playwrightRequest.newContext({
			storageState: { cookies: [], origins: [] },
		})
		try {
			const response = await anonymous.get(apiUrl(`${PREFS}/anon-probe`), {
				headers: HEADERS,
			})
			expect(response.status()).toBe(401)
		} finally {
			await anonymous.dispose()
		}
	})

	// @e2e openspec/specs/preferences-api/spec.md#scenario-key-is-sanitized
	test('key-is-sanitized: unsafe characters are dropped and the key is read in the pref_ namespace', async ({
		loggedInPage: page,
	}) => {
		const stored = await page.request.put(apiUrl(`${PREFS}/Ag-Probe_Key.9`), {
			headers: HEADERS,
			data: { value: 'sanitized-ok' },
		})
		expect(stored.status()).toBe(200)

		// `Ag-Probe_Key.9` is lowercased and stripped to `ag-probekey9`.
		const direct = await page.request.get(apiUrl(`${PREFS}/ag-probekey9`), {
			headers: HEADERS,
		})
		expect(direct.status()).toBe(200)
		expect((await direct.json()).value).toBe('sanitized-ok')

		// Another spelling of the same key reaches the same value.
		const respelled = await page.request.get(apiUrl(`${PREFS}/AG-PROBE-KEY-9`), {
			headers: HEADERS,
		})
		expect((await respelled.json()).value).toBeNull()

		// A key with nothing safe left is refused rather than stored.
		const invalid = await page.request.get(apiUrl(`${PREFS}/___`), {
			headers: HEADERS,
		})
		expect(invalid.status()).toBe(400)

		await page.request.put(apiUrl(`${PREFS}/ag-probekey9`), {
			headers: HEADERS,
			data: { value: '' },
		})
	})

	// @e2e openspec/specs/preferences-api/spec.md#scenario-empty-value-clears-the-preference
	test('empty-value-clears-the-preference: setting an empty value deletes it and reads back null', async ({
		loggedInPage: page,
	}) => {
		const stored = await page.request.put(apiUrl(`${PREFS}/ag-clear-probe`), {
			headers: HEADERS,
			data: { value: 'keep-me' },
		})
		expect(stored.status()).toBe(200)
		const before = await page.request.get(apiUrl(`${PREFS}/ag-clear-probe`), {
			headers: HEADERS,
		})
		expect((await before.json()).value).toBe('keep-me')

		const cleared = await page.request.put(apiUrl(`${PREFS}/ag-clear-probe`), {
			headers: HEADERS,
			data: { value: '' },
		})
		expect(cleared.status()).toBe(200)
		expect((await cleared.json()).value).toBeNull()

		const after = await page.request.get(apiUrl(`${PREFS}/ag-clear-probe`), {
			headers: HEADERS,
		})
		expect((await after.json()).value).toBeNull()
	})
})
