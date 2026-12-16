/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage: the curriculum coverage matrix page.
 *
 * Drives CurriculumCoverageMatrixView in a real browser. The register reads
 * (framework, goals, coverage rows, course name) are answered by route
 * handlers, so the scenarios do not depend on the rollup having run; what is
 * asserted is what the page lays out from those rows.
 *
 *   @e2e openspec/specs/competency/spec.md#scenario-a-coordinator-sees-which-goals-of-groep-5-are-taught-and-tested
 *   @e2e openspec/specs/competency/spec.md#scenario-picking-a-subject-narrows-the-matrix
 *   @e2e openspec/specs/competency/spec.md#scenario-the-gap-list-shows-what-to-plan-and-what-to-test
 *   @e2e openspec/specs/competency/spec.md#scenario-a-framework-without-coverage-yet-explains-itself
 */
import type { Page } from '@playwright/test'

import { expect, test } from '../fixtures.ts'

const COVERAGE_URL = '/index.php/apps/learniq/curriculum/coverage'
const CurriculumCoverageMatrixView = COVERAGE_URL

const COURSE = 'c-rekenen'

const goals = [
	{ id: 'g-d', frameworkId: 'fw-1', code: 'D1', title: 'Getallen', order: 1 },
	{ id: 'g-k1', frameworkId: 'fw-1', parentId: 'g-d', code: 'K1', title: 'Optellen', order: 1 },
	{ id: 'g-k2', frameworkId: 'fw-1', parentId: 'g-d', code: 'K2', title: 'Aftrekken', order: 2 },
	{ id: 'g-k3', frameworkId: 'fw-1', code: 'K3', title: 'Meten', order: 3 },
]

const k1 = { competencyId: 'g-k1', planned: true, assessed: true, plannedDepth: 'master' }
const k2 = { competencyId: 'g-k2', planned: true, assessed: false }
const k3 = { competencyId: 'g-k3', planned: false, assessed: false }

function row(scope: string, subjectId: string | null, year: string | null, extra: object) {
	return { frameworkId: 'fw-1', subjectScope: scope, subjectId, year, ...extra }
}

const coverage = [
	row('all', null, null, { goals: [k1, k2, k3] }),
	row('all', null, 'groep 5', { goals: [k1, k2, k3] }),
	row('subject', COURSE, null, { goals: [k1, k2] }),
	row('subject', COURSE, 'groep 5', {
		goals: [k1, k2],
		uncoveredIds: [],
		plannedNotAssessedIds: ['g-k2'],
	}),
	row('none', null, null, { goals: [k3] }),
	row('none', null, 'groep 5', {
		goals: [k3],
		uncoveredIds: ['g-k3'],
		plannedNotAssessedIds: [],
	}),
]

async function mockRegister(page: Page, rows: object[]): Promise<void> {
	const json = (body: unknown) => ({ status: 200, contentType: 'application/json', body: JSON.stringify(body) })
	await page.route(/\/api(\/v1)?\/objects\/learniq\/competency-framework(\?|$)/, (r) =>
		r.fulfill(json({ results: [{ id: 'fw-1', name: 'Rekenen', edition: '2026' }] })),
	)
	await page.route(/\/api(\/v1)?\/objects\/learniq\/competency(\?|$)/, (r) => r.fulfill(json({ results: goals })))
	await page.route(/\/api(\/v1)?\/objects\/learniq\/curriculum-coverage(\?|$)/, (r) => r.fulfill(json({ results: rows })))
	await page.route(new RegExp(`/api(/v1)?/objects/learniq/course/${COURSE}`), (r) =>
		r.fulfill(json({ id: COURSE, name: 'Rekenen' })),
	)
}

test.describe('competency — curriculum coverage matrix', () => {
	// @e2e openspec/specs/competency/spec.md#scenario-a-coordinator-sees-which-goals-of-groep-5-are-taught-and-tested
	test('the matrix lists goals under their domain with the groep 5 status of each', async ({
		loggedInPage: page,
	}) => {
		await mockRegister(page, coverage)
		await page.goto(CurriculumCoverageMatrixView)

		await expect(page.getByRole('columnheader', { name: 'groep 5' })).toBeVisible({ timeout: 30_000 })
		const table = page.getByRole('table').first()
		const goalRows = table.getByRole('row')
		await expect(goalRows.filter({ hasText: 'Getallen' })).toHaveCount(1)
		await expect(goalRows.filter({ hasText: 'Optellen' })).toContainText('Planned and assessed (master)'.replace(' (master)', ''))
		await expect(goalRows.filter({ hasText: 'Optellen' })).toContainText('master')
		await expect(goalRows.filter({ hasText: 'Aftrekken' })).toContainText('Planned')
		await expect(goalRows.filter({ hasText: 'Aftrekken' })).not.toContainText('assessed')
		await expect(goalRows.filter({ hasText: 'Meten' })).toContainText('Not covered')
		// Domain, then its goals, then the root goal: tree order.
		const text = await table.innerText()
		expect(text.indexOf('Getallen')).toBeLessThan(text.indexOf('Optellen'))
		expect(text.indexOf('Aftrekken')).toBeLessThan(text.indexOf('Meten'))
	})

	// @e2e openspec/specs/competency/spec.md#scenario-picking-a-subject-narrows-the-matrix
	test('picking a subject narrows the matrix to that subject’s goals', async ({
		loggedInPage: page,
	}) => {
		await mockRegister(page, coverage)
		await page.goto(CurriculumCoverageMatrixView)
		const table = page.getByRole('table').first()
		await expect(table.getByRole('row').filter({ hasText: 'Meten' })).toHaveCount(1, { timeout: 30_000 })

		await page.getByRole('combobox', { name: 'Subject' }).click()
		await page.getByRole('option', { name: 'Rekenen' }).click()

		await expect(table.getByRole('row').filter({ hasText: 'Optellen' })).toHaveCount(1)
		await expect(table.getByRole('row').filter({ hasText: 'Aftrekken' })).toHaveCount(1)
		await expect(table.getByRole('row').filter({ hasText: 'Meten' })).toHaveCount(0)
	})

	// @e2e openspec/specs/competency/spec.md#scenario-the-gap-list-shows-what-to-plan-and-what-to-test
	test('the gap list names what to plan and what to test per subject and year', async ({
		loggedInPage: page,
	}) => {
		await mockRegister(page, coverage)
		await page.goto(CurriculumCoverageMatrixView)

		const gaps = page.locator('.curriculum-coverage__gaps')
		await expect(gaps.getByRole('heading', { name: 'No subject · groep 5' })).toBeVisible({ timeout: 30_000 })
		await expect(gaps.getByRole('heading', { name: 'Rekenen · groep 5' })).toBeVisible()
		const noSubject = gaps.locator('.curriculum-coverage__gap', { hasText: 'No subject · groep 5' })
		await expect(noSubject).toContainText('Not covered')
		await expect(noSubject).toContainText('K3 · Meten')
		const rekenen = gaps.locator('.curriculum-coverage__gap', { hasText: 'Rekenen · groep 5' })
		await expect(rekenen).toContainText('Planned, not assessed')
		await expect(rekenen).toContainText('K2 · Aftrekken')
		await expect(gaps.getByRole('heading')).toHaveCount(2 + 1) // card title plus the two sections
	})

	// @e2e openspec/specs/competency/spec.md#scenario-a-framework-without-coverage-yet-explains-itself
	test('a framework without coverage rows shows the notice and no matrix', async ({
		loggedInPage: page,
	}) => {
		await mockRegister(page, [])
		await page.goto(CurriculumCoverageMatrixView)

		await expect(page.getByText('No coverage has been worked out for this framework yet')).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByRole('table')).toHaveCount(0)
	})
})
