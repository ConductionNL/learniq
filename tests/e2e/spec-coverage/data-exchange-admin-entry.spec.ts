/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Gate-19 e2e coverage: an administrator reaches the data exchange tooling, in
 * Dutch, from Admin Settings and from the Geavanceerd foldout.
 *
 * Covers:
 *   @e2e openspec/specs/data-exchange/spec.md#scenario-admin-settings-shows-a-gegevensuitwisseling-section
 *   @e2e openspec/specs/data-exchange/spec.md#scenario-an-administrator-reaches-uitwisselingen-from-geavanceerd
 *
 * @spec openspec/specs/data-exchange/spec.md
 */

import { expect, test } from '../fixtures.ts'
import { LiveFixtures } from '../live-fixtures.ts'

test.describe('data-exchange: an administrator finds the exchange tooling in Dutch', () => {
	test.describe.configure({ mode: 'serial' })

	const fx = new LiveFixtures()
	let originalLanguage = 'en'

	test.beforeAll(async () => {
		const api = await fx.api()
		const me = await api.get('/ocs/v2.php/cloud/user?format=json')
		originalLanguage = (await me.json())?.ocs?.data?.language || 'en'
		const res = await api.put('/ocs/v2.php/cloud/users/admin?format=json', {
			data: { key: 'language', value: 'nl' },
		})
		expect(res.ok(), await res.text()).toBe(true)
	})

	test.afterAll(async () => {
		const api = await fx.api()
		await api.put('/ocs/v2.php/cloud/users/admin?format=json', {
			data: { key: 'language', value: originalLanguage },
		})
		await fx.teardown()
	})

	// @e2e openspec/specs/data-exchange/spec.md#scenario-admin-settings-shows-a-gegevensuitwisseling-section
	test('admin-settings-shows-a-gegevensuitwisseling-section: the section links the jobs and the parent reviews', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await page.goto('/index.php/settings/admin/learniq')
		await page.getByRole('tab', { name: 'Gegevensuitwisseling' }).click()
		const section = page.locator('#section-data-exchange')
		await expect(section).toBeVisible({ timeout: 60_000 })
		await expect(
			section.getByRole('heading', { name: 'Gegevensuitwisseling' }),
		).toBeVisible()
		await expect(
			section.getByRole('button', { name: 'Uitwisselingstaken' }),
		).toBeVisible()
		await expect(
			section.getByRole('button', { name: 'Beoordelingen door ouders' }),
		).toBeVisible()

		await section.getByRole('button', { name: 'Uitwisselingstaken' }).click()
		await expect(page).toHaveURL(/\/apps\/learniq\/data-exchange\/jobs/, {
			timeout: 30_000,
		})
	})

	// @e2e openspec/specs/data-exchange/spec.md#scenario-an-administrator-reaches-uitwisselingen-from-geavanceerd
	test('an-administrator-reaches-uitwisselingen-from-geavanceerd: the foldout lists Uitwisselingen and it opens the jobs', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await page.goto('/index.php/apps/learniq/')
		const nav = page.locator('[data-testid="cn-nav"]')
		await expect(nav).toBeVisible({ timeout: 60_000 })
		const foldout = nav.locator('[data-testid="cn-nav-settings"]')
		await expect(foldout).toContainText('Geavanceerd')
		await foldout.click()
		const entry = nav.getByRole('link', { name: 'Uitwisselingen', exact: true })
		await expect(entry).toBeVisible({ timeout: 30_000 })
		await entry.click()
		await expect(page).toHaveURL(/\/apps\/learniq\/data-exchange\/jobs/, {
			timeout: 30_000,
		})
	})
})
