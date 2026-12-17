/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The visibility window of a published grade (grading, requirement "A grade
 * becomes visible at a scheduled time"): a grade whose `visibleFrom` a teacher
 * set to "right now" shows on its impact page as published at once, while the
 * same grade with a window that opens tomorrow shows as scheduled.
 *
 * Covers:
 *   @e2e openspec/specs/grading/spec.md#scenario-teacher-overrides-the-default-visibility-window
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('grade visibility window', () => {
	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	/** A published 7.5 on a one-component plan, with the given visibleFrom. */
	async function publishedEntry(
		suffix: string,
		visibleFrom: string,
	): Promise<string> {
		const learnerId = `lln-vis-${suffix}-${fx.run}`
		const scaleId = await fx.object('grade-scale', {
			name: `Schaal ${suffix} ${fx.run}`,
			kind: 'numeric',
			min: 1,
			max: 10,
		})
		const planId = await fx.object('curriculum-plan', {
			name: `Plan ${suffix} ${fx.run}`,
			kind: 'generic',
			formula: 'weighted-average',
			components: [
				{
					componentId: 'toets-a',
					label: `Toets A ${fx.run}`,
					weight: 1,
					period: '1',
					kind: 'assessment',
				},
			],
		})
		const cohortId = await fx.object('cohort', {
			name: `Klas ${suffix} ${fx.run}`,
			period: 'Q1',
			academicYear: '2030-2031',
			learnerIds: [learnerId],
		})
		return fx.object('grade-entry', {
			learnerId,
			curriculumPlanId: planId,
			componentId: 'toets-a',
			gradeScaleId: scaleId,
			cohortId,
			sourceKind: 'manual',
			period: '1',
			weight: 1,
			value: 7.5,
			lifecycle: 'published',
			visibleFrom,
		})
	}

	// @e2e openspec/specs/grading/spec.md#scenario-teacher-overrides-the-default-visibility-window
	test('a grade published with visibleFrom set to now shows as published, not scheduled', async ({
		loggedInPage: page,
	}) => {
		const entryId = await publishedEntry(
			'now',
			new Date(Date.now() - 60_000).toISOString(),
		)

		await page.goto(`${APP}/grades/entries/${entryId}/impact`)
		const badge = page.locator('.grade-impact__lifecycle-badge')
		await expect(badge).toBeVisible({ timeout: 30_000 })
		await expect(badge).toHaveText('published')
		await expect(badge).not.toHaveClass(/--scheduled/)
		await expect(page.getByText('Visible to the learner from')).toHaveCount(0)
	})

	// The control: the same grade with a window that opens tomorrow is held back.
	test('the same grade with a visibleFrom tomorrow shows as scheduled with its date', async ({
		loggedInPage: page,
	}) => {
		const entryId = await publishedEntry(
			'later',
			new Date(Date.now() + 86_400_000).toISOString(),
		)

		await page.goto(`${APP}/grades/entries/${entryId}/impact`)
		const badge = page.locator('.grade-impact__lifecycle-badge')
		await expect(badge).toBeVisible({ timeout: 30_000 })
		await expect(badge).toHaveText('scheduled')
		await expect(page.getByText('Visible to the learner from')).toBeVisible()
	})
})
