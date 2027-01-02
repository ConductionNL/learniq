/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Gate-19 e2e coverage: the API contract every endpoint meets.
 *
 * Covers:
 *   @e2e openspec/specs/api-contract/spec.md#scenario-a-successful-api-call-names-its-version
 *   @e2e openspec/specs/api-contract/spec.md#scenario-a-not-found-error-becomes-problem-details
 *   @e2e openspec/specs/api-contract/spec.md#scenario-anyone-can-read-the-api-description
 *   @e2e openspec/specs/api-contract/spec.md#scenario-an-unversioned-path-names-its-successor
 *   @e2e openspec/specs/api-contract/spec.md#scenario-the-versioned-path-answers-the-same-request
 *   @e2e openspec/specs/api-contract/spec.md#scenario-a-protocol-path-is-left-alone
 *
 * @spec openspec/specs/api-contract/spec.md
 */

import { request as playwrightRequest } from '@playwright/test'
import { apiUrl } from '../base-url.ts'
import { expect, test } from '../fixtures.ts'

const API = '/index.php/apps/learniq/api'
const HEADERS = { 'OCS-APIRequest': 'true' }

test.describe('api-contract: versioning, problem details and the OpenAPI document', () => {
	// @e2e openspec/specs/api-contract/spec.md#scenario-a-successful-api-call-names-its-version
	test('a-successful-api-call-names-its-version: the response carries API-Version', async ({
		loggedInPage: page,
	}) => {
		const response = await page.request.get(apiUrl(`${API}/v1/settings`), {
			headers: HEADERS,
		})
		expect(response.status()).toBe(200)
		const version = response.headers()['api-version']
		expect(version).toMatch(/^\d+\.\d+\.\d+/)

		// The version named is the one the published document describes.
		const document = await page.request.get(apiUrl(`${API}/v1/openapi.json`))
		expect((await document.json()).info.version).toBe(version)
	})

	// @e2e openspec/specs/api-contract/spec.md#scenario-a-not-found-error-becomes-problem-details
	test('a-not-found-error-becomes-problem-details: a 404 leaves as application/problem+json', async ({
		loggedInPage: page,
	}) => {
		const response = await page.request.get(
			apiUrl(`${API}/v1/credentials/no-such-credential/europass`),
			{ headers: HEADERS },
		)
		expect(response.status()).toBe(404)
		expect(response.headers()['content-type']).toContain(
			'application/problem+json',
		)
		expect(await response.json()).toEqual({
			type: 'about:blank',
			title: 'Not Found',
			status: 404,
			detail: 'not_found',
			error: 'not_found',
		})
	})

	// @e2e openspec/specs/api-contract/spec.md#scenario-anyone-can-read-the-api-description
	test('anyone-can-read-the-api-description: the OpenAPI document is public with open CORS', async () => {
		const anonymous = await playwrightRequest.newContext({
			storageState: { cookies: [], origins: [] },
		})
		try {
			const response = await anonymous.get(apiUrl(`${API}/v1/openapi.json`))
			expect(response.status()).toBe(200)
			expect(response.headers()['access-control-allow-origin']).toBe('*')
			const document = await response.json()
			expect(document.openapi).toMatch(/^3\./)
			expect(document.paths).toBeTruthy()
		} finally {
			await anonymous.dispose()
		}
	})

	// @e2e openspec/specs/api-contract/spec.md#scenario-an-unversioned-path-names-its-successor
	test('an-unversioned-path-names-its-successor: the old path answers and points at /api/v1', async ({
		loggedInPage: page,
	}) => {
		const response = await page.request.get(apiUrl(`${API}/settings`), {
			headers: HEADERS,
		})
		expect(response.status()).toBe(200)
		expect(response.headers().deprecation).toMatch(/^@\d+$/)
		expect(response.headers().link).toBe(
			`<${API}/v1/settings>; rel="successor-version"`,
		)
	})

	// @e2e openspec/specs/api-contract/spec.md#scenario-the-versioned-path-answers-the-same-request
	test('the-versioned-path-answers-the-same-request: /api/v1 returns the same body without Deprecation', async ({
		loggedInPage: page,
	}) => {
		const old = await page.request.get(apiUrl(`${API}/settings`), {
			headers: HEADERS,
		})
		const versioned = await page.request.get(apiUrl(`${API}/v1/settings`), {
			headers: HEADERS,
		})
		expect(versioned.status()).toBe(200)
		expect(versioned.headers().deprecation).toBeUndefined()
		expect(await versioned.json()).toEqual(await old.json())
	})

	// @e2e openspec/specs/api-contract/spec.md#scenario-a-protocol-path-is-left-alone
	test('a-protocol-path-is-left-alone: an xAPI path keeps its own error body and headers', async () => {
		const anonymous = await playwrightRequest.newContext({
			storageState: { cookies: [], origins: [] },
		})
		try {
			const response = await anonymous.post(apiUrl(`${API}/lrs/statements`), {
				headers: HEADERS,
				data: {},
			})
			expect(response.status()).toBe(401)
			expect(response.headers()['content-type']).toContain('application/json')
			expect(response.headers()['content-type']).not.toContain('problem+json')
			expect(await response.json()).toEqual({ error: 'Not authenticated' })
			expect(response.headers()['api-version']).toBeUndefined()
			expect(response.headers().deprecation).toBeUndefined()
		} finally {
			await anonymous.dispose()
		}
	})
})
