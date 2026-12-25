/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The grade impact page of one published grade (grading, requirement "A
 * teacher sees what one grade does to the final grade"): the page shows the
 * value, the weight, the points the grade contributes, the average of its
 * period and the current final grade.
 *
 * Covers:
 *   @e2e openspec/specs/grading/spec.md#scenario-a-teacher-opens-the-impact-of-one-grade
 *   @e2e openspec/specs/grading/spec.md#scenario-a-learner-tries-a-possible-next-mark
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('grade impact page', () => {
	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/grading/spec.md#scenario-a-teacher-opens-the-impact-of-one-grade
	test('a published 7.5 of weight 2 in period 2 shows its value, weight, points, period average and final grade', async ({
		loggedInPage: page,
	}) => {
		const learnerId = `lln-imp-${fx.run}`
		const scaleId = await fx.object('grade-scale', {
			name: `Schaal ${fx.run}`,
			kind: 'numeric',
			min: 1,
			max: 10,
		})
		const planId = await fx.object('curriculum-plan', {
			name: `Plan ${fx.run}`,
			kind: 'generic',
			formula: 'weighted-average',
			components: [
				{
					componentId: 'toets-a',
					label: `Toets A ${fx.run}`,
					weight: 2,
					period: '2',
					kind: 'assessment',
				},
			],
		})
		const cohortId = await fx.object('cohort', {
			name: `Klas ${fx.run}`,
			period: 'Q1',
			academicYear: '2030-2031',
			learnerIds: [learnerId],
		})
		const entryId = await fx.object('grade-entry', {
			learnerId,
			curriculumPlanId: planId,
			componentId: 'toets-a',
			gradeScaleId: scaleId,
			cohortId,
			sourceKind: 'manual',
			period: '2',
			weight: 2,
			value: 7.5,
			lifecycle: 'published',
		})
		await fx.object('final-grade', {
			learnerId,
			curriculumPlanId: planId,
			gradeScaleId: scaleId,
			value: 7.5,
			passed: true,
		})

		await page.goto(`${APP}/grades/entries/${entryId}/impact`)
		const impact = page.locator('.grade-impact')
		await expect(impact.getByText('Grade impact').first()).toBeVisible({
			timeout: 30_000,
		})

		const thisGrade = impact.locator('.grade-impact__dl-row')
		await expect(thisGrade.filter({ hasText: 'Value' }).first()).toContainText(
			'7.5',
		)
		await expect(
			thisGrade.filter({ hasText: 'Effective weight' }),
		).toContainText('2')
		// 7.5 x 2 = 15 points contributed.
		await expect(
			thisGrade.filter({ hasText: 'Points contributed' }),
		).toContainText('15')
		await expect(thisGrade.filter({ hasText: 'Period average' })).toContainText(
			'7.5',
		)
		await expect(
			thisGrade.filter({ hasText: 'Current final grade' }),
		).toContainText('7.5')
	})

	// @e2e openspec/specs/grading/spec.md#scenario-a-learner-tries-a-possible-next-mark
	test('a possible next mark of 7.0 with weight 2 on an average of 5.4 shows the new average and that it would pass, and saves nothing', async ({
		loggedInPage: page,
	}) => {
		const learnerId = `lln-fc-${fx.run}`
		const scaleId = await fx.object('grade-scale', {
			name: `Schaal fc ${fx.run}`,
			kind: 'numeric',
			min: 1,
			max: 10,
		})
		const planId = await fx.object('curriculum-plan', {
			name: `Plan fc ${fx.run}`,
			kind: 'generic',
			formula: 'weighted-average',
			components: [
				{
					componentId: 'toets-a',
					label: `Toets A ${fx.run}`,
					weight: 1,
					period: '2',
					kind: 'assessment',
				},
			],
		})
		const cohortId = await fx.object('cohort', {
			name: `Klas fc ${fx.run}`,
			period: 'Q1',
			academicYear: '2030-2031',
			learnerIds: [learnerId],
		})
		const entryId = await fx.object('grade-entry', {
			learnerId,
			curriculumPlanId: planId,
			componentId: 'toets-a',
			gradeScaleId: scaleId,
			cohortId,
			sourceKind: 'manual',
			period: '2',
			weight: 1,
			value: 5.4,
			lifecycle: 'published',
		})

		await page.goto(`${APP}/grades/entries/${entryId}/impact`)
		const forecast = page.locator('.grade-impact__forecast')
		await expect(forecast).toBeVisible({ timeout: 30_000 })
		await forecast.getByLabel('Possible next mark').fill('7.0')
		await forecast.getByLabel('Weight').fill('2')

		// (5.4 x 1 + 7.0 x 2) / 3 = 6.47: above the 5.5 pass mark.
		const rows = forecast.locator('.grade-impact__dl-row')
		await expect(rows.filter({ hasText: 'Average now' })).toContainText('5.4')
		await expect(
			rows.filter({ hasText: 'Average it would become' }),
		).toContainText(/6[.,]47/)
		await expect(rows.filter({ hasText: 'Pass status' })).toContainText(
			'Would pass',
		)

		// A forecast only: the learner still has the one stored grade.
		expect(await fx.find('grade-entry', { learnerId })).toHaveLength(1)
	})
})
