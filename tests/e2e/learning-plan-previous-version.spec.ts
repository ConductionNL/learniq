/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A coordinator opens version 2 of a learning plan and follows "Replaces" in
 * its versions panel: version 1 opens with its own goals and support measures,
 * not those of version 2.
 *
 * Covers:
 *   @e2e openspec/specs/learning-plan/spec.md#scenario-a-coordinator-opens-the-previous-version-of-a-plan
 */
import { randomUUID } from 'node:crypto'
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('a learning plan opens its previous version', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('"Replaces" opens version 1 with its own goals and measures', async ({
		loggedInPage: page,
	}) => {
		// @e2e learning-plan::a-coordinator-opens-the-previous-version-of-a-plan
		const learnerId = randomUUID()
		const periodOne = `Schooljaar 2025 ${fx.run}`
		const periodTwo = `Schooljaar 2026 ${fx.run}`
		const first = await fx.object('learning-plan', {
			learnerId,
			kind: 'opp',
			coordinatorId: 'admin',
			period: periodOne,
			version: 1,
			goals: [{ goalId: 'g1', description: `Leest vloeiend ${fx.run}` }],
			supportMeasures: [
				{ measureId: 'm1', description: `Extra leestijd ${fx.run}` },
			],
		})
		const second = await fx.object('learning-plan', {
			learnerId,
			kind: 'opp',
			coordinatorId: 'admin',
			period: periodTwo,
			version: 2,
			supersedesId: first,
			goals: [{ goalId: 'g2', description: `Rekent tot 100 ${fx.run}` }],
			supportMeasures: [
				{ measureId: 'm2', description: `Rekenhulp ${fx.run}` },
			],
		})

		await page.goto(`${APP}/learning-plans/${second}`)
		await expect(page.getByText(`Rekent tot 100 ${fx.run}`)).toBeVisible({
			timeout: 60_000,
		})
		await page.getByRole('link', { name: periodOne }).click()

		await expect(page).toHaveURL(new RegExp(`/learning-plans/${first}`))
		await expect(page.getByText(`Leest vloeiend ${fx.run}`)).toBeVisible({
			timeout: 60_000,
		})
		await expect(page.getByText(`Extra leestijd ${fx.run}`)).toBeVisible()
		await expect(page.getByText(`Rekent tot 100 ${fx.run}`)).toHaveCount(0)
	})
})
