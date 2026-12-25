/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two staff sections on an assignment page, read in a browser: the
 * Hand-in status counts who handed in out of the group and names who only
 * started and who did not start, and the Peer review section allocates
 * reviewers (round-robin), says reviewers are added by hand (manual), and
 * stays away for a pupil and for an assignment without peer review.
 *
 * The learners on the roster are user ids only: the section falls back to
 * the id when no learner profile names them. Every title carries this run's
 * id; everything seeded and the temporary pupil are removed in afterAll.
 *
 * @spec openspec/specs/assignments/spec.md
 */

import type { Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Open an assignment page and wait for its title.
 *
 * @param page A signed-in page.
 * @param id The assignment uuid.
 * @param title The assignment title.
 */
async function openAssignment(page: Page, id: string, title: string): Promise<void> {
	await page.goto(`${APP}/assignments/${id}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByText(title).first()).toBeVisible({ timeout: 60_000 })
}

test.describe('assignments: hand-in status and peer review on the assignment page', () => {
	test.describe.configure({ mode: 'serial', timeout: 300_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	const learner = (i: number) => `lq-roster-${run}-${String(i).padStart(2, '0')}`
	const handInTitle = `Betoog schrijven ${run}`
	const roundRobinTitle = `Peer review rond ${run}`
	const manualTitle = `Peer review handmatig ${run}`
	const plainTitle = `Zonder peer review ${run}`
	let handInId = ''
	let roundRobinId = ''
	let manualId = ''
	let plainId = ''
	let pupil: TempUser

	test.beforeAll(async () => {
		// A group of 24: 18 handed in, 2 with only a draft, 4 with nothing. The
		// pupil who signs in later is the last of the four.
		pupil = await fx.user('pupil', [])
		const learners = Array.from({ length: 24 }, (_, i) => learner(i + 1))
		learners[23] = pupil.id
		const courseId = await fx.object('course', {
			code: `NE-${run}`,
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
			name: `Klas 4b ${run}`,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: learners,
			teacherIds: [],
		})
		handInId = await fx.object('assignment', {
			title: handInTitle,
			instructions: 'Schrijf een betoog van 600 woorden.',
			maxPoints: 10,
			courseId,
			cohortId,
			dueAt: '2099-03-14T17:00:00Z',
			lifecycle: 'published',
		})
		for (let i = 1; i <= 20; i++) {
			await fx.object('submission', {
				assignmentId: handInId,
				learnerIds: [learner(i)],
				...(i <= 18 ? { lifecycle: 'submitted' } : {}),
			})
		}

		// Two peer review assignments over the same group, and one without.
		roundRobinId = await fx.object('assignment', {
			title: roundRobinTitle,
			maxPoints: 10,
			cohortId,
			dueAt: '2099-03-14T17:00:00Z',
			peerReviewEnabled: true,
			peerReviewAllocationStrategy: 'round-robin',
			peerReviewersPerSubmission: 2,
			peerReviewAnonymity: 'blind',
			courseId,
			rubricId,
			lifecycle: 'published',
		})
		for (let i = 1; i <= 4; i++) {
			await fx.object('submission', {
				assignmentId: roundRobinId,
				learnerIds: [learner(i)],
				lifecycle: 'submitted',
			})
		}
		manualId = await fx.object('assignment', {
			title: manualTitle,
			maxPoints: 10,
			cohortId,
			peerReviewEnabled: true,
			peerReviewAllocationStrategy: 'manual',
			peerReviewersPerSubmission: 1,
		})
		plainId = await fx.object('assignment', {
			title: plainTitle,
			maxPoints: 10,
			cohortId,
			peerReviewEnabled: false,
		})
	})

	test.afterAll(async () => {
		const reviews = await fx
			.find('peer-review', { assignmentId: roundRobinId })
			.catch(() => [])
		for (const review of reviews) fx.adopt('peer-review', String(review.id))
		await fx.teardown()
	})

	// @e2e assignments::six-of-twenty-four-have-not-handed-in
	test('the teacher reads 18 of 24 handed in, 2 started and 4 not started', async ({
		loggedInPage: page,
	}) => {
		await openAssignment(page, handInId, handInTitle)
		const section = page.locator('.hand-in-status')
		await expect(section.getByText('18 of 24 handed in')).toBeVisible({
			timeout: 60_000,
		})
		const rows = section.locator('.hand-in-status__row')
		await expect(rows).toHaveCount(6)
		// Started first, then not started, each in roster order.
		for (const i of [19, 20]) {
			await expect(rows.filter({ hasText: learner(i) })).toContainText(
				'Started, not handed in',
			)
		}
		for (const id of [learner(21), learner(22), learner(23), pupil.id]) {
			await expect(rows.filter({ hasText: id })).toContainText('Not started')
		}
		// Nobody who handed in is listed, and nobody is overdue before the date.
		for (const i of [1, 9, 18]) {
			await expect(rows.filter({ hasText: learner(i) })).toHaveCount(0)
		}
		await expect(section.getByText('Overdue')).toHaveCount(0)
	})

	// @e2e assignments::a-pupil-does-not-see-the-roster
	test('a pupil opens the same assignment and sees no hand-in status', async ({
		browser,
	}) => {
		const page = await signInAs(browser, pupil)
		try {
			await openAssignment(page, handInId, handInTitle)
			// The staff gate reads the initial state at mount, so once the
			// title shows the section's absence is final; no wait needed.
			await expect(page.locator('.hand-in-status')).toHaveCount(0)
			await expect(page.getByText(/of 24 handed in/)).toHaveCount(0)
			await expect(page.getByText(learner(21))).toHaveCount(0)
		} finally {
			await page.context().close()
		}
	})

	// @e2e assignments::a-teacher-allocates-reviewers
	test('the teacher allocates reviewers and reads how many were made', async ({
		loggedInPage: page,
	}) => {
		await openAssignment(page, roundRobinId, roundRobinTitle)
		const section = page.locator('.peer-review-allocation')
		await expect(section).toContainText('Each submission gets 2 reviewers', {
			timeout: 60_000,
		})
		await section.getByRole('button', { name: 'Allocate reviewers' }).click()
		// Four hand-ins with two reviewers each.
		await expect(
			section.getByText('8 reviews allocated across 4 submissions.'),
		).toBeVisible({ timeout: 60_000 })

		const reviews = await fx.find('peer-review', { assignmentId: roundRobinId })
		expect(reviews).toHaveLength(8)
		const authorOf = new Map<string, string>()
		for (const s of await fx.find('submission', {
			assignmentId: roundRobinId,
		})) {
			authorOf.set(String(s.id), String((s.learnerIds ?? [])[0] ?? ''))
		}
		for (const review of reviews) {
			expect(authorOf.has(String(review.submissionId))).toBe(true)
			expect(review.reviewerId, 'nobody reviews their own work').not.toBe(
				authorOf.get(String(review.submissionId)),
			)
		}
	})

	// @e2e assignments::manual-allocation-offers-no-button
	test('a manual assignment says reviewers are added by hand, with no button', async ({
		loggedInPage: page,
	}) => {
		await openAssignment(page, manualId, manualTitle)
		const section = page.locator('.peer-review-allocation')
		await expect(
			section.getByText('Add reviewers by hand from the peer reviews list.'),
		).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			section.getByRole('button', { name: 'Allocate reviewers' }),
		).toHaveCount(0)
	})

	// @e2e assignments::pupils-and-assignments-without-peer-review-show-nothing
	test('no peer review section without peer review, nor for a pupil', async ({
		loggedInPage: page,
		browser,
	}) => {
		await openAssignment(page, plainId, plainTitle)
		// The teacher's hand-in status is there, the peer review section is not.
		await expect(page.locator('.hand-in-status')).toBeVisible({
			timeout: 60_000,
		})
		// Both sections read the assignment on mount; wait until the hand-in
		// section has finished, so the absence below is judged after loading.
		await expect(page.locator('.hand-in-status .loading-icon')).toHaveCount(0, {
			timeout: 60_000,
		})
		await expect(page.locator('.peer-review-allocation')).toHaveCount(0)

		const pupilPage = await signInAs(browser, pupil)
		try {
			await openAssignment(pupilPage, roundRobinId, roundRobinTitle)
			// A pupil fails the staff gate at mount, so the section never loads.
			await expect(pupilPage.locator('.peer-review-allocation')).toHaveCount(0)
			await expect(
				pupilPage.getByRole('button', { name: 'Allocate reviewers' }),
			).toHaveCount(0)
		} finally {
			await pupilPage.context().close()
		}
	})
})
