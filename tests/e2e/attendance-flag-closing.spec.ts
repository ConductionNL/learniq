/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Closing and reading an attendance flag from its own page. A flag that was
 * reported stays reported until the municipality's MAS route is on it; a
 * closed flag offers no transition; a flag with no exchange job linked is marked reported straight away.
 *
 * Covers:
 *   @e2e openspec/specs/attendance/spec.md#scenario-a-closed-flag-offers-nothing
 *   @e2e openspec/specs/attendance/spec.md#scenario-no-exchange-is-linked
 *   @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-without-the-municipalitys-answer
 *   @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-after-the-municipality-answered
 */
import type { Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects'
// AttendanceFlagResolveGuard::DENIAL, word for word.
const DENIAL =
	"The municipality's answer to this report is not recorded yet, so the flag can not be closed. Record the MAS route first."

/**
 * Open a flag's page and wait for its header menu.
 *
 * @param page A signed-in page.
 * @param id The flag's uuid.
 */
async function openFlagPage(page: Page, id: string): Promise<void> {
	await page.goto(`/index.php/apps/learniq/attendance/flags/${id}`)
	await expect(page.getByRole('main')).toBeVisible({ timeout: 60_000 })
}

/**
 * The header menu button of a flag's page ("More" on the board look,
 * "Actions" otherwise).
 *
 * @param page A signed-in page.
 * @return The locator.
 */
function headerMenu(page: Page) {
	return page
		.getByRole('main')
		.getByRole('button', { name: /^(More|Actions)$/ })
		.first()
}

/**
 * Run one lifecycle action from the header menu.
 *
 * @param page A signed-in page.
 * @param label The transition label, as the register declares it.
 */
async function runAction(page: Page, label: string): Promise<void> {
	const menu = headerMenu(page)
	await expect(menu).toBeVisible({ timeout: 60_000 })
	await menu.click()
	await page.getByRole('menuitem', { name: label }).click()
}

test.describe('close and read an attendance flag from its page', () => {
	const fx = new LiveFixtures()
	let mentor: TempUser
	let officer: TempUser
	let thresholdId = ''

	/**
	 * A new open flag for a learner of this run.
	 *
	 * @param key A short word that keeps the learner, and so the flag, apart.
	 * @return The flag's uuid.
	 */
	async function openFlag(key: string): Promise<string> {
		return fx.object('attendance-flag', {
			learnerId: `close-${key}-${fx.run}`,
			attendanceThresholdId: thresholdId,
			windowStart: '2026-10-01',
			windowEnd: '2026-10-28',
			metricValue: 16,
			breachingRecordIds: [],
		})
	}

	/**
	 * Run a transition as admin, to put a flag in the state a step starts from.
	 *
	 * @param flagId The flag.
	 * @param action The transition.
	 * @param data Extra fields the transition asks for.
	 */
	async function transition(
		flagId: string,
		action: string,
		data: Record<string, unknown> = {},
	): Promise<void> {
		const admin = await fx.api()
		const res = await admin.post(`${OBJECTS}/${flagId}/transition`, {
			data: { action, ...data },
		})
		expect(res.status(), await res.text()).toBe(200)
	}

	test.beforeAll(async () => {
		mentor = await fx.user('mentor', ['instructors'])
		officer = await fx.user('officer', ['compliance-officers'])
		const [threshold] = await fx.find('attendance-threshold', {})
		expect(threshold, 'a seeded attendance threshold').toBeTruthy()
		thresholdId = String(threshold.id)
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-no-exchange-is-linked
	test('with no exchange linked the mentor marks the flag reported at once', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const flagId = await openFlag('nolink')
		await transition(flagId, 'startHandling')
		expect(
			(await fx.read('attendance-flag', flagId)).dataExchangeJobId ?? '',
			'no job is linked to this flag',
		).toBe('')

		const page = await signInAs(browser, mentor)
		await openFlagPage(page, flagId)
		await runAction(page, 'Mark as reported')
		await expect
			.poll(async () => (await fx.read('attendance-flag', flagId)).lifecycle, {
				timeout: 30_000,
			})
			.toBe('reported')
		await page.context().close()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-without-the-municipalitys-answer
	test('closing a reported flag without the municipality answer is refused on the page', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const flagId = await openFlag('noanswer')
		await transition(flagId, 'startHandling')
		await transition(flagId, 'report')

		const page = await signInAs(browser, officer)
		await openFlagPage(page, flagId)
		await runAction(page, 'Close')
		await expect(page.getByText(DENIAL).first()).toBeVisible({ timeout: 30_000 })
		expect((await fx.read('attendance-flag', flagId)).lifecycle).toBe('reported')
		await page.context().close()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-closing-a-flag-after-the-municipality-answered
	test('after the municipality answered the officer closes the reported flag', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const flagId = await openFlag('answered')
		await transition(flagId, 'startHandling')
		await transition(flagId, 'report')
		await transition(flagId, 'recordMunicipalityFeedback', {
			'municipalityFeedback.masRoute': 'casusoverleg',
		})

		const page = await signInAs(browser, officer)
		await openFlagPage(page, flagId)
		await runAction(page, 'Close')
		await expect
			.poll(async () => (await fx.read('attendance-flag', flagId)).lifecycle, {
				timeout: 30_000,
			})
			.toBe('resolved')
		await page.context().close()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-a-closed-flag-offers-nothing
	test('a closed flag offers no transition in its header', async ({ browser }) => {
		test.setTimeout(180_000)
		const flagId = await openFlag('closed')
		await transition(flagId, 'resolve')
		expect((await fx.read('attendance-flag', flagId)).lifecycle).toBe('resolved')

		const page = await signInAs(browser, mentor)
		await openFlagPage(page, flagId)
		await expect(page.getByText('Resolved').first()).toBeVisible({
			timeout: 60_000,
		})
		for (const label of [
			'Take up',
			'Mark as reported',
			'Close',
			"Record the municipality's answer",
		]) {
			await expect(page.getByRole('menuitem', { name: label })).toHaveCount(0)
			await expect(page.getByRole('button', { name: label, exact: true })).toHaveCount(0)
		}
		await page.context().close()
	})
})
