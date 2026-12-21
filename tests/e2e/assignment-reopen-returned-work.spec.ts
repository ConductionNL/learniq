/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A teacher sends returned work back: on the assignment page the returned
 * hand-in has "Ask to hand in again"; the dialog collects a new date, and the
 * submission moves back to draft with that date stored.
 *
 * Everything seeded is removed in afterAll.
 *
 * @spec openspec/specs/assignments/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('assignments: a teacher asks for returned work to be handed in again', () => {
	test.describe.configure({ mode: 'serial', timeout: 300_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	let assignmentId = ''
	let returnedId = ''
	let submittedId = ''

	test.beforeAll(async () => {
		const courseId = await fx.object('course', {
			code: `RO-${run}`,
			name: `Herkansing ${run}`,
			level: 'vo',
			language: 'nl',
		})
		const cohortId = await fx.object('cohort', {
			name: `Klas 5a ${run}`,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: [`ro-a-${run}`, `ro-b-${run}`],
			teacherIds: [],
		})
		assignmentId = await fx.object('assignment', {
			title: `Essay ${run}`,
			instructions: 'Schrijf een essay.',
			maxPoints: 10,
			courseId,
			cohortId,
			dueAt: '2099-03-14T17:00:00Z',
			lifecycle: 'published',
		})
		returnedId = await fx.object('submission', {
			assignmentId,
			learnerIds: [`ro-a-${run}`],
			lifecycle: 'submitted',
		})
		// submitted -> returned is the teacher's `return` transition.
		const api = await fx.api()
		const returned = await api.patch(
			`/index.php/apps/openregister/api/objects/learniq/submission/${returnedId}`,
			{ data: { lifecycle: 'returned' } },
		)
		expect(returned.ok(), await returned.text()).toBe(true)
		submittedId = await fx.object('submission', {
			assignmentId,
			learnerIds: [`ro-b-${run}`],
			lifecycle: 'submitted',
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e assignments::a-teacher-reopens-returned-work-with-a-new-date
	test('the teacher reopens a returned hand-in with a new date and it goes back to draft', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/assignments/${assignmentId}`, {
			waitUntil: 'domcontentloaded',
		})
		// The returned hand-in is the one of the first learner.
		const row = page
			.getByTestId('cn-object-row')
			.filter({ hasText: `ro-a-${run}` })
		await expect(row).toHaveCount(1, { timeout: 60_000 })
		await row.getByTestId('cn-row-actions').getByRole('button').first().click()
		await page
			.getByRole('menuitem', { name: 'Ask to hand in again' })
			.filter({ visible: true })
			.click()

		const dialog = page.getByTestId('submission-reopen-dialog')
		await expect(dialog).toBeVisible()
		const submit = dialog.getByRole('button', { name: 'Ask to hand in again' })
		// No date yet: nothing to send.
		await expect(submit).toBeDisabled()

		await dialog.getByLabel('New hand-in date').fill('2099-06-01T12:00')
		await expect(submit).toBeEnabled()
		await submit.click()
		await expect(dialog).toBeHidden({ timeout: 60_000 })

		const reopened = await fx.read('submission', returnedId)
		expect(reopened.lifecycle).toBe('draft')
		expect(String(reopened.resubmissionDueAt)).toMatch(/^2099-06-01/)
		// The other hand-in stays as it was.
		expect((await fx.read('submission', submittedId)).lifecycle).toBe(
			'submitted',
		)
	})
})
