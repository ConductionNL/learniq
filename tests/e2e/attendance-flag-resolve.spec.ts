/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Closing a reported attendance flag from its own page. A flag in `reported`
 * with no municipality feedback is refused with the guard's reason and stays
 * reported; once the compliance officer has recorded the MAS route it closes.
 *
 * Covers:
 *   @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-without-the-municipalitys-answer
 *   @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-after-the-municipality-answered
 */
import type { Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects'
// AttendanceFlagResolveGuard::DENIAL, word for word.
const DENIAL = "The municipality's answer to this report is not recorded yet, so the flag can not be closed. Record the MAS route first."

/**
 * Open a flag's page and run one lifecycle action from its header menu.
 *
 * @param page A signed-in page.
 * @param id The flag's uuid.
 * @param label The transition label, as the register declares it.
 */
async function runAction(page: Page, id: string, label: string): Promise<void> {
	await page.goto(`/index.php/apps/learniq/attendance/flags/${id}`)
	// The header menu lists the transitions only once the flag has loaded.
	await expect(page.getByText('Absence signal').first()).toBeVisible({ timeout: 60_000 })
	await page.waitForTimeout(1500)
	const menu = page.getByRole('main').getByRole('button', { name: 'Actions', exact: true }).first()
	await expect(menu).toBeVisible({ timeout: 60_000 })
	await menu.click()
	await page.getByRole('menuitem', { name: label }).click()
}

test.describe('close a reported attendance flag', () => {
	const fx = new LiveFixtures()
	let officer: TempUser
	let thresholdId = ''

	/**
	 * A new flag, taken up and reported, for a learner of this run.
	 *
	 * @param key A short word that keeps the flag apart.
	 * @return The flag's uuid.
	 */
	async function reportedFlag(key: string): Promise<string> {
		const id = await fx.object('attendance-flag', {
			learnerId: `resolve-${key}-${fx.run}`,
			attendanceThresholdId: thresholdId,
			windowStart: '2026-10-01',
			windowEnd: '2026-10-28',
			metricValue: 16,
			breachingRecordIds: [],
		})
		const admin = await fx.api()
		for (const action of ['startHandling', 'report']) {
			const res = await admin.post(`${OBJECTS}/${id}/transition`, { data: { action } })
			expect(res.status(), await res.text()).toBe(200)
		}
		return id
	}

	test.beforeAll(async () => {
		officer = await fx.user('officer', ['compliance-officers'])
		const [threshold] = await fx.find('attendance-threshold', {})
		expect(threshold, 'a seeded attendance threshold').toBeTruthy()
		thresholdId = String(threshold.id)
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-without-the-municipalitys-answer
	test('closing a reported flag without the municipality answer is refused', async ({ browser }) => {
		test.setTimeout(180_000)
		const flagId = await reportedFlag('open')
		expect((await fx.read('attendance-flag', flagId)).municipalityFeedback ?? null).toBeNull()

		const page = await signInAs(browser, officer)
		await runAction(page, flagId, 'Close')
		await expect(page.getByText(DENIAL).first()).toBeVisible({ timeout: 30_000 })
		expect((await fx.read('attendance-flag', flagId)).lifecycle).toBe('reported')
		await page.context().close()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-after-the-municipality-answered
	test('after the MAS route is recorded the flag closes', async ({ browser }) => {
		test.setTimeout(180_000)
		const flagId = await reportedFlag('answered')

		const page = await signInAs(browser, officer)
		await runAction(page, flagId, "Record the municipality's answer")
		const dialog = page.locator('[data-testid-modal="cn-transition-input-dialog"]')
		await expect(dialog).toBeVisible()
		await dialog.getByLabel('MAS route').fill('casusoverleg')
		await page.getByTestId('cn-transition-input-confirm').click()
		await expect
			.poll(async () => (await fx.read('attendance-flag', flagId)).municipalityFeedback?.masRoute, { timeout: 30_000 })
			.toBe('casusoverleg')

		await runAction(page, flagId, 'Close')
		await expect.poll(async () => (await fx.read('attendance-flag', flagId)).lifecycle, { timeout: 30_000 }).toBe('resolved')
		await page.context().close()
	})
})
