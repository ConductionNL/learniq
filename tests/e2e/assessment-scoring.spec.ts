/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * assessment: the "Score open answers" screen (AssessmentScoringView). A
 * teacher reaches it from a test's results list, scores one open question
 * for every handed-in attempt, moves on to the next question, and grades the
 * attempts that are fully scored.
 *
 * The test, its items and the handed-in attempts are made through
 * OpenRegister's object API and the `submit` transition (what the test screen
 * does when a learner hands in); every assertion reads the page the teacher
 * sees, or the stored attempt after a save from that page.
 *
 * Covers:
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-teacher-scores-an-essay-and-grades-the-attempt
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-teacher-marks-question-3-for-the-whole-class
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-score-above-the-maximum-is-refused
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { createObject } from './or-api.ts'

const APP = '/index.php/apps/learniq'
const OBJECTS = '/index.php/apps/openregister/api/objects'

/** A short unique tag, so parallel and repeated runs never collide. */
function tag(): string {
	return (
		Date.now().toString(36).slice(-5)
		+ Math.floor(Math.random() * 1e3).toString(36)
	)
}

/** Create or skip: a schema that did not import is an instance problem, not a red. */
async function make(
	page: Page,
	slug: string,
	body: Record<string, unknown>,
): Promise<string> {
	const id = await createObject(page, slug, body)
	test.skip(!id, `The ${slug} schema is not writable on this instance.`)
	return id as string
}

/** Hand in an attempt the way the test screen does: the `submit` transition. */
async function handIn(page: Page, resultId: string): Promise<void> {
	const resp = await page.request.post(`${OBJECTS}/${resultId}/transition`, {
		headers: { 'OCS-APIRequest': 'true' },
		data: { action: 'submit' },
	})
	expect(resp.ok(), `submit ${resultId} -> ${resp.status()}`).toBeTruthy()
}

/** Read one stored attempt. */
async function readResult(page: Page, id: string): Promise<Record<string, any>> {
	const resp = await page.request.get(`${OBJECTS}/learniq/assessment-result/${id}`)
	expect(resp.ok()).toBeTruthy()
	return await resp.json()
}

type Question = { title: string; max: number }

/**
 * A test of open questions and one handed-in attempt per learner, each
 * answering every question with "<learner> answers <question>".
 */
async function seedTest(
	page: Page,
	questions: Question[],
	learners: string[],
): Promise<{ assessmentId: string; itemIds: string[]; resultIds: string[] }> {
	const t = tag()
	const itemIds: string[] = []
	for (const q of questions) {
		itemIds.push(
			await make(page, 'item', {
				title: `${q.title} ${t}`,
				interactionType: 'extendedText',
				qtiBody: `<p>${q.title}</p>`,
				maxScore: q.max,
				correctResponse: null,
			}),
		)
	}
	const assessmentId = await make(page, 'exam', {
		title: `Open questions ${t}`,
		itemRefs: itemIds.map((itemId, i) => ({ itemId, points: questions[i].max })),
	})
	const resultIds: string[] = []
	for (const learner of learners) {
		const id = await make(page, 'assessment-result', {
			assessmentId,
			learnerId: learner,
			responses: itemIds.map((itemId, i) => ({
				itemId,
				response: { value: `${learner} answers ${questions[i].title}` },
			})),
		})
		await handIn(page, id)
		resultIds.push(id)
	}
	return { assessmentId, itemIds, resultIds }
}

test.describe('assessment: score open answers', () => {
	test('a teacher scores an essay from the results list and grades the attempt', async ({
		loggedInPage: page,
	}) => {
		const learner = `pupil-essay-${tag()}`
		const { assessmentId, itemIds, resultIds } = await seedTest(
			page,
			[{ title: 'Essay on the water cycle', max: 4 }],
			[learner],
		)

		// GIVEN a submitted attempt with an unscored essay answer, the
		// results list offers "Score open answers".
		await page.goto(`${APP}/assessments/${assessmentId}/results`)
		await expect(
			page
				.getByRole('link', { name: learner })
				.or(page.getByText(learner))
				.first(),
		).toBeVisible()
		await page
			.getByTestId('cn-actions')
			.getByRole('button', { name: 'Actions' })
			.click()
		await page.getByRole('menuitem', { name: 'Score open answers' }).click()
		await expect(page).toHaveURL(
			new RegExp(`/assessments/${assessmentId}/scoring`),
		)

		await expect(
			page.getByText(/Question 1 of 1: Essay on the water cycle/),
		).toBeVisible()
		await expect(page.getByText('Maximum score: 4')).toBeVisible()
		await expect(
			page.getByText(`${learner} answers Essay on the water cycle`),
		).toBeVisible()

		// Nothing is scored yet, so nothing can be graded.
		const grade = page.getByRole('button', {
			name: /Grade \d+ finished attempt/,
		})
		await expect(grade).toBeDisabled()

		// WHEN the teacher enters a score and saves
		await page.getByLabel(`Score for ${learner}`).fill('3')
		await page.getByRole('button', { name: 'Save scores' }).click()
		await expect(page.getByText('1 score saved.')).toBeVisible()

		// THEN the manualScore is stored on the attempt
		const saved = await readResult(page, resultIds[0])
		const response = saved.responses.find((r: any) => r.itemId === itemIds[0])
		expect(response.manualScore).toBe(3)
		expect(response.response.value).toBe(
			`${learner} answers Essay on the water cycle`,
		)

		// AND the attempt can be graded
		await expect(
			page.getByRole('button', { name: 'Grade 1 finished attempt' }),
		).toBeEnabled()
		await page.getByRole('button', { name: 'Grade 1 finished attempt' }).click()
		// The graded attempt leaves the list, and with it the last one to score.
		await expect(page.getByText('Nothing to score')).toBeVisible()
		expect((await readResult(page, resultIds[0])).lifecycle).toBe('graded')
	})

	test('a teacher scores one question for the whole class, then the next question', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const learners = [`pupil-a-${t}`, `pupil-b-${t}`, `pupil-c-${t}`]
		const { assessmentId, itemIds, resultIds } = await seedTest(
			page,
			[
				{ title: 'Why do leaves fall', max: 2 },
				{ title: 'Describe a food chain', max: 5 },
			],
			learners,
		)

		await page.goto(`${APP}/assessments/${assessmentId}/scoring`)

		// The page shows question 1 of 2 with every learner's answer to it.
		await expect(
			page.getByText(/Question 1 of 2: Why do leaves fall/),
		).toBeVisible()
		for (const learner of learners) {
			await expect(
				page.getByText(`${learner} answers Why do leaves fall`),
			).toBeVisible()
		}
		await expect(page.getByText(/answers Describe a food chain/)).toHaveCount(0)

		// The teacher scores all answers to question 1 and saves.
		const scores = [2, 1, 0]
		for (const [i, learner] of learners.entries()) {
			await page.getByLabel(`Score for ${learner}`).fill(String(scores[i]))
		}
		await page.getByRole('button', { name: 'Save scores' }).click()
		await expect(page.getByText('3 scores saved.')).toBeVisible()

		// Each attempt's manualScore for question 1 is stored, question 2 is untouched.
		for (const [i, id] of resultIds.entries()) {
			const saved = await readResult(page, id)
			const q1 = saved.responses.find((r: any) => r.itemId === itemIds[0])
			const q2 = saved.responses.find((r: any) => r.itemId === itemIds[1])
			expect(q1.manualScore).toBe(scores[i])
			expect(q2.manualScore ?? null).toBeNull()
		}

		// Only question 1 is scored, so no attempt can be graded yet.
		await expect(
			page.getByRole('button', { name: /Grade \d+ finished attempt/ }),
		).toBeDisabled()

		// After "Next question" the page shows question 2 with the answers to it.
		await page.getByRole('button', { name: 'Next question' }).click()
		await expect(
			page.getByText(/Question 2 of 2: Describe a food chain/),
		).toBeVisible()
		await expect(page.getByText('Maximum score: 5')).toBeVisible()
		for (const learner of learners) {
			await expect(
				page.getByText(`${learner} answers Describe a food chain`),
			).toBeVisible()
			await expect(page.getByLabel(`Score for ${learner}`)).toHaveValue('')
		}
		await expect(
			page.getByRole('button', { name: 'Next question' }),
		).toBeDisabled()

		// Back on question 1 the saved scores are shown.
		await page.getByRole('button', { name: 'Previous question' }).click()
		await expect(page.getByLabel(`Score for ${learners[0]}`)).toHaveValue('2')
	})

	test('a score above the maximum is refused and not saved', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const learners = [`pupil-over-${t}`, `pupil-ok-${t}`]
		const { assessmentId, itemIds, resultIds } = await seedTest(
			page,
			[{ title: 'Name three planets', max: 4 }],
			learners,
		)

		await page.goto(`${APP}/assessments/${assessmentId}/scoring`)
		await expect(
			page.getByText(/Question 1 of 1: Name three planets/),
		).toBeVisible()

		// WHEN the teacher enters 5 for one learner
		const over = page.getByLabel(`Score for ${learners[0]}`)
		await over.fill('5')
		await page.getByLabel(`Score for ${learners[1]}`).fill('4')

		// THEN the field says the score is higher than the maximum
		await expect(
			page.getByText('The score is higher than the maximum.'),
		).toBeVisible()
		await expect(over).toHaveAttribute('aria-invalid', 'true')
		await expect(
			page.getByRole('button', { name: 'Save scores' }),
		).toBeDisabled()

		// AND that score is not saved: nothing was written for either learner.
		for (const id of resultIds) {
			const saved = await readResult(page, id)
			expect(
				saved.responses.find((r: any) => r.itemId === itemIds[0]).manualScore
					?? null,
			).toBeNull()
		}

		// Correcting it to the maximum lets the save through.
		await over.fill('4')
		await expect(
			page.getByText('The score is higher than the maximum.'),
		).toHaveCount(0)
		await page.getByRole('button', { name: 'Save scores' }).click()
		await expect(page.getByText('2 scores saved.')).toBeVisible()
		const saved = await readResult(page, resultIds[0])
		expect(
			saved.responses.find((r: any) => r.itemId === itemIds[0]).manualScore,
		).toBe(4)
	})
})
