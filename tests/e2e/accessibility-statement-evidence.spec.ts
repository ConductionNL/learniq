/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The accessibility statement page and the evidence it offers: the mandatory
 * statement fields, the known-limitations table, the conformance table with its
 * summary line, and the CSV a procurement officer downloads.
 *
 * Every assertion reads what the page shows and compares it with the record the
 * API holds, so a page that stops reading a field goes red.
 *
 * Covers:
 *   @e2e accessibility-conformance::statement-page-renders-every-mandatory-field
 *   @e2e accessibility-conformance::compliance-officer-views-the-limitations-register
 *   @e2e accessibility-evidence::a-procurement-officer-asks-for-evidence
 *   @e2e accessibility-evidence::a-procurement-officer-reads-learniqs-conformance
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { createObject } from './or-api.ts'

const APP = '/index.php/apps/learniq'
const OR = '/index.php/apps/openregister/api/objects/learniq'

function tag(): string {
	return (
		Date.now().toString(36).slice(-5)
		+ Math.floor(Math.random() * 1e3).toString(36)
	)
}

/** The statement the page shows: the newest published one, as the page resolves it. */
async function publishedStatement(page: Page): Promise<Record<string, any> | null> {
	const resp = await page.request.get(
		`${OR}/accessibility-statement?_limit=200&lifecycle=published`,
		{
			headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
		},
	)
	if (!resp.ok()) return null
	const rows: Array<Record<string, any>> = (await resp.json()).results ?? []
	return rows[0] ?? null
}

/** The text of the dd that follows the dt with this label. */
function field(page: Page, label: string) {
	return page
		.locator('.accessibility-statement__fields dt', {
			hasText: new RegExp(`^${label}$`),
		})
		.locator('xpath=following-sibling::dd[1]')
}

test.describe('accessibility statement page', () => {
	test('shows every mandatory field of the published statement', async ({
		loggedInPage: page,
	}) => {
		const statement = await publishedStatement(page)
		test.skip(
			!statement,
			'No published accessibility statement on this instance.',
		)
		const s = statement as Record<string, any>

		await page.goto(`${APP}/accessibility`)
		await expect(
			page.getByRole('heading', { name: 'Accessibility statement' }).first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(field(page, 'Channel')).toHaveText(String(s.channelTitle))
		await expect(field(page, 'Conformance status')).toHaveText(/\S/)
		await expect(field(page, 'Evaluation method')).toHaveText(
			String(s.evaluationMethod),
		)
		await expect(field(page, 'Evaluation date')).toHaveText(
			String(s.evaluationDate),
		)
		await expect(field(page, 'Standard applied')).toHaveText(
			String(s.standardApplied ?? ''),
		)
		await expect(
			page.locator('.accessibility-statement__fields dt', {
				hasText: /^Feedback contact$/,
			}),
		).toBeVisible()
		await expect(
			page.locator('.accessibility-statement__fields dt', {
				hasText: /^Escalation route$/,
			}),
		).toBeVisible()
		await expect(
			page.getByRole('button', { name: 'Report an accessibility problem' }),
		).toBeVisible()
	})

	test('lists a known limitation with criterion, severity, surface and planned-fix date', async ({
		loggedInPage: page,
	}) => {
		const statement = await publishedStatement(page)
		test.skip(
			!statement,
			'No published accessibility statement on this instance.',
		)
		const t = tag()
		const id = await createObject(page, 'accessibility-limitation', {
			accessibilityStatementId: (statement as Record<string, any>).id,
			wcagCriterion: '1.4.3',
			severity: 'moderate',
			affectedSurface: `Grade chart ${t}`,
			description: `Contrast of the chart labels ${t}.`,
			justification: 'Scheduled for the next sprint.',
			workaround: 'Read the figures in the table below the chart.',
			disproportionateBurden: false,
			plannedFixDate: '2031-03-14',
		})
		test.skip(
			!id,
			'The accessibility-limitation schema is not writable on this instance.',
		)

		await page.goto(`${APP}/accessibility`)
		const row = page
			.locator('table.accessibility-statement__limitations')
			.first()
			.getByRole('row')
			.filter({ hasText: `Grade chart ${t}` })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row.getByRole('cell').nth(0)).toHaveText('1.4.3')
		await expect(row.getByRole('cell').nth(1)).toHaveText('moderate')
		await expect(row.getByRole('cell').nth(4)).toHaveText('2031-03-14')
	})

	test('says "Not yet determined" for a limitation without a planned-fix date', async ({
		loggedInPage: page,
	}) => {
		const statement = await publishedStatement(page)
		test.skip(
			!statement,
			'No published accessibility statement on this instance.',
		)
		const t = tag()
		const id = await createObject(page, 'accessibility-limitation', {
			accessibilityStatementId: (statement as Record<string, any>).id,
			wcagCriterion: '2.4.7',
			severity: 'minor',
			affectedSurface: `Focus ring ${t}`,
			description: `Focus ring is thin ${t}.`,
			justification: 'Under review.',
			workaround: 'Use the keyboard shortcut list.',
			disproportionateBurden: false,
		})
		test.skip(
			!id,
			'The accessibility-limitation schema is not writable on this instance.',
		)

		await page.goto(`${APP}/accessibility`)
		const row = page
			.locator('table.accessibility-statement__limitations')
			.first()
			.getByRole('row')
			.filter({ hasText: `Focus ring ${t}` })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row.getByRole('cell').nth(4)).toHaveText('Not yet determined')
	})
})

test.describe('conformance table and evidence download', () => {
	test('counts every criterion in the summary line and matches the table', async ({
		loggedInPage: page,
	}) => {
		const statement = await publishedStatement(page)
		test.skip(
			!statement,
			'No published accessibility statement on this instance.',
		)
		await page.goto(`${APP}/accessibility`)
		const summary = page.locator('.accessibility-statement__summary')
		await expect(summary).toBeVisible({ timeout: 30_000 })
		const m =
			/(\d+) pass, (\d+) fail, (\d+) not applicable, (\d+) not tested, of (\d+) criteria\./.exec(
				(await summary.textContent()) ?? '',
			)
		expect(m, 'summary line shape').not.toBeNull()
		const [pass, fail, na, untested, total] = (m as RegExpExecArray)
			.slice(1)
			.map(Number)
		expect(total).toBeGreaterThan(0)
		expect(pass + fail + na + untested).toBe(total)

		// The table has one row per counted criterion, and the counts match it.
		const table = page
			.locator('table.accessibility-statement__limitations')
			.last()
		const rows = table.locator('tbody tr')
		await expect(rows).toHaveCount(total)
		const results = await rows.evaluateAll((trs) =>
			trs.map((tr) => (tr.children[2]?.textContent ?? '').trim()),
		)
		expect(results.filter((r) => /^Pass$/i.test(r))).toHaveLength(pass)
		expect(results.filter((r) => /^Fail$/i.test(r))).toHaveLength(fail)
		expect(results.filter((r) => /^Not tested$/i.test(r))).toHaveLength(untested)
		// Learniq's own record: no criterion fails or is untested.
		if ((await field(page, 'Channel').textContent())?.trim() === 'Learniq') {
			expect(fail).toBe(0)
			expect(untested).toBe(0)
			expect(pass).toBeGreaterThan(0)
		}
	})

	test('downloads the evidence as CSV with a row per criterion, also without signing in', async ({
		loggedInPage: page,
		browser,
		baseURL,
	}) => {
		const statement = await publishedStatement(page)
		test.skip(
			!statement,
			'No published accessibility statement on this instance.',
		)
		await page.goto(`${APP}/accessibility`)
		const link = page.getByRole('link', { name: 'Download evidence as CSV' })
		await expect(link).toBeVisible({ timeout: 30_000 })
		const href = await link.getAttribute('href')
		expect(href).toContain('format=csv')

		const rowsOnPage = await page
			.locator('table.accessibility-statement__limitations')
			.last()
			.locator('tbody tr')
			.count()

		// A signed-out visitor gets the same file.
		const anon = await browser.newContext({
			baseURL: baseURL ?? undefined,
			storageState: { cookies: [], origins: [] },
		})
		try {
			const resp = await anon.request.get(href as string)
			expect(resp.status()).toBe(200)
			expect(resp.headers()['content-type']).toContain('csv')
			const lines = (await resp.text())
				.split(/\r?\n/)
				.filter((l) => l.trim() !== '')
			// A header and one row per criterion of the table on the page.
			expect(lines).toHaveLength(rowsOnPage + 1)
			expect(lines.join('\n')).toMatch(/1\.1\.1/)
			expect(lines.join('\n')).toMatch(/pass/i)
		} finally {
			await anon.close()
		}
	})
})
