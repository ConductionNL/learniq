/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * assessment: the proctoring flag review queue, flag wording and decisions.
 * proctoring-review.spec.ts covers who reaches the queue and the allow / annul
 * round trip; this file covers how a flag reads, what an annulment stamps
 * (and leaves alone), and that a decision stays. The queue is a declared index
 * page: one row per pending flag, decided from the row's actions menu.
 *
 * Covers:
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-flag-reads-as-a-sentence
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-reviewer-annuls-a-flag
 *   @e2e openspec/specs/assessment/spec.md#scenario-a-decision-is-not-changed-afterwards
 */

import type { Locator, Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { apiAs, LiveFixtures, signInAs } from './live-fixtures.ts'

const SESSIONS =
	'/index.php/apps/openregister/api/objects/learniq/proctoring-session'
const QUEUE = '/index.php/apps/learniq/assessments/proctoring/review'

/**
 * Choose a row action from a queue row's actions menu.
 *
 * @param page   The signed-in page.
 * @param row    The flag's row.
 * @param action The menu item's name.
 */
async function decide(page: Page, row: Locator, action: RegExp): Promise<void> {
	await row.getByRole('button', { name: /actions|acties/i }).click()
	await page.getByRole('menuitem', { name: action }).click()
}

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
		const rows = page.getByRole('row').filter({ hasText: learner.id })
		const tab = rows.filter({ hasText: 'Switched tab or minimised the window' })
		await expect(tab).toBeVisible({ timeout: 60_000 })
		await expect(tab.getByRole('cell', { name: '12', exact: true })).toBeVisible()
		// The raw kind value is never what the reviewer reads.
		await expect(rows.filter({ hasText: 'tab-hidden' })).toHaveCount(0)
		await expect(
			rows
				.filter({ hasText: 'Window lost focus' })
				.getByRole('cell', { name: '15', exact: true }),
		).toBeVisible()
	})

	// @e2e openspec/specs/assessment/spec.md#scenario-a-reviewer-annuls-a-flag
	test('a compliance officer annuls a flag and the attempt is left alone', async ({
		browser,
	}) => {
		const before = await fx.read('assessment-result', resultId)
		const page = await signInAs(browser, officer)
		await page.goto(QUEUE)
		const row = page
			.getByRole('row')
			.filter({ hasText: learner.id })
			.filter({ hasText: 'Window lost focus' })
		await decide(page, row, /^(Annul|Annuleren)$/)
		// Annul asks first.
		await page
			.getByRole('dialog')
			.getByRole('button', { name: /annul|confirm|bevestig|ok/i })
			.last()
			.click()
		await expect(row).toHaveCount(0)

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
		const row = page
			.getByRole('row')
			.filter({ hasText: learner.id })
			.filter({ hasText: 'Switched tab or minimised the window' })
		await decide(page, row, /^(Allow|Toestaan)$/)
		await expect(row).toHaveCount(0)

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
		// ... and the decided flag stays out of the queue after a reload.
		await page.reload()
		await expect(
			page.getByRole('row').filter({ hasText: learner.id }).first(),
		).toBeVisible({ timeout: 60_000 })
		await expect(row).toHaveCount(0)
		await page.context().close()
	})
})
