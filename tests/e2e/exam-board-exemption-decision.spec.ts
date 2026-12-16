/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The exam board decides an exemption request from the "Exemption requests"
 * page (exam-board).
 *
 * A request that is still waiting is opened through the row's Decide action.
 * The dialog will not send a decision without a rationale; with a rationale
 * but no article of the exam regulation the guard refuses and the request
 * stays in assessment; once both are filled in the decision is saved, and a
 * grant creates the grade entry that stands for the exemption.
 *
 * Runs as admin (a member of the exam board); the learner, plan, case and the
 * grade entry it produces are removed in afterAll.
 *
 * @e2e exam-board::grant-or-reject-blocked-without-a-rationale-and-policy-reference
 * @e2e exam-board::granting-an-exemption-creates-and-publishes-a-gradeentry
 * @spec openspec/specs/exam-board/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const OBJECTS = '/index.php/apps/openregister/api/objects/learniq'

/**
 * Open the exemption requests page and the decision dialog of one request.
 *
 * @param page A signed-in page.
 * @param grounds The grounds text that identifies the request's row.
 * @return The dialog.
 */
async function openDecision(page: Page, grounds: string) {
	await page.goto(`${APP}/exam-board/exemptions`, {
		waitUntil: 'domcontentloaded',
	})
	const row = page.getByRole('row').filter({ hasText: grounds }).first()
	await expect(row).toBeVisible({ timeout: 60_000 })
	const direct = row.getByRole('button', { name: 'Decide' })
	if (await direct.count()) {
		await direct.first().click()
	} else {
		await row
			.getByRole('button', { name: /actions/i })
			.first()
			.click()
		await page.getByRole('menuitem', { name: 'Decide' }).click()
	}
	const dialog = page.getByTestId('exemption-decision-dialog')
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	return dialog
}

/**
 * Read a case's current state through the API.
 *
 * @param page A signed-in page.
 * @param id The case's uuid.
 * @return The stored object.
 */
async function readCase(page: Page, id: string): Promise<Record<string, any>> {
	const res = await page.request.get(`${OBJECTS}/exemption-case/${id}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok(), await res.text()).toBe(true)
	return res.json()
}

test.describe('exam board: deciding an exemption request', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()
	const grounds = `Diploma ${fx.run} accepted elsewhere`
	let planId = ''
	let learnerId = ''
	let caseId = ''

	test.beforeAll(async () => {
		const learner = await fx.user('exempt-learner', ['learners'])
		learnerId = await fx.object('learner-profile', { ncUserId: learner.id })
		const scaleId = await fx.object('grade-scale', {
			name: `Exemption scale ${fx.run}`,
			kind: 'numeric',
			min: 1,
			max: 10,
		})
		planId = await fx.object('curriculum-plan', {
			name: `Exemption plan ${fx.run}`,
			kind: 'generic',
			gradeScaleId: scaleId,
			formula: 'weighted-average',
			components: [
				{
					componentId: 'cmp-1',
					label: 'Practical part',
					weight: 1,
					period: 'P1',
					kind: 'assessment',
				},
			],
		})
		caseId = await fx.object('exemption-case', {
			learnerId,
			curriculumPlanId: planId,
			componentId: 'cmp-1',
			groundsKind: 'prior-diploma',
			groundsDescription: grounds,
			submittedAt: new Date().toISOString(),
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('the decision needs a rationale and an article of the regulation', async ({
		loggedInPage: page,
	}) => {
		const dialog = await openDecision(page, grounds)
		const send = dialog.getByRole('button', { name: 'Grant exemption' })

		// No rationale: the dialog does not offer to send.
		await expect(send).toBeDisabled()

		// A rationale but no article: the guard refuses and nothing is decided.
		await dialog.getByLabel('Rationale').fill('Equivalent diploma.')
		await expect(send).toBeEnabled()
		await send.click()
		await expect(dialog).toBeVisible()
		await expect(dialog.getByText('Not decided.')).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			dialog.getByText(/needs a rationale and a policy reference/),
		).toBeVisible()
		const refused = await readCase(page, caseId)
		expect(['submitted', 'in-assessment']).toContain(refused.lifecycle)
		expect(refused.decidedAt ?? null).toBeNull()
	})

	test('with both filled in the grant is saved and creates the exemption grade entry', async ({
		loggedInPage: page,
	}) => {
		const dialog = await openDecision(page, grounds)
		await dialog.getByLabel('Rationale').fill('Equivalent diploma.')
		await dialog.getByLabel('Article in the exam regulation').fill('Article 7.3')
		await dialog.getByRole('button', { name: 'Grant exemption' }).click()
		await expect(dialog).toBeHidden({ timeout: 60_000 })

		await expect
			.poll(async () => (await readCase(page, caseId)).lifecycle, {
				timeout: 30_000,
			})
			.toBe('granted')
		const granted = await readCase(page, caseId)
		expect(granted.policyReference).toBe('Article 7.3')

		// The grant side effect: a published grade entry that names the case, with no value.
		let entry: Record<string, any> | undefined
		await expect
			.poll(
				async () => {
					const res = await page.request.get(
						`${OBJECTS}/grade-entry?exemptionCaseId=${caseId}`,
						{
							headers: { 'OCS-APIRequest': 'true' },
						},
					)
					entry = ((await res.json().catch(() => ({})))?.results ?? [])[0]
					return entry?.lifecycle ?? ''
				},
				{ timeout: 45_000 },
			)
			.toBe('published')
		expect(entry?.sourceKind).toBe('exemption')
		expect(entry?.value ?? null).toBeNull()
		expect(granted.resultingGradeEntryId ?? entry?.id).toBeTruthy()
	})
})
