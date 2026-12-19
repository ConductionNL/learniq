/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A learner signs off without a reason (board-dialogs spec): withdrawing from
 * the catalogue withdraws the enrolment and asks for no `withdrawReason`.
 *
 * Covers:
 *   @e2e openspec/specs/board-dialogs/spec.md#scenario-a-learner-signs-off-without-a-reason
 */
import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

test.describe('a learner withdraws from the catalogue', () => {
	test.describe.configure({ timeout: 300_000 })

	const fx = new LiveFixtures()
	const name = `board dialogs withdraw ${fx.run}`
	let courseId = ''

	test.afterAll(async () => {
		if (courseId !== '') {
			for (const e of await fx
				.find('enrolment', { courseId })
				.catch(() => [])) {
				fx.adopt('enrolment', String(e.id))
			}
		}
		await fx.teardown()
	})

	// @e2e openspec/specs/board-dialogs/spec.md#scenario-a-learner-signs-off-without-a-reason
	test('the enrolment is withdrawn with no withdraw reason', async ({
		browser,
	}) => {
		const learner = await fx.user('learner', ['learners'])
		await fx.object('learner-profile', { ncUserId: learner.id })
		courseId = await fx.object('course', {
			code: `BDWD-${fx.run}`.toUpperCase().slice(0, 20),
			name,
			level: 'corporate',
			language: 'nl',
			lifecycle: 'published',
			selfEnrolment: 'open',
		})

		const page = await signInAs(browser, learner)
		await page.goto('/index.php/apps/learniq/catalogue', {
			waitUntil: 'domcontentloaded',
		})
		await page.getByLabel('Search courses').fill(name)
		await page.getByRole('button', { name: 'Search', exact: true }).click()
		const card = page.locator('.course-catalogue__card', { hasText: name })
		await expect(card).toHaveCount(1, { timeout: 60_000 })

		await card.getByRole('button', { name: 'Sign up', exact: true }).click()
		await expect(card.getByText('You are signed up')).toBeVisible({
			timeout: 30_000,
		})
		const [enrolment] = await fx.find('enrolment', { courseId })
		expect(enrolment.lifecycle).toBe('active')

		await card.getByRole('button', { name: 'Withdraw', exact: true }).click()
		await expect(
			card.getByRole('button', { name: 'Sign up', exact: true }),
		).toBeVisible({ timeout: 30_000 })

		const after = await fx.read('enrolment', String(enrolment.id))
		expect(after.lifecycle).toBe('withdrawn')
		expect(after.withdrawReason ?? '').toBe('')
		await page.context().close()
	})
})
