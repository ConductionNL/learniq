/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * assessment: the in-app test screen (TakeAssessmentView) keeps time and
 * attempts on the server. A learner with an approved extra-time
 * accommodation sees the server's longer deadline count down, and a learner
 * who has handed in the only attempt of a test is told the attempts are used.
 *
 * The test, its item, the accommodation and the earlier attempt are made
 * as admin through OpenRegister's object API (with the lifecycle transitions
 * the screens use); the learner is a temporary non-admin account, because
 * the server's attempt gate lets admins through.
 *
 * Covers:
 *   @e2e openspec/specs/assessment/spec.md#scenario-the-timer-counts-down-to-the-servers-deadline
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-second-attempt-on-a-one-attempt-test-is-refused
 */
import { expect, test } from './fixtures.ts'
import type { TempUser } from './live-fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

/** "mm:ss" as seconds. */
function seconds(clock: string): number {
	const [m, s] = clock.split(':').map(Number)
	return m * 60 + s
}

test.describe('assessment: the test screen enforces time and attempts', () => {
	test.describe.configure({ mode: 'serial', timeout: 300_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	let learner: TempUser

	/** Run one lifecycle transition as admin and insist it went through. */
	async function transition(id: string, action: string): Promise<void> {
		const api = await fx.api()
		const resp = await api.post(`/index.php/apps/openregister/api/objects/${id}/transition`, {
			data: { action },
		})
		expect(resp.ok(), `${action} ${id} -> ${resp.status()}`).toBeTruthy()
	}

	/** The learner's attempts at one test, adopted for teardown. */
	async function attemptsOf(assessmentId: string): Promise<Array<Record<string, any>>> {
		const rows = await fx.find('assessment-result', { assessmentId })
		for (const row of rows) fx.adopt('assessment-result', String(row.id))
		return rows.filter((row) => row.learnerId === learner.id)
	}

	/** A published one-question multiple-choice test. */
	async function seedTest(name: string, extra: Record<string, unknown>): Promise<{ assessmentId: string; itemId: string }> {
		const itemId = await fx.object('item', {
			title: `Capital of the Netherlands ${run}`,
			interactionType: 'choice',
			qtiBody: '<p>What is the capital of the Netherlands?</p>',
			maxScore: 1,
			correctResponse: { value: 'Amsterdam' },
			lifecycle: 'published',
		})
		const assessmentId = await fx.object('exam', {
			title: `${name} ${run}`,
			itemRefs: [{ itemId, points: 1 }],
			lifecycle: 'published',
			...extra,
		})
		return { assessmentId, itemId }
	}

	test.beforeAll(async () => {
		learner = await fx.user('taker', ['learners'])
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('the timer counts down from the deadline that includes 50 percent extra time', async ({
		browser,
	}) => {
		// GIVEN a 30-minute test and a learner with 50 percent extra time
		const { assessmentId } = await seedTest('Timed topography', { timeLimitMinutes: 30, maxAttempts: 1 })
		const accommodation = await fx.object('exam-accommodation', {
			learnerId: learner.id,
			submittedBy: 'guardian',
			accommodationKind: 'extra-time-percentage',
			value: 50,
			assessmentId,
		})
		await transition(accommodation, 'approve')
		await transition(accommodation, 'activate')

		// WHEN the learner starts the test
		const page = await signInAs(browser, learner)
		try {
			await page.goto(`${APP}/assessments/${assessmentId}/take`)

			// THEN the screen shows 45:00 remaining (allowing the seconds the start took)
			const timer = page.getByText(/Time remaining: \d+:\d\d/)
			await expect(timer).toBeVisible({ timeout: 60_000 })
			await expect
				.poll(async () => seconds((await timer.textContent())!.match(/(\d+:\d\d)/)![1]), { timeout: 15_000 })
				.toBeGreaterThan(45 * 60 - 120)
			expect(seconds((await timer.textContent())!.match(/(\d+:\d\d)/)![1])).toBeLessThanOrEqual(45 * 60)

			// AND the attempt's deadlineAt is 45 minutes after its server-set start
			const [attempt] = await attemptsOf(assessmentId)
			expect(attempt, 'the screen created an attempt').toBeTruthy()
			expect(Date.parse(attempt.deadlineAt) - Date.parse(attempt.startedAt)).toBe(45 * 60 * 1000)

			// AND a save by the learner that moves deadlineAt is refused
			const later = new Date(Date.parse(attempt.deadlineAt) + 60 * 60 * 1000).toISOString()
			const moved = await page.request.patch(
				`/index.php/apps/openregister/api/objects/learniq/assessment-result/${attempt.id}`,
				{ headers: { 'OCS-APIRequest': 'true' }, data: { deadlineAt: later } },
			)
			expect(moved.ok(), `PATCH deadlineAt answered ${moved.status()}`).toBeFalsy()
			const [after] = await attemptsOf(assessmentId)
			expect(Date.parse(after.deadlineAt)).toBe(Date.parse(attempt.deadlineAt))
		} finally {
			await page.context().close()
		}
	})

	test('a second attempt on a one-attempt test is refused and the screen says so', async ({
		browser,
	}) => {
		// GIVEN a test with maxAttempts 1 and a learner who has handed in one attempt
		const { assessmentId, itemId } = await seedTest('One-attempt topography', { maxAttempts: 1 })
		const first = await fx.object('assessment-result', {
			assessmentId,
			learnerId: learner.id,
			responses: [{ itemId, response: { value: 'Amsterdam' } }],
		})
		await transition(first, 'submit')

		// WHEN the learner opens the test screen to start another attempt
		const page = await signInAs(browser, learner)
		try {
			await page.goto(`${APP}/assessments/${assessmentId}/take`)

			// THEN the screen says the attempts are used
			await expect(page.getByText('You have used all attempts for this assessment.')).toBeVisible({
				timeout: 60_000,
			})
			await expect(page.getByText(/Time remaining/)).toHaveCount(0)
		} finally {
			await page.context().close()
		}

		// AND the server refused it: no second attempt exists
		const attempts = await attemptsOf(assessmentId)
		expect(attempts.map((a) => String(a.id))).toEqual([first])
	})
})
