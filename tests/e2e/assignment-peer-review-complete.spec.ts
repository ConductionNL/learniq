/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A reviewer with an assigned peer review opens it, scores every criterion of the
 * rubric, submits, and reads the score back; the review is then `submitted`.
 *
 * Everything seeded is removed in afterAll.
 *
 * @spec openspec/specs/assignments/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('assignments: a reviewer completes an assigned peer review', () => {
	test.describe.configure({ mode: 'serial', timeout: 120_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	let assignmentId = ''
	let reviewId = ''

	test.beforeAll(async () => {
		const courseId = await fx.object('course', {
			code: `PC-${run}`,
			name: `Nederlands ${run}`,
			level: 'vo',
			language: 'nl',
		})
		const rubricId = await fx.object('rubric', {
			name: `Betoog ${run}`,
			criteria: [
				{
					criterionId: 'structuur',
					label: 'Structuur',
					weight: 1,
					levels: [
						{ levelId: 'matig', label: 'Matig', points: 2 },
						{ levelId: 'goed', label: 'Goed', points: 5 },
					],
				},
			],
		})
		const cohortId = await fx.object('cohort', {
			name: `Klas 4d ${run}`,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: ['admin', `pc-author-${run}`],
			teacherIds: [],
		})
		assignmentId = await fx.object('assignment', {
			title: `Peer review invullen ${run}`,
			maxPoints: 5,
			cohortId,
			courseId,
			rubricId,
			dueAt: '2099-03-14T17:00:00Z',
			peerReviewEnabled: true,
			peerReviewAllocationStrategy: 'manual',
			peerReviewersPerSubmission: 1,
			peerReviewAnonymity: 'open',
			lifecycle: 'published',
		})
		const submissionId = await fx.object('submission', {
			assignmentId,
			learnerIds: [`pc-author-${run}`],
			lifecycle: 'submitted',
		})
		reviewId = await fx.object('peer-review', {
			assignmentId,
			submissionId,
			reviewerId: 'admin',
			lifecycle: 'assigned',
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e assignments::a-reviewer-completes-an-assigned-peerreview
	test('the reviewer scores the criterion, submits, and the review is submitted', async ({
		loggedInPage: page,
	}) => {
		{
			await page.goto(
				`${APP}/assignments/${assignmentId}/peer-reviews/${reviewId}/mark`,
				{ waitUntil: 'domcontentloaded' },
			)
			const submit = page.getByRole('button', { name: 'Submit peer review' })
			await expect(submit).toBeVisible({ timeout: 60_000 })
			await page.getByText('Goed', { exact: true }).first().click()
			await submit.click()

			await expect(page.getByText('Peer review submitted')).toBeVisible({
				timeout: 60_000,
			})
			await expect(page.getByText('Score: 5 / 5')).toBeVisible()

			const stored = await fx.read('peer-review', reviewId)
			expect(stored.lifecycle).toBe('submitted')
			expect(stored.totalScore).toBe(5)
		}
	})
})
