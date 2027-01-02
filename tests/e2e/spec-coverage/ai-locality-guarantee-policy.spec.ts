/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Gate-19 e2e coverage: a school sets its AI locality policy.
 *
 * An admin opens the AI processing disclosure page, chooses the on-premises
 * tier and saves; OpenRegister then holds a SovereigntyPolicy object with
 * `policy: on-premises-only`. The test puts the school's policy back as it
 * found it.
 *
 * Covers:
 *   @e2e openspec/specs/ai-locality-guarantee/spec.md#scenario-a-school-sets-its-locality-policy
 *
 * @spec openspec/specs/ai-locality-guarantee/spec.md
 */

import { apiUrl } from '../base-url.ts'
import { expect, test } from '../fixtures.ts'

const POLICIES =
	'/index.php/apps/openregister/api/objects/learniq/sovereignty-policy'
const HEADERS = { 'OCS-APIRequest': 'true' }

test.describe('ai-locality-guarantee: a school sets its locality policy', () => {
	// @e2e openspec/specs/ai-locality-guarantee/spec.md#scenario-a-school-sets-its-locality-policy
	test('a-school-sets-its-locality-policy: choosing on-premises only and saving stores the policy', async ({
		loggedInPage: page,
	}) => {
		test.setTimeout(120_000)
		const before = await (
			await page.request.get(apiUrl(`${POLICIES}?_limit=5`), {
				headers: HEADERS,
			})
		).json()
		const existing = (before.results ?? [])[0] ?? null
		const priorPolicy = existing?.policy ?? null

		try {
			await page.goto('/index.php/apps/learniq/ai-processing-disclosure', {
				waitUntil: 'domcontentloaded',
			})
			const tier = page.getByRole('combobox', { name: 'Locality policy tier' })
			await expect(tier).toBeVisible({ timeout: 60_000 })
			await tier.click()
			await page
				.getByRole('option')
				.filter({ hasText: 'On-premises only' })
				.click()
			await page.getByRole('button', { name: 'Save policy' }).click()

			await expect
				.poll(
					async () => {
						const list = await (
							await page.request.get(apiUrl(`${POLICIES}?_limit=5`), {
								headers: HEADERS,
							})
						).json()
						return (list.results ?? [])[0]?.policy ?? null
					},
					{ timeout: 30_000 },
				)
				.toBe('on-premises-only')
		} finally {
			const list = await (
				await page.request.get(apiUrl(`${POLICIES}?_limit=5`), {
					headers: HEADERS,
				})
			).json()
			const current = (list.results ?? [])[0]
			if (current !== undefined) {
				if (priorPolicy === null) {
					await page.request.delete(apiUrl(`${POLICIES}/${current.id}`), {
						headers: HEADERS,
					})
				} else {
					await page.request.put(apiUrl(`${POLICIES}/${current.id}`), {
						headers: HEADERS,
						data: { ...current, policy: priorPolicy },
					})
				}
			}
		}
	})
})
