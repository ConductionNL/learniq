/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lists of the teaching dashboard (dashboard spec): a coordinator, who has
 * no group of their own, keeps the school-wide view, so the cohort list holds
 * every group of the school, not only groups that name them.
 *
 * Runs as a temporary coordinator that afterAll removes, with two cohorts the
 * ledger deletes again.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const TEACHING = '/index.php/apps/learniq/dashboards/teaching'

test.describe('dashboard: teaching lists for a coordinator', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()
	const run = Date.now().toString(36)
	const groupA = `Klas 7a ${run}`
	const groupB = `Klas 7b ${run}`

	test.beforeAll(async () => {
		// Neither group names the coordinator as a teacher.
		await fx.object('cohort', {
			name: groupA,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: [],
			teacherIds: [],
		})
		await fx.object('cohort', {
			name: groupB,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: [],
			teacherIds: [],
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e dashboard::a-coordinator-keeps-the-school-wide-view
	test('a coordinator sees every group of the school, also the ones that do not name them', async ({
		browser,
	}) => {
		const coordinator = await fx.user('coordinator-lists', ['coordinators'])
		const page = await signInAs(browser, coordinator)
		try {
			await page.goto(TEACHING, { waitUntil: 'domcontentloaded' })
			await expect(page.getByText(groupA)).toBeVisible({ timeout: 60_000 })
			await expect(page.getByText(groupB)).toBeVisible()
		} finally {
			await page.context().close()
		}
	})
})
