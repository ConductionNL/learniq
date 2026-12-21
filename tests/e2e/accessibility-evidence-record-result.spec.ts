/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An accessibility owner records the result of one WCAG criterion from the
 * conformance table: the dialog sets the result, method, evidence link and
 * test date, and the row then shows them.
 *
 * The record is restored afterwards, so the seeded statement stays as it was.
 *
 * Covers:
 *   @e2e accessibility-evidence::an-owner-records-results
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'
const OR = '/index.php/apps/openregister/api/objects/learniq'
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const CRITERION = '1.4.3'

/** The stored result record of one criterion on the statement the page shows. */
async function storedResult(
	page: Page,
	criterion: string,
): Promise<Record<string, any> | null> {
	const statements = await page.request.get(
		`${OR}/accessibility-statement?_limit=1&lifecycle=published`,
		{ headers: HEADERS },
	)
	if (!statements.ok()) return null
	const statement = ((await statements.json()).results ?? [])[0]
	if (!statement) return null
	const resp = await page.request.get(
		`${OR}/accessibility-criterion-result?_limit=200&accessibilityStatementId=${statement.id}`,
		{ headers: HEADERS },
	)
	if (!resp.ok()) return null
	const rows: Array<Record<string, any>> = (await resp.json()).results ?? []
	return rows.find((r) => r.wcagCriterion === criterion) ?? null
}

test.describe('accessibility evidence: an owner records results', () => {
	test('setting 1.4.3 to pass with method and a report link shows pass, the date and the link', async ({
		loggedInPage: page,
	}) => {
		const original = await storedResult(page, CRITERION)
		test.skip(
			!original,
			'No stored result for 1.4.3 on the published statement of this instance.',
		)
		const before = original as Record<string, any>
		const link = `https://example.org/reports/contrast-${Date.now().toString(36)}`
		const method = 'axe and manual'
		const date = '2031-05-06'

		try {
			await page.goto(`${APP}/accessibility`)
			const row = page
				.locator('table.accessibility-statement__limitations')
				.last()
				.getByRole('row')
				.filter({ hasText: /^\s*1\.4\.3 / })
			await expect(row).toBeVisible({ timeout: 30_000 })

			await row
				.getByRole('button', { name: `Record the result of ${CRITERION}` })
				.click()
			const dialog = page.getByRole('dialog', {
				name: `Record the result of ${CRITERION}`,
			})
			await expect(dialog).toBeVisible()

			// Result: pass (the select is a combobox over the four results).
			await dialog.getByRole('combobox', { name: 'Result' }).click()
			await page.getByRole('option', { name: 'Pass', exact: true }).click()
			await dialog.getByLabel('Method').fill(method)
			await dialog.getByLabel('Evidence reference').fill(link)
			await dialog.getByLabel('Tested on').fill(date)
			await dialog.getByRole('button', { name: 'Save result' }).click()
			await expect(dialog).toBeHidden({ timeout: 30_000 })

			// The row shows pass, the method, the date and the link.
			await expect(row.getByRole('cell').nth(2)).toHaveText('Pass')
			await expect(row.getByRole('cell').nth(3)).toHaveText(method)
			await expect(row.getByRole('cell').nth(5)).toHaveText(date)
			const evidence = row.getByRole('link', {
				name: `Evidence for ${CRITERION}`,
			})
			await expect(evidence).toHaveAttribute('href', link)

			// And it is what the register now holds, not only what the page shows.
			const stored = await storedResult(page, CRITERION)
			expect(stored?.result).toBe('pass')
			expect(stored?.method).toBe(method)
			expect(stored?.evidenceReference).toBe(link)
			expect(stored?.testedOn).toBe(date)
		} finally {
			const put = await page.request.put(
				`${OR}/accessibility-criterion-result/${before.id}`,
				{
					headers: HEADERS,
					data: Object.fromEntries(
						Object.entries(before).filter(([k]) => k !== '@self'),
					),
				},
			)
			expect(put.ok(), 'restore the seeded 1.4.3 result').toBeTruthy()
		}
	})
})
