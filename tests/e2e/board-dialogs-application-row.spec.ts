/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A list row has a name (board-dialogs spec): the admissions list names an
 * application's row menu after the applicant's given and family name.
 *
 * Covers:
 *   @e2e openspec/specs/board-dialogs/spec.md#scenario-an-application-row
 */
import { randomUUID } from 'node:crypto'
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

test.describe('an application row in the admissions list', () => {
	const fx = new LiveFixtures()
	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/board-dialogs/spec.md#scenario-an-application-row
	test('its row menu is labelled with the applicant name', async ({ page }) => {
		test.setTimeout(300_000)
		const given = `Daan${fx.run}`
		await fx.object('admission', {
			applicantGivenName: given,
			applicantFamilyName: 'Visser',
			admissionsRoundId: randomUUID(),
			programmeId: randomUUID(),
			submittedAt: '2026-10-01T09:00:00+00:00',
		})

		await page.goto('/index.php/apps/learniq/admissions/applications')
		await expect(
			page.getByRole('heading', { name: 'Applications' }),
		).toBeVisible({
			timeout: 60_000,
		})
		const menu = page.getByRole('button', {
			name: `Actions for ${given} Visser`,
		})
		await expect(menu.first()).toBeVisible({ timeout: 60_000 })
	})
})
