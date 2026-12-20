/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Peer review allocation skips work that was never handed in: with four
 * handed-in submissions and one draft, the teacher allocates reviewers on the
 * assignment page, the draft gets no review, and its learner reviews nobody.
 *
 * Everything seeded is removed in afterAll.
 *
 * @spec openspec/specs/assignments/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('assignments: allocation leaves drafts out', () => {
	test.describe.configure({ mode: 'serial', timeout: 300_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	const learner = (i: number) => `pd-${run}-${i}`
	const title = `Peer review met concept ${run}`
	let assignmentId = ''
	let draftId = ''

	test.beforeAll(async () => {
		const courseId = await fx.object('course', {
			code: `PD-${run}`,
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
					levels: [{ levelId: 'goed', label: 'Goed', points: 5 }],
				},
			],
		})
		const cohortId = await fx.object('cohort', {
			name: `Klas 4c ${run}`,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: [1, 2, 3, 4, 5].map(learner),
			teacherIds: [],
		})
		assignmentId = await fx.object('assignment', {
			title,
			maxPoints: 10,
			cohortId,
			courseId,
			rubricId,
			dueAt: '2099-03-14T17:00:00Z',
			peerReviewEnabled: true,
			peerReviewAllocationStrategy: 'round-robin',
			peerReviewersPerSubmission: 2,
			peerReviewAnonymity: 'blind',
			lifecycle: 'published',
		})
		for (let i = 1; i <= 4; i++) {
			await fx.object('submission', {
				assignmentId,
				learnerIds: [learner(i)],
				lifecycle: 'submitted',
			})
		}
		draftId = await fx.object('submission', {
			assignmentId,
			learnerIds: [learner(5)],
		})
	})

	test.afterAll(async () => {
		const reviews = await fx
			.find('peer-review', { assignmentId })
			.catch(() => [])
		for (const review of reviews) fx.adopt('peer-review', String(review.id))
		await fx.teardown()
	})

	// @e2e assignments::drafts-are-neither-reviewed-nor-reviewers
	test('the draft gets no review and its learner reviews nobody', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/assignments/${assignmentId}`, {
			waitUntil: 'domcontentloaded',
		})
		const section = page.locator('.peer-review-allocation')
		await expect(section).toContainText('Each submission gets 2 reviewers', {
			timeout: 60_000,
		})
		await section.getByRole('button', { name: 'Allocate reviewers' }).click()
		// Four hand-ins with two reviewers each; the draft is not counted.
		await expect(
			section.getByText('8 reviews allocated across 4 submissions.'),
		).toBeVisible({ timeout: 60_000 })

		const reviews = await fx.find('peer-review', { assignmentId })
		expect(reviews).toHaveLength(8)
		for (const review of reviews) {
			expect(review.submissionId, 'the draft is not reviewed').not.toBe(
				draftId,
			)
			expect(review.reviewerId, 'the draft learner reviews nobody').not.toBe(
				learner(5),
			)
		}
	})
})
