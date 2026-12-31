/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The attendance flags list filters on its lifecycle: with one flag open, one
 * in handling and one resolved, the "Open" quick filter lists only the open
 * one.
 *
 * Covers:
 *   @e2e attendance::filter-on-open-flags
 */
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const FLAGS = '/index.php/apps/learniq/attendance/flags'
const OBJECTS = '/index.php/apps/openregister/api/objects'

test.describe('attendance flags list: filter on its lifecycle', () => {
	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e attendance::filter-on-open-flags
	test('the Open filter lists only the open flags', async ({ page }) => {
		test.setTimeout(300_000)
		const [threshold] = await fx.find('attendance-threshold', {})
		expect(threshold, 'a seeded attendance threshold').toBeTruthy()

		// One group per flag, so the Group column tells the three flags apart.
		const groups: Record<string, string> = {
			open: `Filter open ${fx.run}`,
			handling: `Filter handling ${fx.run}`,
			resolved: `Filter resolved ${fx.run}`,
		}
		const flags: Record<string, string> = {}
		for (const [key, name] of Object.entries(groups)) {
			const cohortId = await fx.object('cohort', {
				name,
				period: 'year',
				academicYear: '2026-2027',
				learnerIds: [],
				teacherIds: [],
			})
			flags[key] = await fx.object('attendance-flag', {
				learnerId: `filter-${key}-${fx.run}`,
				cohortId,
				attendanceThresholdId: String(threshold.id),
				windowStart: '2026-10-01',
				windowEnd: '2026-10-28',
				metricValue: 16,
				breachingRecordIds: [],
			})
		}

		const admin = await fx.api()
		for (const [key, action] of [
			['handling', 'startHandling'],
			['resolved', 'resolve'],
		]) {
			const res = await admin.post(`${OBJECTS}/${flags[key]}/transition`, {
				data: { action },
			})
			expect(res.status(), await res.text()).toBe(200)
		}
		expect((await fx.read('attendance-flag', flags.open)).lifecycle).toBe('open')
		expect((await fx.read('attendance-flag', flags.handling)).lifecycle).toBe(
			'in-handling',
		)
		expect((await fx.read('attendance-flag', flags.resolved)).lifecycle).toBe(
			'resolved',
		)

		await page.goto(FLAGS, { waitUntil: 'domcontentloaded' })
		// Control: unfiltered, all three are listed.
		for (const name of Object.values(groups)) {
			await expect(page.getByText(name)).toBeVisible({ timeout: 60_000 })
		}

		await page
			.locator('.cn-quick-filter-bar__tab')
			.filter({ hasText: /^Open\b/ })
			.click()
		await expect(page.getByText(groups.open)).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText(groups.handling)).toHaveCount(0)
		await expect(page.getByText(groups.resolved)).toHaveCount(0)
	})
})
