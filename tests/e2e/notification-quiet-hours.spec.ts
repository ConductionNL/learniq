/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Quiet hours through OpenRegister's delivery window
 * (notification-quiet-hours-through-openregister, task 2.2). A teacher with
 * no delivery window turns quiet hours on from 22:00 to 07:00 in learniq's
 * settings dialog, reloads, and reads the same values back, switched on. The
 * window is also read from `GET /apps/openregister/api/notification-delivery-window`
 * as her, so the values come from OpenRegister and not from the browser.
 *
 * The block is nextcloud-vue's CnQuietHours (nextcloud-vue #2307), drawn by
 * CnNotificationPreferences because learniq's CnAppRoot sets `quietHours`.
 * Written, runs in the nightly: it skips on an install whose nextcloud-vue
 * does not draw the block yet (no `cn-quiet-hours` in the dialog).
 *
 * Covers:
 *   @e2e openspec/specs/scholiq-notifications/spec.md#scenario-a-teacher-sets-quiet-hours
 *   @e2e openspec/specs/scholiq-notifications/spec.md#scenario-turning-quiet-hours-off-clears-the-window
 *   @e2e openspec/specs/scholiq-notifications/spec.md#scenario-a-refused-value-is-explained
 *   @e2e openspec/specs/scholiq-notifications/spec.md#scenario-an-openregister-without-the-endpoint
 */
import type { APIRequestContext, Browser, Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { apiAs, LiveFixtures, signInAs } from './live-fixtures.ts'

const WINDOW = '/index.php/apps/openregister/api/notification-delivery-window'

/**
 * Open learniq and its user settings dialog, on the quiet-hours block.
 *
 * @param page A signed-in page.
 * @return The quiet-hours section.
 */
async function openQuietHours(page: Page) {
	await page.goto('/index.php/apps/learniq/')
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	// The settings foldout is collapsed; its entries are attached, not visible.
	await nav.locator('[data-testid="cn-nav-settings"]').click()
	await nav.locator('[data-testid="cn-nav-personal-settings"]').click()
	const dialog = page.getByRole('dialog')
	await expect(dialog.getByText('Notifications').first()).toBeVisible({
		timeout: 30_000,
	})
	return dialog.locator('[data-testid="cn-quiet-hours"]')
}

test.describe('quiet hours through the delivery window', () => {
	const fx = new LiveFixtures()
	let teacher: TempUser
	let api: APIRequestContext

	test.beforeAll(async () => {
		teacher = await fx.user('quiet', ['instructors'])
		api = await apiAs(teacher.id, teacher.password)
	})

	test.afterAll(async () => {
		// Clear her window, then remove her.
		await api?.put(WINDOW, { data: { enabled: false } }).catch(() => null)
		await api?.dispose()
		await fx.teardown()
	})

	// @e2e openspec/specs/scholiq-notifications/spec.md#scenario-a-teacher-sets-quiet-hours
	test('a teacher sets 22:00 to 07:00 and reads it back after a reload', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const none = await api.get(WINDOW)
		expect(none.status(), await none.text()).toBe(200)
		expect((await none.json()).enabled).toBe(false)

		const page = await signInAs(browser, teacher)
		let section = await openQuietHours(page)
		test.skip(
			!(await section.waitFor({ state: 'visible', timeout: 15_000 }).then(
				() => true,
				() => false,
			)),
			'This build of nextcloud-vue draws no quiet-hours block yet (needs the release with CnQuietHours, nextcloud-vue #2307).',
		)
		// NcCheckboxRadioSwitch draws a switch whose input sits under its label,
		// so click the label the way a user does, then read the switch's state.
		const toggle = section.getByRole('switch', { name: 'Turn on quiet hours' })
		await section.getByText('Turn on quiet hours', { exact: true }).click()
		await expect(toggle).toBeChecked()
		await section.getByLabel('Begin').fill('22:00')
		await section.getByLabel('End').fill('07:00')
		await section.getByRole('button', { name: 'Save' }).click()

		// OpenRegister holds the window, with her browser's time zone.
		await expect
			.poll(async () => (await (await api.get(WINDOW)).json()).enabled, {
				timeout: 15_000,
			})
			.toBe(true)
		const stored = await (await api.get(WINDOW)).json()
		expect(stored.start).toBe('22:00')
		expect(stored.end).toBe('07:00')
		expect(String(stored.timezone ?? '')).not.toBe('')

		// Reopen the panel after a reload: the values come back from OpenRegister.
		await page.reload()
		section = await openQuietHours(page)
		await expect(
			section.getByRole('switch', { name: 'Turn on quiet hours' }),
		).toBeChecked()
		await expect(section.getByLabel('Begin')).toHaveValue('22:00')
		await expect(section.getByLabel('End')).toHaveValue('07:00')
		await page.context().close()
	})

	/**
	 * Sign in as the teacher and open the quiet-hours block, skipping the test
	 * on a build of nextcloud-vue that draws none.
	 *
	 * @param browser The Playwright browser.
	 * @return The page and the quiet-hours section.
	 */
	async function openAsTeacher(browser: Browser) {
		const page = await signInAs(browser, teacher)
		const section = await openQuietHours(page)
		test.skip(
			!(await section.waitFor({ state: 'visible', timeout: 15_000 }).then(
				() => true,
				() => false,
			)),
			'This build of nextcloud-vue draws no quiet-hours block yet (needs the release with CnQuietHours, nextcloud-vue #2307).',
		)
		return { page, section }
	}

	// @e2e openspec/specs/scholiq-notifications/spec.md#scenario-turning-quiet-hours-off-clears-the-window
	test('turning quiet hours off sends enabled false and a later read answers false', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const on = await api.put(WINDOW, {
			data: {
				enabled: true,
				start: '22:00',
				end: '07:00',
				timezone: 'Europe/Amsterdam',
			},
		})
		expect(on.status(), await on.text()).toBe(200)

		const { page, section } = await openAsTeacher(browser)
		const toggle = section.getByRole('switch', { name: 'Turn on quiet hours' })
		await expect(toggle).toBeChecked()
		const sent = page.waitForRequest(
			(request) =>
				request.url().includes('notification-delivery-window')
				&& request.method() === 'PUT',
		)
		await section.getByText('Turn on quiet hours', { exact: true }).click()
		await expect(toggle).not.toBeChecked()
		await section.getByRole('button', { name: 'Save' }).click()
		expect((await sent).postDataJSON().enabled).toBe(false)

		await expect
			.poll(async () => (await (await api.get(WINDOW)).json()).enabled, {
				timeout: 15_000,
			})
			.toBe(false)
		await page.context().close()
	})

	// @e2e openspec/specs/scholiq-notifications/spec.md#scenario-a-refused-value-is-explained
	test('a value OpenRegister refuses is explained next to the fields and what was typed stays', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const { page, section } = await openAsTeacher(browser)
		await page.route('**/notification-delivery-window', async (route) => {
			if (route.request().method() !== 'PUT') {
				await route.continue()
				return
			}
			await route.fulfill({
				status: 422,
				contentType: 'application/json',
				body: JSON.stringify({
					error: 'The end time must differ from the begin time.',
				}),
			})
		})
		const toggle = section.getByRole('switch', { name: 'Turn on quiet hours' })
		if (!(await toggle.isChecked())) {
			await section.getByText('Turn on quiet hours', { exact: true }).click()
		}
		await section.getByLabel('Begin').fill('22:00')
		await section.getByLabel('End').fill('22:00')
		await section.getByRole('button', { name: 'Save' }).click()

		await expect(
			section.locator('[data-testid="cn-quiet-hours-error"]'),
		).toContainText('The end time must differ from the begin time.')
		await expect(section.getByLabel('Begin')).toHaveValue('22:00')
		await expect(section.getByLabel('End')).toHaveValue('22:00')
		await page.context().close()
	})

	// @e2e openspec/specs/scholiq-notifications/spec.md#scenario-an-openregister-without-the-endpoint
	test('an OpenRegister without the delivery-window endpoint says so and the notification switches keep working', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const { page, section } = await openAsTeacher(browser)
		await page.route('**/notification-delivery-window', (route) =>
			route.fulfill({
				status: 404,
				contentType: 'application/json',
				body: '{}',
			}),
		)
		const toggle = section.getByRole('switch', { name: 'Turn on quiet hours' })
		if (!(await toggle.isChecked())) {
			await section.getByText('Turn on quiet hours', { exact: true }).click()
		}
		await section.getByLabel('Begin').fill('22:00')
		await section.getByLabel('End').fill('07:00')
		await section.getByRole('button', { name: 'Save' }).click()

		await expect(section).toContainText(
			'Your Nextcloud does not enforce quiet hours yet',
		)

		// The per-notification checkboxes outside the quiet-hours block still answer.
		const stream = page
			.getByRole('dialog')
			.getByRole('checkbox', {
				name: 'Issued to learner over In the activity stream',
			})
		await expect(stream).toBeVisible()
		const before = await stream.isChecked()
		await stream.evaluate((el: HTMLElement) => el.click())
		await expect(stream).toBeChecked({ checked: !before })
		await page.context().close()
	})
})
