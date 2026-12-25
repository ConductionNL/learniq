/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A training company marks a practical exam on a pass-or-fail scale: the mark
 * is recorded on the scale "Behaald" and the final grade page says passed or
 * not passed. Scales, plans and marks are made through OpenRegister's object
 * API and published with their lifecycle transition, which fires the roll-up.
 * Every assertion reads the Final grade page.
 *
 * Covers:
 *   @e2e openspec/specs/grading/spec.md#scenario-a-training-company-marks-pass-or-fail
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { createObject } from './or-api.ts'

const APP = '/index.php/apps/learniq'
const OBJECTS = '/index.php/apps/openregister/api/objects'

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

/** A pass-or-fail scale "Behaald", a plan on it and one published mark; returns the final grade's id and the scale's id. */
async function markPracticalExam(
	page: Page,
	value: number,
): Promise<{ finalId: string; scaleId: string; planId: string }> {
	const t = tag()
	const scaleId = await make(page, 'grade-scale', {
		name: `Behaald ${t}`,
		kind: 'pass-fail',
		min: 0,
		max: 1,
		passThreshold: 1,
		roundingRule: 'none',
	})
	const planId = await make(page, 'curriculum-plan', {
		name: `Praktijkexamen ${t}`,
		kind: 'generic',
		gradeScaleId: scaleId,
		formula: 'weighted-average',
		components: [
			{
				componentId: 'praktijk',
				label: `Praktijkexamen ${t}`,
				weight: 1,
				period: '1',
				kind: 'assessment',
			},
		],
	})
	const learnerId = `lln-pf-${t}`
	const entryId = await make(page, 'grade-entry', {
		learnerId,
		curriculumPlanId: planId,
		componentId: 'praktijk',
		gradeScaleId: scaleId,
		sourceKind: 'manual',
		value,
	})
	const res = await page.request.post(`${OBJECTS}/${entryId}/transition`, {
		headers: { 'OCS-APIRequest': 'true' },
		data: { action: 'publish' },
	})
	expect(res.ok(), `publish: ${res.status()}`).toBeTruthy()

	let finalId: string | undefined
	await expect
		.poll(
			async () => {
				const r = await page.request.get(
					`${OBJECTS}/learniq/final-grade?curriculumPlanId=${planId}&learnerId=${encodeURIComponent(learnerId)}`,
					{ headers: { 'OCS-APIRequest': 'true' } },
				)
				const rows = (await r.json().catch(() => ({})))?.results ?? []
				finalId = rows[0]?.id ?? rows[0]?.['@self']?.uuid
				return Boolean(finalId)
			},
			{ timeout: 20_000 },
		)
		.toBe(true)
	return { finalId: finalId as string, scaleId, planId }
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

test.describe('pass-or-fail scale', () => {
	test('a practical exam marked behaald is recorded on the scale and passes', async ({
		loggedInPage: page,
	}) => {
		const r = await markPracticalExam(page, 1)
		const stored = await page.request.get(
			`${OBJECTS}/learniq/grade-entry?curriculumPlanId=${r.planId}`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		expect(stored.ok()).toBeTruthy()
		const rows = (await stored.json()).results ?? []
		expect(rows).toHaveLength(1)
		expect(rows[0].gradeScaleId).toBe(r.scaleId)

		const main = await openFinalGrade(page, r.finalId)
		await expect(field(main, 'Passed')).toHaveText(/^\s*Yes\s*$/)
	})

	test('a practical exam marked not behaald does not pass', async ({
		loggedInPage: page,
	}) => {
		const r = await markPracticalExam(page, 0)
		const main = await openFinalGrade(page, r.finalId)
		await expect(field(main, 'Passed')).toHaveText(/^\s*No\s*$/)
	})
})
