/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What an attendance flag's page offers once it is closed: a resolved flag
 * shows a teacher no transition.
 *
 * Covers:
 *   @e2e openspec/specs/attendance/spec.md#scenario-a-closed-flag-offers-nothing
 */
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects'
const FLAG_PAGE = '/index.php/apps/learniq/attendance/flags'

test.describe('what an attendance flag page offers', () => {
	const fx = new LiveFixtures()
	let teacher: TempUser
	let thresholdId = ''

	/**
	 * Create a flag of this run.
	 *
	 * @param key A short word that keeps the learner apart.
	 * @return The flag's uuid.
	 */
	async function flag(key: string): Promise<string> {
		return fx.object('attendance-flag', {
			learnerId: `surf-${key}-${fx.run}`,
			attendanceThresholdId: thresholdId,
			windowStart: '2026-10-01',
			windowEnd: '2026-10-28',
			metricValue: 16,
			breachingRecordIds: [],
		})
	}

	test.beforeAll(async () => {
		teacher = await fx.user('surfteacher', ['instructors'])
		const [threshold] = await fx.find('attendance-threshold', {})
		expect(threshold, 'a seeded attendance threshold').toBeTruthy()
		thresholdId = String(threshold.id)
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-a-closed-flag-offers-nothing
	test('a resolved flag shows a teacher no transition', async ({ browser }) => {
		test.setTimeout(300_000)
		const open = await flag('closedopen')
		const closed = await flag('closed')
		const admin = await fx.api()
		const res = await admin.post(`${OBJECTS}/${closed}/transition`, {
			data: { action: 'resolve' },
		})
		expect(res.status(), await res.text()).toBe(200)
		expect((await fx.read('attendance-flag', closed)).lifecycle).toBe('resolved')

		const page = await signInAs(browser, teacher)

		// Control: an open flag does offer its transition in the header menu,
		// so an empty menu on the closed one is the lifecycle, not a page
		// that never loaded its actions.
		await page.goto(`${FLAG_PAGE}/${open}`)
		const main = page.getByRole('main')
		await expect(main.getByRole('tab', { name: 'Overview' })).toBeVisible({
			timeout: 60_000,
		})
		await page
			.getByRole('button', { name: /^(Actions|More)$/ })
			.first()
			.click()
		await expect(
			page.getByRole('menuitem', { name: 'Take up' }).first(),
		).toBeVisible({ timeout: 30_000 })
		await page.keyboard.press('Escape')

		await page.goto(`${FLAG_PAGE}/${closed}`)
		await expect(main.getByRole('tab', { name: 'Overview' })).toBeVisible({
			timeout: 60_000,
		})
		await expect(main.getByText('Resolved').first()).toBeVisible()
		for (const label of [
			'Take up',
			'Mark as reported',
			'Close',
			"Record the municipality's answer",
		]) {
			await expect(page.getByRole('menuitem', { name: label })).toHaveCount(0)
			await expect(
				page.getByRole('button', { name: label, exact: true }),
			).toHaveCount(0)
		}
		const menu = page.getByRole('button', { name: /^(Actions|More)$/ })
		if ((await menu.count()) > 0) {
			await menu.first().click()
			await expect(page.getByRole('menuitem')).toHaveCount(0)
		}
		await page.context().close()
	})
})
