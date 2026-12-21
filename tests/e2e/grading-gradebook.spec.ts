/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The cohort gradebook: one grid of every learner and every plan component,
 * an average under each column, the empty-group message and the spread of the
 * marks shown before anything is published.
 *
 * Records are made through OpenRegister's object API; every assertion reads
 * the page a teacher sees.
 *
 * Covers:
 *   @e2e openspec/specs/grading/spec.md#scenario-the-gradebook-of-a-class
 *   @e2e openspec/specs/grading/spec.md#scenario-an-empty-group
 *   @e2e openspec/specs/grading/spec.md#scenario-the-preview-shows-the-spread-before-anything-is-published
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { createObject } from './or-api.ts'

const APP = '/index.php/apps/learniq'

function tag(): string {
	return (
		Date.now().toString(36).slice(-5)
		+ Math.floor(Math.random() * 1e3).toString(36)
	)
}

async function make(
	page: Page,
	slug: string,
	body: Record<string, unknown>,
): Promise<string> {
	const id = await createObject(page, slug, body)
	test.skip(!id, `The ${slug} schema is not writable on this instance.`)
	return id as string
}

/** A cohort, a two-component plan and a scale; returns their ids. */
async function setup(page: Page, learnerIds: string[]) {
	const t = tag()
	const scaleId = await make(page, 'grade-scale', {
		name: `Schaal ${t}`,
		kind: 'numeric',
		min: 1,
		max: 10,
	})
	const planId = await make(page, 'curriculum-plan', {
		name: `Plan ${t}`,
		kind: 'generic',
		formula: 'weighted-average',
		components: [
			{
				componentId: 'toets-a',
				label: `Toets A ${t}`,
				weight: 1,
				period: '1',
				kind: 'assessment',
			},
			{
				componentId: 'toets-b',
				label: `Toets B ${t}`,
				weight: 2,
				period: '1',
				kind: 'assessment',
			},
		],
	})
	const cohortId = await make(page, 'cohort', {
		name: `Klas ${t}`,
		period: 'Q1',
		academicYear: '2030-2031',
		learnerIds,
	})
	return { t, scaleId, planId, cohortId }
}

async function mark(
	page: Page,
	s: { scaleId: string; planId: string; cohortId: string },
	learnerId: string,
	componentId: string,
	value: number,
) {
	await make(page, 'grade-entry', {
		learnerId,
		curriculumPlanId: s.planId,
		componentId,
		gradeScaleId: s.scaleId,
		cohortId: s.cohortId,
		sourceKind: 'manual',
		value,
	})
}

test.describe('cohort gradebook', () => {
	test('shows a row per learner, a column per component and an average under each column', async ({
		loggedInPage: page,
	}) => {
		const t0 = tag()
		const l1 = `lln-a-${t0}`
		const l2 = `lln-b-${t0}`
		const s = await setup(page, [l1, l2])
		await mark(page, s, l1, 'toets-a', 6)
		await mark(page, s, l2, 'toets-a', 8)
		await mark(page, s, l1, 'toets-b', 5)
		await mark(page, s, l2, 'toets-b', 9)

		await page.goto(`${APP}/grades/cohort/${s.cohortId}/plan/${s.planId}`)
		const main = page.locator('#app-content-vue, #content, main').first()
		await expect(main.getByText(`Toets A ${s.t}`).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(main.getByText(`Toets B ${s.t}`).first()).toBeVisible()
		const table = main.getByRole('table').first()
		await expect(table.getByText(l1).first()).toBeVisible()
		await expect(table.getByText(l2).first()).toBeVisible()
		const rowA = table.getByRole('row').filter({ hasText: l1 })
		await expect(rowA).toContainText('6')
		await expect(rowA).toContainText('5')
		const rowB = table.getByRole('row').filter({ hasText: l2 })
		await expect(rowB).toContainText('8')
		await expect(rowB).toContainText('9')
		// The average row: (6+8)/2 = 7 and (5+9)/2 = 7 under the two columns.
		const avg = table.getByRole('row').filter({ hasText: /Average|Gemiddelde/ })
		await expect(avg).toContainText('7')
	})

	test('says so when the group has no learners', async ({
		loggedInPage: page,
	}) => {
		const s = await setup(page, [])
		await page.goto(`${APP}/grades/cohort/${s.cohortId}/plan/${s.planId}`)
		const main = page.locator('#app-content-vue, #content, main').first()
		await expect(
			main
				.getByText(
					/No learners in this group\.|Geen leerlingen in deze groep/,
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
	})

	test('previews the spread of the marks before publishing', async ({
		loggedInPage: page,
	}) => {
		const t0 = tag()
		const learners = [`lln-p1-${t0}`, `lln-p2-${t0}`, `lln-p3-${t0}`]
		const s = await setup(page, learners)
		await mark(page, s, learners[0], 'toets-a', 4)
		await mark(page, s, learners[1], 'toets-a', 7)
		await mark(page, s, learners[2], 'toets-a', 9)

		await page.goto(`${APP}/grades/cohort/${s.cohortId}/plan/${s.planId}`)
		const main = page.locator('#app-content-vue, #content, main').first()
		const stats = main.locator('.cohort-gradebook__stats')
		await expect(stats).toBeVisible({ timeout: 30_000 })
		await expect(
			stats
				.locator('div')
				.filter({ hasText: /^(Marks|Cijfers)/ })
				.locator('dd'),
		).toHaveText('3')
		await expect(
			stats
				.locator('div')
				.filter({ hasText: /^(Lowest|Laagste)/ })
				.locator('dd'),
		).toHaveText('4')
		await expect(
			stats
				.locator('div')
				.filter({ hasText: /^(Highest|Hoogste)/ })
				.locator('dd'),
		).toHaveText('9')
		await expect(main.locator('.cohort-gradebook__histogram')).toBeVisible()
		// Nothing is published yet by merely looking.
		await expect(main.getByText(/Publishing \d+ of \d+/)).toHaveCount(0)
	})
})
