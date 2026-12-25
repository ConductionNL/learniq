/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The assessment detail page: the accommodations a teacher sees on a test.
 *
 * Covers:
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-teacher-sees-a-learners-approved-accommodation-on-the-assessment
 */
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('assessment detail surfaces', () => {
	test.describe.configure({ mode: 'serial' })

	const fx = new LiveFixtures()
	let examId = ''
	let examTitle = ''
	let learnerId = ''
	let otherLearnerId = ''

	test.beforeAll(async () => {
		learnerId = (await fx.user('learner', ['learners'])).id
		otherLearnerId = (await fx.user('other', ['learners'])).id
		const itemId = await fx.object('item', {
			title: `1/2 + 1/4 ${fx.run}`,
			interactionType: 'choice',
			qtiBody: '<p>1/2 + 1/4 = ?</p>',
			maxScore: 1,
			correctResponse: { value: 'B' },
		})
		examTitle = `Toets blok 3 ${fx.run}`
		examId = await fx.object('exam', {
			title: examTitle,
			itemRefs: [{ itemId, points: 1 }],
		})
		await fx.object('exam-accommodation', {
			learnerId,
			submittedBy: learnerId,
			assessmentId: examId,
			accommodationKind: 'extra-time-percentage',
			value: 25,
			lifecycle: 'approved',
		})
		// An approved accommodation on another test must not show here.
		const otherExamId = await fx.object('exam', {
			title: `Herkansing ${fx.run}`,
			itemRefs: [{ itemId, points: 1 }],
		})
		await fx.object('exam-accommodation', {
			learnerId: otherLearnerId,
			submittedBy: otherLearnerId,
			assessmentId: otherExamId,
			accommodationKind: 'extra-time-percentage',
			value: 50,
			lifecycle: 'approved',
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/assessment/spec.md#scenario-a-teacher-sees-a-learners-approved-accommodation-on-the-assessment
	test('an approved accommodation shows on the test it names', async ({
		page,
	}) => {
		await page.goto(`${APP}/assessments/${examId}`)
		await expect(page.getByText(examTitle).first()).toBeVisible({
			timeout: 60_000,
		})
		await page.getByRole('tab', { name: /Accommodations/i }).click()
		await expect(page.getByText(learnerId).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByText(otherLearnerId)).toHaveCount(0)
	})
})
