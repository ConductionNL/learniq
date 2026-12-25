/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the final-grade roll-up writes, read on the pages a teacher opens: the
 * Final grade page (value, pass verdict, "current") and, for the weighted
 * average, the grade impact page of each mark (the points it contributes).
 *
 * Scales, plans and marks are made through OpenRegister's object API and the
 * marks are published with their lifecycle transition, which is what fires the
 * roll-up. Every assertion reads the page.
 *
 * Covers:
 *   @e2e openspec/specs/grading/spec.md#scenario-two-marks-with-different-weights
 *   @e2e openspec/specs/grading/spec.md#scenario-rounding-lifts-a-mark-over-the-limit
 *   @e2e openspec/specs/grading/spec.md#scenario-a-band-without-the-pass-flag
 *   @e2e openspec/specs/grading/spec.md#scenario-a-component-below-its-minimum-fails-the-plan
 *   @e2e openspec/specs/grading/spec.md#scenario-every-component-at-or-above-its-minimum-passes
 *   @e2e openspec/specs/grading/spec.md#scenario-a-final-grade-rule-compares-the-final-value
 *   @e2e openspec/specs/grading/spec.md#scenario-an-exempted-unit-passes
 *   @e2e openspec/specs/grading/spec.md#scenario-a-partial-exemption-with-a-missing-component-stays-open
 *   @e2e openspec/specs/grading/spec.md#scenario-last-years-final-grade-is-not-current
 *   @e2e openspec/specs/grading/spec.md#scenario-an-exemption-entry-does-not-corrupt-the-weighted-average
 *   @e2e openspec/specs/grading/spec.md#scenario-an-exemption-satisfies-an-all-must-pass-component-without-a-numeric-check
 *   @e2e openspec/specs/grading/spec.md#scenario-wiskunde-a-under-55
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { createObject } from './or-api.ts'

const APP = '/index.php/apps/learniq'
const OBJECTS = '/index.php/apps/openregister/api/objects'

type Mark = { componentId: string; value: number | null; sourceKind?: string }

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

function components(ids: Array<[string, number]>, t: string) {
	return ids.map(([componentId, weight]) => ({
		componentId,
		label: `${componentId} ${t}`,
		weight,
		period: '1',
		kind: 'assessment',
	}))
}

/**
 * Enter and publish marks for one learner on one plan; returns the entry ids.
 */
async function publishMarks(
	page: Page,
	s: {
		planId: string
		scaleId: string
		learnerId: string
		courseId?: string
		cohortId?: string
	},
	marks: Mark[],
): Promise<string[]> {
	const ids: string[] = []
	for (const m of marks) {
		const id = await make(page, 'grade-entry', {
			learnerId: s.learnerId,
			curriculumPlanId: s.planId,
			componentId: m.componentId,
			gradeScaleId: s.scaleId,
			sourceKind: m.sourceKind ?? 'manual',
			value: m.value,
			...(s.courseId ? { courseId: s.courseId } : {}),
			...(s.cohortId ? { cohortId: s.cohortId } : {}),
		})
		const res = await page.request.post(`${OBJECTS}/${id}/transition`, {
			headers: { 'OCS-APIRequest': 'true' },
			data: { action: 'publish' },
		})
		expect(res.ok(), `publish ${m.componentId}: ${res.status()}`).toBeTruthy()
		ids.push(id)
	}
	return ids
}

/** The roll-up's final grade for this learner on this plan (its uuid). */
async function finalGradeId(
	page: Page,
	planId: string,
	learnerId: string,
): Promise<string> {
	let id: string | undefined
	await expect
		.poll(
			async () => {
				const res = await page.request.get(
					`${OBJECTS}/learniq/final-grade?curriculumPlanId=${planId}&learnerId=${encodeURIComponent(learnerId)}`,
					{ headers: { 'OCS-APIRequest': 'true' } },
				)
				const rows = (await res.json().catch(() => ({})))?.results ?? []
				id = rows[0]?.id ?? rows[0]?.['@self']?.uuid
				return Boolean(id)
			},
			{ timeout: 20_000 },
		)
		.toBe(true)
	return id as string
}

/** A scale, a plan on it and a learner; publishes the marks; returns the final grade's page. */
async function rollUp(
	page: Page,
	scale: Record<string, unknown>,
	plan: Record<string, unknown>,
	marks: Mark[],
	extra: { learnerId?: string; courseId?: string; cohortId?: string } = {},
) {
	const t = tag()
	const scaleId = await make(page, 'grade-scale', {
		name: `Schaal ${t}`,
		...scale,
	})
	const planId = await make(page, 'curriculum-plan', {
		name: `Plan ${t}`,
		kind: 'generic',
		gradeScaleId: scaleId,
		...plan,
	})
	const learnerId = extra.learnerId ?? `lln-fg-${t}`
	const entryIds = await publishMarks(
		page,
		{
			planId,
			scaleId,
			learnerId,
			courseId: extra.courseId,
			cohortId: extra.cohortId,
		},
		marks,
	)
	const id = await finalGradeId(page, planId, learnerId)
	return { t, scaleId, planId, learnerId, entryIds, id }
}

/** Open a final grade's page with every field shown. */
async function openFinalGrade(page: Page, id: string): Promise<Locator> {
	await page.goto(`${APP}/grades/final/${id}`)
	const main = page.locator('#app-content-vue, #content, main').first()
	await expect(main.locator('.cn-object-data-widget__cell').first()).toBeVisible({
		timeout: 30_000,
	})
	const more = main.getByText(/Show all \d+ fields/).first()
	if (await more.isVisible().catch(() => false)) {
		await more.click()
	}
	return main
}

/** The value cell of one field on the Final grade page. */
function field(main: Locator, label: string): Locator {
	return main
		.locator('.cn-object-data-widget__cell')
		.filter({
			has: main.page().locator('.cn-object-data-widget__label', {
				hasText: new RegExp(`^${label}$`),
			}),
		})
		.locator('.cn-object-data-widget__value')
}

/** The <dd> after a <dt> on the grade impact page. */
function term(scope: Locator, label: string): Locator {
	return scope
		.locator('dt', { hasText: new RegExp(`^\\s*${label}\\s*$`) })
		.locator('xpath=following-sibling::dd[1]')
}

const DUTCH = {
	kind: 'numeric',
	min: 1,
	max: 10,
	passThreshold: 5.5,
	roundingRule: 'half-up-1dp',
}

test.describe('final grade roll-up', () => {
	test('two marks with different weights: 7.5, with 6.0 and 24.0 contributed', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			DUTCH,
			{
				formula: 'weighted-average',
				components: components(
					[
						['comp-a', 1],
						['comp-b', 3],
					],
					tag(),
				),
			},
			[
				{ componentId: 'comp-a', value: 6 },
				{ componentId: 'comp-b', value: 8 },
			],
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*7\.5\s*$/)
		await expect(field(main, 'Marks times weights')).toHaveText(/^\s*30\s*$/)
		await expect(field(main, 'Weights')).toHaveText(/^\s*4\s*$/)

		// Each mark's own contribution, on its grade impact page.
		for (const [entryId, points] of [
			[r.entryIds[0], '6'],
			[r.entryIds[1], '24'],
		]) {
			await page.goto(`${APP}/grades/entries/${entryId}/impact`)
			const impact = page.locator('#app-content-vue, #content, main').first()
			await expect(term(impact, 'Points contributed')).toHaveText(
				new RegExp(`^\\s*${points}(\\.0+)?\\s*$`),
				{ timeout: 30_000 },
			)
			await expect(term(impact, 'Current final grade')).toContainText('7.5')
		}
	})

	test('rounding to one decimal lifts 5.45 to 5.5, which passes', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			DUTCH,
			{
				formula: 'weighted-average',
				components: components(
					[
						['comp-a', 1],
						['comp-b', 1],
					],
					tag(),
				),
			},
			[
				{ componentId: 'comp-a', value: 5.4 },
				{ componentId: 'comp-b', value: 5.5 },
			],
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*5\.5\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*Yes\s*$/)
	})

	test('a final grade in a band without the pass flag does not pass', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			{
				kind: 'letter',
				roundingRule: 'none',
				bands: [
					{
						bandId: 'A',
						label: 'A',
						minValue: 80,
						maxValue: 100,
						pass: true,
					},
					{
						bandId: 'C',
						label: 'C',
						minValue: 50,
						maxValue: 79.9,
						pass: true,
					},
					{
						bandId: 'E',
						label: 'E',
						minValue: 0,
						maxValue: 49.9,
						pass: false,
					},
				],
			},
			{
				formula: 'weighted-average',
				components: components(
					[
						['comp-a', 1],
						['comp-b', 1],
					],
					tag(),
				),
			},
			[
				{ componentId: 'comp-a', value: 40 },
				{ componentId: 'comp-b', value: 44 },
			],
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*42\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*No\s*$/)
	})

	const PER_COMPONENT = {
		formula: 'all-must-pass',
		passRules: [
			{ componentId: 'comp-a', minValue: 5.5 },
			{ componentId: 'comp-b', minValue: 5.5 },
		],
	}

	test('a component below its minimum fails the plan although the average clears 5.5', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			DUTCH,
			{
				...PER_COMPONENT,
				components: components(
					[
						['comp-a', 1],
						['comp-b', 1],
					],
					tag(),
				),
			},
			[
				{ componentId: 'comp-a', value: 8 },
				{ componentId: 'comp-b', value: 4 },
			],
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*6\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*No\s*$/)
	})

	test('every component at or above its minimum passes', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			DUTCH,
			{
				...PER_COMPONENT,
				components: components(
					[
						['comp-a', 1],
						['comp-b', 1],
					],
					tag(),
				),
			},
			[
				{ componentId: 'comp-a', value: 6 },
				{ componentId: 'comp-b', value: 5.5 },
			],
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Passed')).toHaveText(/^\s*Yes\s*$/)
	})

	test('a final-grade rule compares the final value', async ({
		loggedInPage: page,
	}) => {
		const plan = {
			formula: 'all-must-pass',
			passRules: [{ componentId: null, minValue: 5.5 }],
		}
		const noThreshold = { kind: 'numeric', min: 1, max: 10 }

		const over = await rollUp(
			page,
			noThreshold,
			{
				...plan,
				components: components(
					[
						['comp-a', 1],
						['comp-b', 1],
					],
					tag(),
				),
			},
			[
				{ componentId: 'comp-a', value: 7 },
				{ componentId: 'comp-b', value: 6 },
			],
		)
		let main = await openFinalGrade(page, over.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*6\.5\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*Yes\s*$/)

		const under = await rollUp(
			page,
			noThreshold,
			{
				...plan,
				components: components(
					[
						['comp-a', 1],
						['comp-b', 1],
					],
					tag(),
				),
			},
			[
				{ componentId: 'comp-a', value: 5 },
				{ componentId: 'comp-b', value: 5 },
			],
		)
		main = await openFinalGrade(page, under.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*5\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*No\s*$/)
	})

	test('an exempted unit passes without a value', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			DUTCH,
			{
				formula: 'weighted-average',
				components: components([['unit-1', 1]], tag()),
			},
			[{ componentId: 'unit-1', value: null, sourceKind: 'exemption' }],
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*—\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*Yes\s*$/)
	})

	test('a partial exemption with a missing component stays open', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			DUTCH,
			{
				formula: 'weighted-average',
				components: components(
					[
						['unit-1', 1],
						['unit-2', 1],
					],
					tag(),
				),
			},
			[{ componentId: 'unit-1', value: null, sourceKind: 'exemption' }],
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*—\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*—\s*$/)
	})

	test("last year's final grade of the same course is no longer current", async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const courseId = await make(page, 'course', {
			name: `Engels ${t}`,
			code: `EN-${t}`,
			level: 'vo',
			language: 'nl',
		})
		const learnerId = `lln-cur-${t}`
		const lastYear = await rollUp(
			page,
			DUTCH,
			{
				formula: 'weighted-average',
				components: components([['comp-a', 1]], t),
			},
			[{ componentId: 'comp-a', value: 6 }],
			{ learnerId, courseId },
		)
		let main = await openFinalGrade(page, lastYear.id)
		await expect(field(main, 'Current')).toHaveText(/^\s*Yes\s*$/)

		const thisYear = await rollUp(
			page,
			DUTCH,
			{
				formula: 'weighted-average',
				components: components([['comp-a', 1]], t),
			},
			[{ componentId: 'comp-a', value: 7 }],
			{ learnerId, courseId },
		)
		main = await openFinalGrade(page, thisYear.id)
		await expect(field(main, 'Current')).toHaveText(/^\s*Yes\s*$/)
		await expect(field(main, 'Course name')).toHaveText(
			new RegExp(`Engels ${t}`),
		)

		main = await openFinalGrade(page, lastYear.id)
		await expect(field(main, 'Current')).toHaveText(/^\s*No\s*$/)
	})

	test('an exemption entry does not drag the weighted average down', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			DUTCH,
			{
				formula: 'weighted-average',
				components: components(
					[
						['graded', 2],
						['exempted', 3],
					],
					tag(),
				),
			},
			[
				{ componentId: 'graded', value: 7 },
				{ componentId: 'exempted', value: null, sourceKind: 'exemption' },
			],
		)
		const main = await openFinalGrade(page, r.id)
		// 7.0 x 2 over a weight of 2: the exemption adds nothing to either side.
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*7\s*$/)
		await expect(field(main, 'Marks times weights')).toHaveText(/^\s*14\s*$/)
		await expect(field(main, 'Weights')).toHaveText(/^\s*2\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*Yes\s*$/)
	})

	test('an exemption satisfies an all-must-pass component without a numeric check', async ({
		loggedInPage: page,
	}) => {
		const r = await rollUp(
			page,
			DUTCH,
			{
				formula: 'all-must-pass',
				passRules: [
					{ componentId: 'graded', minValue: 5.5 },
					{ componentId: 'exempted', minValue: 5.5 },
				],
				components: components(
					[
						['graded', 1],
						['exempted', 1],
					],
					tag(),
				),
			},
			[
				{ componentId: 'graded', value: 7 },
				{ componentId: 'exempted', value: null, sourceKind: 'exemption' },
			],
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*7\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*Yes\s*$/)
	})

	test('Wiskunde A under 5,5: the final grade says what the next test does', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const learnerId = `fenna-${t}`
		const courseId = await make(page, 'course', {
			name: `Wiskunde A ${t}`,
			code: `WA-${t}`,
			level: 'vo',
			language: 'nl',
		})
		const cohortId = await make(page, 'cohort', {
			name: `5 havo ${t}`,
			period: 'year',
			academicYear: '2030-2031',
			learnerIds: [learnerId],
		})
		await make(page, 'assignment', {
			title: `Toets hoofdstuk 3 en 4 ${t}`,
			maxPoints: 100,
			courseId,
			cohortId,
			curriculumPlanComponentId: 'toets-h34',
			dueAt: '2030-11-10T09:00:00+00:00',
		})
		const r = await rollUp(
			page,
			{
				kind: 'numeric',
				min: 1,
				max: 10,
				passThreshold: 5.5,
				roundingRule: 'half-up-1dp',
			},
			{
				formula: 'weighted-average',
				passRules: [{ componentId: null, minValue: 5.5 }],
				components: [
					{
						componentId: 'so-h1',
						label: 'SO hoofdstuk 1',
						weight: 1,
						period: '1',
						kind: 'assessment',
					},
					{
						componentId: 'toets-h12',
						label: 'Toets hoofdstuk 1 en 2',
						weight: 3,
						period: '1',
						kind: 'assessment',
					},
					{
						componentId: 'so-h3',
						label: 'SO hoofdstuk 3',
						weight: 1,
						period: '2',
						kind: 'assessment',
					},
					{
						componentId: 'toets-h34',
						label: 'Toets hoofdstuk 3 en 4',
						weight: 3,
						period: '2',
						kind: 'assessment',
					},
				],
			},
			[
				{ componentId: 'so-h1', value: 6.1 },
				{ componentId: 'toets-h12', value: 4.7 },
				{ componentId: 'so-h3', value: 5.8 },
			],
			{ learnerId, courseId, cohortId },
		)
		const main = await openFinalGrade(page, r.id)
		await expect(field(main, 'Marks times weights')).toHaveText(/^\s*26\s*$/)
		await expect(field(main, 'Weights')).toHaveText(/^\s*5\s*$/)
		await expect(field(main, 'Final Grade Value')).toHaveText(/^\s*5\.2\s*$/)
		await expect(field(main, 'Passed')).toHaveText(/^\s*No\s*$/)
		await expect(field(main, 'Next test')).toHaveText(
			/^\s*Toets hoofdstuk 3 en 4\s*$/,
		)
		await expect(field(main, 'Next test counts')).toHaveText(/^\s*3\s*$/)
		await expect(field(main, 'Next test on')).toContainText(
			/11\/10\/2030|10 Nov|Nov(ember)? 10/,
		)
		await expect(field(main, 'Mark needed')).toHaveText(/^\s*6\s*$/)
		await expect(field(main, 'Lower mark')).toHaveText(/^\s*5\s*$/)
		await expect(field(main, 'Average after the lower mark')).toHaveText(
			/^\s*5\.1\s*$/,
		)
		await expect(field(main, 'Middle mark')).toHaveText(/^\s*6\s*$/)
		await expect(field(main, 'Average after the middle mark')).toHaveText(
			/^\s*5\.5\s*$/,
		)
		await expect(field(main, 'Higher mark')).toHaveText(/^\s*7\s*$/)
		await expect(field(main, 'Average after the higher mark')).toHaveText(
			/^\s*5\.9\s*$/,
		)
	})
})
