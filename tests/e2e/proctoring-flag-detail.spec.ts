/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The proctoring flag review queue, flag by flag: how a flag reads, what
 * annulling does to the flag and to the attempt, and that a decision stays.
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

test.describe('proctoring flag detail', () => {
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
		// The attempt started 12 minutes and 30 seconds before the flag.
		const flagAt = Date.now() - 20 * 60 * 1000
		startedAt = new Date(flagAt - (12 * 60 + 30) * 1000).toISOString()
		const [seed] = await fx.find('assessment-result', {})
		expect(seed, 'a seeded assessment result').toBeTruthy()
		resultId = await fx.object('assessment-result', {
			assessmentId: seed.assessmentId,
			learnerId: learner.id,
			attemptNumber: 1,
			startedAt,
			lifecycle: 'in-progress',
		})
		sessionId = await fx.object('proctoring-session', {
			assessmentResultId: resultId,
			learnerId: learner.id,
			provider: 'native',
			flags: [
				{
					flagId: `t-${fx.run}`,
					kind: 'tab-hidden',
					severity: 'medium',
					occurredAt: new Date(flagAt).toISOString(),
					reviewDecision: 'pending',
				},
				{
					flagId: `a-${fx.run}`,
					kind: 'fullscreen-exit',
					severity: 'low',
					occurredAt: new Date(flagAt + 60_000).toISOString(),
					reviewDecision: 'pending',
				},
			],
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/assessment/spec.md#scenario-a-flag-reads-as-a-sentence
	test('a tab-hidden flag reads in words with the minutes into the attempt', async ({
		page,
	}) => {
		// Signed in as the administrator: the attempt's start time is read
		// through the result, which a plain staff user cannot fetch one by one
		// on a SQLite instance (no JSON_CONTAINS); an administrator can.
		await page.goto(QUEUE)
		const card = page
			.locator('.proctoring-review-queue__session')
			.filter({ hasText: learner.id })
		await expect(card).toBeVisible({ timeout: 60_000 })
		const flag = card
			.locator('.proctoring-review-queue__flag')
			.filter({ hasText: 'Switched tab or minimised the window' })
		await expect(flag).toBeVisible()
		// 12 whole minutes (the 30 seconds are dropped), not 13.
		await expect(flag).toContainText(/after 12 minutes/)
		await expect(flag).not.toContainText('tab-hidden')
	})

	// @e2e openspec/specs/assessment/spec.md#scenario-a-reviewer-annuls-a-flag
	test('a compliance officer annuls a flag and the attempt is unchanged', async ({
		browser,
	}) => {
		test.setTimeout(120_000)
		const before = await fx.read('assessment-result', resultId)
		const page = await signInAs(browser, officer)
		await page.goto(QUEUE)
		const card = page
			.locator('.proctoring-review-queue__session')
			.filter({ hasText: learner.id })
		const row = card
			.locator('.proctoring-review-queue__flag')
			.filter({ hasText: 'Left full screen' })
		await row.getByRole('button', { name: 'Annul' }).click()
		await expect(row).toContainText(/Annulled by .+ on /)
		await expect(row.getByRole('button')).toHaveCount(0)

		const stored = await fx.read('proctoring-session', sessionId)
		const flag = stored.flags.find(
			(f: Record<string, string>) => f.flagId === `a-${fx.run}`,
		)
		expect(flag.reviewDecision).toBe('annulled')
		expect(flag.reviewedBy).toBe(officer.id)
		expect(Date.now() - Date.parse(flag.reviewedAt)).toBeLessThan(5 * 60_000)

		const after = await fx.read('assessment-result', resultId)
		expect(after.lifecycle).toBe(before.lifecycle)
		expect(after.startedAt).toBe(before.startedAt)
		expect(after.submittedAt ?? null).toBe(before.submittedAt ?? null)
		await page.context().close()
	})

	// @e2e openspec/specs/assessment/spec.md#scenario-a-decision-is-not-changed-afterwards
	test('a decided flag cannot be decided again', async () => {
		const api = await apiAs(officer.id, officer.password)
		const stored = await fx.read('proctoring-session', sessionId)
		const changed = stored.flags.map((f: Record<string, string>) =>
			f.flagId === `a-${fx.run}` ? { ...f, reviewDecision: 'allowed' } : f,
		)
		const refused = await api.patch(`${SESSIONS}/${sessionId}`, {
			data: { flags: changed },
		})
		expect(refused.status(), await refused.text()).toBeGreaterThanOrEqual(400)
		const after = await fx.read('proctoring-session', sessionId)
		const flag = after.flags.find(
			(f: Record<string, string>) => f.flagId === `a-${fx.run}`,
		)
		expect(flag.reviewDecision).toBe('annulled')
		await api.dispose()
	})
})
