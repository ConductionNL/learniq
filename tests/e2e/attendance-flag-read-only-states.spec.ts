/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What an attendance flag's own page does not offer (attendance spec): a closed
 * flag shows no lifecycle transition in its header.
 *
 * The check runs against an open flag first, where the same menu does offer
 * "Take up" and "Close", so it can only pass when the page really leaves the
 * transitions out.
 *
 * Not covered here: "The fields stay read only". The page has an Edit button
 * that opens a form with the flag's fields editable, for a compliance officer
 * too; that is a product gap against the spec, not a test to write.
 *
 * Covers:
 *   @e2e openspec/specs/attendance/spec.md#scenario-a-closed-flag-offers-nothing
 */
import type { Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects'
// The labels of the AttendanceFlag lifecycle transitions; the menu also holds Refresh, Documentation and so on.
const TRANSITIONS = /^(Take up|Mark as reported|Close|Record the municipality's answer)$/

/**
 * Open a flag's page and wait for it to show its lifecycle state.
 *
 * @param page A signed-in page.
 * @param id The flag's uuid.
 * @param state The state label the page shows.
 */
async function openFlagPage(page: Page, id: string, state: string): Promise<void> {
	await page.goto(`/index.php/apps/learniq/attendance/flags/${id}`)
	await expect(page.getByRole('main').getByText(state).first()).toBeVisible({
		timeout: 60_000,
	})
}

/**
 * The lifecycle transitions the page header menu offers.
 *
 * @param page A signed-in page.
 * @return The menu item names; empty when the page has no header menu.
 */
async function offeredTransitions(page: Page): Promise<string[]> {
	const menu = page
		.getByRole('main')
		.getByRole('button', { name: /^More$/ })
		.first()
	if ((await menu.count()) === 0) {
		return []
	}
	await menu.click()
	const items = await page.getByRole('menuitem').allInnerTexts()
	return items.filter((label) => TRANSITIONS.test(label))
}

test.describe('an attendance flag page offers only what the state allows', () => {
	const fx = new LiveFixtures()
	let mentor: TempUser
	let thresholdId = ''

	/**
	 * A new open flag for a learner of this run.
	 *
	 * @param key A short word that keeps the learner, and so the flag, apart.
	 * @return The flag's uuid.
	 */
	async function openFlag(key: string): Promise<string> {
		return fx.object('attendance-flag', {
			learnerId: `ro-${key}-${fx.run}`,
			attendanceThresholdId: thresholdId,
			windowStart: '2026-10-01',
			windowEnd: '2026-10-28',
			metricValue: 16,
			breachingRecordIds: [],
		})
	}

	test.beforeAll(async () => {
		mentor = await fx.user('mentor', ['instructors'])
		const [threshold] = await fx.find('attendance-threshold', {})
		expect(threshold, 'a seeded attendance threshold').toBeTruthy()
		thresholdId = String(threshold.id)
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-a-closed-flag-offers-nothing
	test('a closed flag shows no transition in its header', async ({ browser }) => {
		test.setTimeout(240_000)
		const open = await openFlag('control')
		const closed = await openFlag('closed')
		const admin = await fx.api()
		const res = await admin.post(`${OBJECTS}/${closed}/transition`, {
			data: { action: 'resolve' },
		})
		expect(res.status(), await res.text()).toBe(200)
		expect((await fx.read('attendance-flag', closed)).lifecycle).toBe('resolved')

		const page = await signInAs(browser, mentor)
		try {
			// Control: the open flag does offer its transitions.
			await openFlagPage(page, open, 'Open')
			const offered = await offeredTransitions(page)
			expect(offered.some((label) => /take up/i.test(label))).toBe(true)

			await openFlagPage(page, closed, 'Resolved')
			expect(await offeredTransitions(page)).toEqual([])
		} finally {
			await page.context().close()
		}
	})
})
