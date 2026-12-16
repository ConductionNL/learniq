/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * assessment: the proctoring flag review queue, flag wording and decisions.
 * proctoring-review.spec.ts covers who reaches the queue and the allow / annul
 * round trip; this file covers how a flag reads, what an annulment stamps
 * (and leaves alone), and that a decision stays.
 *
 * Covers:
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-flag-reads-as-a-sentence
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-reviewer-annuls-a-flag
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-decision-is-not-changed-afterwards
 */

import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { apiAs, LiveFixtures, signInAs } from './live-fixtures.ts'

const SESSIONS =
	'/index.php/apps/openregister/api/objects/learniq/proctoring-session'
const QUEUE = '/index.php/apps/learniq/assessments/proctoring/review'

test.describe('proctoring flags: wording and decisions', () => {
	test.describe.configure({ mode: 'serial' })

	const fx = new LiveFixtures()
	let learner: TempUser
	let officer: TempUser
	let resultId = ''
	let sessionId = ''
	let startedAt = ''

	test.beforeAll(async () => {
		learner = await fx.user('learner', ['learners'])
		officer = await fx.user('officer', ['compliance-officers'])
		const [exam] = await fx.find('exam', {})
		const [seeded] = await fx.find('assessment-result', {})
		expect(seeded, 'a seeded assessment result').toBeTruthy()
		// A result of its own that started 40 minutes ago; the flag below came
		// 12 minutes into it.
		const started = Date.now() - 40 * 60 * 1000
		startedAt = new Date(started).toISOString()
		resultId = await fx.object('assessment-result', {
			assessmentId: exam?.id ?? seeded.assessmentId,
			learnerId: learner.id,
			startedAt,
			responses: [],
		})
		sessionId = await fx.object('proctoring-session', {
			assessmentResultId: resultId,
			learnerId: learner.id,
			provider: 'native',
			flags: [
				{
					flagId: `a-${fx.run}`,
					kind: 'tab-hidden',
					severity: 'medium',
					occurredAt: new Date(started + 12 * 60 * 1000).toISOString(),
					reviewDecision: 'pending',
				},
				{
					flagId: `b-${fx.run}`,
					kind: 'window-blur',
					severity: 'low',
					occurredAt: new Date(started + 15 * 60 * 1000).toISOString(),
					reviewDecision: 'pending',
				},
				// Kept pending so the session stays in the queue after the
				// other two are decided (a session with no open flag leaves it).
				{
					flagId: `c-${fx.run}`,
					kind: 'fullscreen-exit',
					severity: 'low',
					occurredAt: new Date(started + 20 * 60 * 1000).toISOString(),
					reviewDecision: 'pending',
				},
			],
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/assessment/spec.md#scenario-a-flag-reads-as-a-sentence
	test('a flag reads as a sentence with the minutes into the attempt', async ({
		loggedInPage: page,
	}) => {
		// Signed in as admin: on a sqlite sandbox a non-admin's single-result read
		// fails (JSON_CONTAINS), and the minutes come from that read.
		await page.goto(QUEUE)
		const card = page
			.locator('.proctoring-review-queue__session')
			.filter({ hasText: learner.id })
		await expect(card).toBeVisible({ timeout: 60_000 })
		const tab = card
			.locator('.proctoring-review-queue__flag')
			.filter({ hasText: 'Switched tab or minimised the window' })
		await expect(tab).toBeVisible()
		await expect(tab).toContainText('after 12 minutes')
		// The raw kind value is never what the reviewer reads.
		await expect(card).not.toContainText('tab-hidden')
		await expect(
			card
				.locator('.proctoring-review-queue__flag')
				.filter({ hasText: 'Window lost focus' }),
		).toContainText('after 15 minutes')
	})

	// @e2e openspec/specs/assessment/spec.md#scenario-a-reviewer-annuls-a-flag
	test('a compliance officer annuls a flag and the attempt is left alone', async ({
		browser,
	}) => {
		const before = await fx.read('assessment-result', resultId)
		const page = await signInAs(browser, officer)
		await page.goto(QUEUE)
		const card = page
			.locator('.proctoring-review-queue__session')
			.filter({ hasText: learner.id })
		const row = card
			.locator('.proctoring-review-queue__flag')
			.filter({ hasText: 'Window lost focus' })
		await row.getByRole('button', { name: 'Annul' }).click()
		await expect(row).toContainText(/Annulled by .+ on /)
		await expect(row.getByRole('button')).toHaveCount(0)

		const stored = await fx.read('proctoring-session', sessionId)
		const flag = stored.flags.find(
			(f: Record<string, string>) => f.flagId === `b-${fx.run}`,
		)
		expect(flag.reviewDecision).toBe('annulled')
		expect(flag.reviewedBy).toBe(officer.id)
		expect(Math.abs(Date.parse(flag.reviewedAt) - Date.now())).toBeLessThan(
			5 * 60 * 1000,
		)
		// The linked attempt is unchanged: no status, score or time moved.
		const after = await fx.read('assessment-result', resultId)
		for (const key of ['status', 'totalScore', 'startedAt', 'submittedAt']) {
			expect(after[key] ?? null, key).toEqual(before[key] ?? null)
		}
		await page.context().close()
	})

	// @e2e openspec/specs/assessment/spec.md#scenario-a-decision-is-not-changed-afterwards
	test('a decided flag cannot be turned into another decision', async ({
		browser,
	}) => {
		const page = await signInAs(browser, officer)
		await page.goto(QUEUE)
		const card = page
			.locator('.proctoring-review-queue__session')
			.filter({ hasText: learner.id })
		const row = card
			.locator('.proctoring-review-queue__flag')
			.filter({ hasText: 'Switched tab or minimised the window' })
		await row.getByRole('button', { name: 'Allow' }).click()
		await expect(row).toContainText(/Allowed by .+ on /)

		// Writing the opposite decision on the allowed flag is refused ...
		const api = await apiAs(officer.id, officer.password)
		const current = await fx.read('proctoring-session', sessionId)
		const flipped = current.flags.map((f: Record<string, string>) =>
			f.flagId === `a-${fx.run}` ? { ...f, reviewDecision: 'annulled' } : f,
		)
		const refused = await api.patch(`${SESSIONS}/${sessionId}`, {
			data: { flags: flipped },
		})
		expect(refused.status(), await refused.text()).toBeGreaterThanOrEqual(400)
		await api.dispose()

		// ... the flag still reads as allowed, also after a reload.
		const stored = await fx.read('proctoring-session', sessionId)
		expect(
			stored.flags.find(
				(f: Record<string, string>) => f.flagId === `a-${fx.run}`,
			).reviewDecision,
		).toBe('allowed')
		await page.reload()
		await expect(
			page
				.locator('.proctoring-review-queue__flag')
				.filter({ hasText: 'Switched tab or minimised the window' })
				.first(),
		).toContainText(/Allowed by .+ on /)
		await page.context().close()
	})
})
