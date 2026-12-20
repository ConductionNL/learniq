/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Peer feedback panel on a pupil's own submission, in a browser: while
 * the peer reviews on it are only assigned or submitted the pupil reads that
 * nothing is released yet; once the teacher releases two reviews the same
 * panel on another submission shows their average and count, and names no
 * reviewer. The released case is the control that shows the panel is live,
 * so the empty answer is not a panel that never loads.
 *
 * Reviewers are user ids only. Every title carries this run's id; everything
 * seeded and the temporary pupil are removed in afterAll.
 *
 * @spec openspec/specs/assignments/spec.md
 */

import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('assignments: the peer feedback summary on a pupil submission', () => {
	test.describe.configure({ mode: 'serial', timeout: 300_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	const reviewerA = `lq-reviewer-a-${run}`
	const reviewerB = `lq-reviewer-b-${run}`
	let pupil: TempUser
	let pendingAssignment = ''
	let pendingSubmission = ''
	let releasedAssignment = ''
	let releasedSubmission = ''

	/**
	 * Fire a lifecycle transition as admin.
	 *
	 * @param id The object uuid.
	 * @param action The transition.
	 */
	async function transition(id: string, action: string): Promise<void> {
		const api = await fx.api()
		const res = await api.post(
			`/index.php/apps/openregister/api/objects/${id}/transition`,
			{
				data: { action },
			},
		)
		expect(res.ok(), `${action} on ${id}: ${await res.text()}`).toBe(true)
	}

	/**
	 * Two submitted peer reviews on a submission, optionally released.
	 *
	 * @param assignmentId The assignment.
	 * @param submissionId The submission.
	 * @param release Whether the teacher releases them.
	 */
	async function reviews(
		assignmentId: string,
		submissionId: string,
		release: boolean,
	): Promise<void> {
		for (const [reviewerId, score, comments] of [
			[reviewerA, 8, 'Sterke opening, het slot mag scherper.'],
			[reviewerB, 7, 'Goede argumenten, let op de bronnen.'],
		] as const) {
			const id = await fx.object('peer-review', {
				assignmentId,
				submissionId,
				reviewerId,
				rubricScores: [
					{ criterionId: 'structuur', levelId: 'goed', points: score },
				],
				totalScore: score,
				comments,
			})
			await transition(id, 'submit')
			if (release) await transition(id, 'release')
		}
	}

	test.beforeAll(async () => {
		pupil = await fx.user('feedback', [])
		const rubricId = await fx.object('rubric', {
			name: `Betoog ${run}`,
			criteria: [
				{
					criterionId: 'structuur',
					label: 'Structuur',
					weight: 1,
					levels: [{ levelId: 'goed', label: 'Goed', points: 10 }],
				},
			],
		})
		const courseId = await fx.object('course', {
			code: `NE-${run}`,
			name: `Nederlands ${run}`,
			level: 'vo',
			language: 'nl',
		})
		const cohortId = await fx.object('cohort', {
			name: `Klas 4b ${run}`,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: [pupil.id, reviewerA, reviewerB],
			teacherIds: [],
		})
		const assignment = (title: string) =>
			fx.object('assignment', {
				title,
				maxPoints: 10,
				courseId,
				cohortId,
				rubricId,
				dueAt: '2099-03-14T17:00:00Z',
				peerReviewEnabled: true,
				peerReviewAllocationStrategy: 'manual',
				peerReviewersPerSubmission: 2,
				peerReviewAnonymity: 'blind',
				lifecycle: 'published',
			})
		pendingAssignment = await assignment(`Betoog nog niet vrijgegeven ${run}`)
		releasedAssignment = await assignment(`Betoog vrijgegeven ${run}`)
		pendingSubmission = await fx.object('submission', {
			assignmentId: pendingAssignment,
			learnerIds: [pupil.id],
			lifecycle: 'submitted',
		})
		releasedSubmission = await fx.object('submission', {
			assignmentId: releasedAssignment,
			learnerIds: [pupil.id],
			lifecycle: 'submitted',
		})
		await reviews(pendingAssignment, pendingSubmission, false)
		await reviews(releasedAssignment, releasedSubmission, true)
	})

	test.afterAll(async () => {
		for (const submissionId of [pendingSubmission, releasedSubmission]) {
			for (const slug of ['peer-review', 'peer-feedback-summary']) {
				const rows = await fx.find(slug, { submissionId }).catch(() => [])
				for (const row of rows) fx.adopt(slug, String(row.id))
			}
		}
		await fx.teardown()
	})

	// @e2e assignments::nothing-released-yet
	test('with no review released the pupil reads that nothing is released yet', async ({
		browser,
	}) => {
		const page = await signInAs(browser, pupil)
		try {
			await page.goto(
				`${APP}/assignments/${pendingAssignment}/submissions/${pendingSubmission}`,
				{
					waitUntil: 'domcontentloaded',
				},
			)
			const content = page
				.locator('#app-content-vue, #content-vue, main')
				.first()
			await expect(content).toContainText('Peer feedback', { timeout: 60_000 })
			await expect(content).toContainText('No peer feedback released yet', {
				timeout: 60_000,
			})
			await expect(content).not.toContainText('Average score')

			// Control: the released submission's panel shows the summary, without a reviewer.
			await page.goto(
				`${APP}/assignments/${releasedAssignment}/submissions/${releasedSubmission}`,
				{
					waitUntil: 'domcontentloaded',
				},
			)
			await expect(content).toContainText('Average score 7.5', {
				timeout: 60_000,
			})
			await expect(content).toContainText('2 released reviews')
			await expect(content).not.toContainText('No peer feedback released yet')
			for (const reviewer of [reviewerA, reviewerB]) {
				await expect(content).not.toContainText(reviewer)
			}
		} finally {
			await page.context().close()
		}
	})
})
