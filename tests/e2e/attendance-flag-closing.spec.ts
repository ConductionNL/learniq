/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Closing a reported attendance flag (attendance spec, "A reported attendance
 * flag is not closed until the municipality's feedback is recorded"). A
 * coordinator who closes a reported flag with no MAS route is refused with the
 * reason, and the flag stays reported. Once the route is recorded the same
 * action closes it.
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
const DENIAL =
	"The municipality's answer to this report is not recorded yet, so the flag can not be closed. Record the MAS route first."

/**
 * Open a flag's page and run one lifecycle action from its header menu.
 *
 * @param page A signed-in page.
 * @param id The flag's uuid.
 * @param label The transition label, as the register declares it.
 */
async function runAction(page: Page, id: string, label: string): Promise<void> {
	// The transitions load after the page does; when the menu opens without
	// them (a slow first load), reload and open it again.
	for (let attempt = 0; attempt < 4; attempt++) {
		await page.goto(`/index.php/apps/learniq/attendance/flags/${id}`)
		await expect(
			page
				.getByRole('main')
				.getByRole('button', { name: /^(More|Actions)$/ })
				.first(),
		).toBeVisible({ timeout: 60_000 })
		// "Actions" on the tabbed look, "More" on the board look.
		for (const name of ['Actions', 'More']) {
			const menu = page.getByRole('button', { name, exact: true })
			if ((await menu.count()) === 0) {
				continue
			}
			await menu.first().click()
			const item = page.getByRole('menuitem', { name: label })
			const shown = await item
				.first()
				.waitFor({ state: 'visible', timeout: 10_000 })
				.then(() => true)
				.catch(() => false)
			if (shown) {
				await item.first().click()
				return
			}
			await page.keyboard.press('Escape')
		}
	}
	throw new Error(`no menu offers "${label}"`)
}

test.describe('closing a reported attendance flag', () => {
	const fx = new LiveFixtures()
	let officer: TempUser
	let thresholdId = ''

	/**
	 * A flag of this run that has been taken up and reported, with no job linked.
	 *
	 * @param key A short word that keeps the learner apart.
	 * @return The flag's uuid.
	 */
	async function reportedFlag(key: string): Promise<string> {
		const id = await fx.object('attendance-flag', {
			learnerId: `close-${key}-${fx.run}`,
			attendanceThresholdId: thresholdId,
			windowStart: '2026-10-01',
			windowEnd: '2026-10-28',
			metricValue: 16,
			breachingRecordIds: [],
		})
		const admin = await fx.api()
		for (const action of ['startHandling', 'report']) {
			const res = await admin.post(`${OBJECTS}/${id}/transition`, {
				data: { action },
			})
			expect(res.status(), await res.text()).toBe(200)
		}
		return id
	}

	test.beforeAll(async () => {
		officer = await fx.user('closer', ['compliance-officers'])
		const [threshold] = await fx.find('attendance-threshold', {})
		expect(threshold, 'a seeded attendance threshold').toBeTruthy()
		thresholdId = String(threshold.id)
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-without-the-municipalitys-answer
	test('closing without the municipality answer is refused and the flag stays reported', async ({
		browser,
	}) => {
		test.setTimeout(300_000)
		const flagId = await reportedFlag('noanswer')
		expect((await fx.read('attendance-flag', flagId)).lifecycle).toBe('reported')

		const page = await signInAs(browser, officer)
		await runAction(page, flagId, 'Close')
		await expect(page.getByText(DENIAL).first()).toBeVisible({ timeout: 30_000 })
		expect((await fx.read('attendance-flag', flagId)).lifecycle).toBe('reported')
		await page.context().close()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-after-the-municipality-answered
	test('after the MAS route is recorded the flag can be closed', async ({
		browser,
	}) => {
		test.setTimeout(300_000)
		const flagId = await reportedFlag('answered')

		const page = await signInAs(browser, officer)
		await runAction(page, flagId, "Record the municipality's answer")
		const dialog = page.locator(
			'[data-testid-modal="cn-transition-input-dialog"]',
		)
		await expect(dialog).toBeVisible()
		await dialog.getByLabel('MAS route').fill('casusoverleg')
		await page.getByTestId('cn-transition-input-confirm').click()
		await expect
			.poll(
				async () =>
					(await fx.read('attendance-flag', flagId)).municipalityFeedback
						?.masRoute,
				{ timeout: 30_000 },
			)
			.toBe('casusoverleg')

		await runAction(page, flagId, 'Close')
		await expect
			.poll(async () => (await fx.read('attendance-flag', flagId)).lifecycle, {
				timeout: 30_000,
			})
			.toBe('resolved')
		await page.context().close()
	})
})
