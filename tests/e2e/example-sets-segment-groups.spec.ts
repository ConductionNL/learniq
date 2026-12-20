/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Only an administrator or an administration manager chooses the kind of
 * organisation (example-sets): two users who may both open the setup wizard,
 * because learniq's admin settings are delegated to their group, answer its
 * "What kind of organisation is this?" step. The one outside `admin` and
 * `administration-managers` is refused and nothing is written; the
 * administration manager's answer is stored with their name.
 *
 * What is real: the wizard, its post and the stored LearniqSettings record.
 * The test adds a group, two users and a delegation of learniq's admin
 * settings to that group, and removes all three afterwards, restoring the
 * delegations the instance had.
 *
 *   @e2e example-sets::a-delegated-admin-outside-both-groups
 *   @e2e example-sets::an-administration-manager
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-only-an-administrator-or-an-administration-manager-chooses-the-kind-of-organisation
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { baseUrl } from './base-url.ts'

const APP = '/index.php/apps/learniq'
const API = '/apps/learniq/api/setup'
const SETTINGS_CLASS = 'OCA\\Learniq\\Settings\\AdminSettings'
const MANAGERS = 'administration-managers'
const ADMIN = {
	username: process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.NC_ADMIN_PASS ?? 'admin',
}

const RUN = Date.now().toString(36)
const GROUP = `lq-e2e-delegates-${RUN}`
const PASSWORD = `Lq-e2e-${RUN}-Passw0rd!`
const DELEGATE = `lq-e2e-delegate-${RUN}`
const MANAGER = `lq-e2e-manager-${RUN}`

let admin: APIRequestContext
let managersGroupExisted = true
let delegationsBefore: Array<{ gid: string }> = []

/** One OCS provisioning call as the admin; fails the test on an OCS error. */
async function ocs(
	method: 'POST' | 'DELETE',
	path: string,
	form?: Record<string, string>,
) {
	const res = await admin.fetch(`/ocs/v2.php/cloud/${path}?format=json`, {
		method,
		form,
		headers: { 'OCS-APIRequest': 'true' },
	})
	return { status: res.status(), json: await res.json().catch(() => null) }
}

/** The admin's request token, read from a logged-in page. */
async function adminToken(): Promise<string> {
	const res = await admin.get('/csrftoken')
	return (await res.json()).token
}

/** The groups learniq's admin settings are delegated to now. */
async function readDelegations(): Promise<Array<{ gid: string }>> {
	const html = await (
		await admin.get('/index.php/settings/admin/admindelegation')
	).text()
	const match = html.match(
		/id="initial-state-settings-authorized-groups"\s+value="([^"]*)"/,
	)
	expect(match, 'the delegation page carries its authorized groups').not.toBeNull()
	const all: Array<{ group_id: string; class: string }> = JSON.parse(
		Buffer.from(match![1], 'base64').toString('utf8'),
	)
	return all
		.filter((row) => row.class === SETTINGS_CLASS)
		.map((row) => ({ gid: row.group_id }))
}

async function saveDelegations(groups: Array<{ gid: string }>): Promise<void> {
	const res = await admin.post(
		'/index.php/apps/settings/settings/authorizedgroups/saveSettings',
		{
			data: { newGroups: groups, class: SETTINGS_CLASS },
			headers: { requesttoken: await adminToken(), 'OCS-APIRequest': 'true' },
		},
	)
	expect(res.status(), await res.text()).toBe(200)
}

/** A fresh browser session signed in through Nextcloud's login form. */
async function signIn(browser: Browser, user: string): Promise<Page> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	// nextcloud-vue greets a new account with its "Support Learniq" dialog,
	// which takes every click; close it the way live-fixtures' signInAs() does.
	await page.addLocatorHandler(
		page.locator('[data-testid-modal="cn-support-dialog"]'),
		async (dialog) => {
			await dialog.getByRole('button', { name: /close/i }).first().click()
		},
	)
	await page.goto('/index.php/login', { waitUntil: 'domcontentloaded' })
	await page.locator('input[name="user"]').fill(user)
	await page.locator('input[name="password"]').fill(PASSWORD)
	await page.locator('button[type="submit"]').first().click()
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 30_000,
	})
	await page.evaluate(() => {
		try {
			window.localStorage.setItem('cn-support-dialog-shown:learniq', '1')
			window.localStorage.setItem('cn-walkthrough-seen:learniq', '999.0.0')
		} catch {
			// Storage refused: the locator handler above still closes it.
		}
	})
	return page
}

/** The current LearniqSettings record, newest first, read as the admin. */
async function currentSettings(): Promise<any> {
	const res = await admin.get(
		'/index.php/apps/openregister/api/objects/learniq/learniqsettings?_limit=1&_order%5B%40self.updated%5D=desc',
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	expect(res.status()).toBe(200)
	return (await res.json())?.results?.[0] ?? null
}

/** Open the wizard at its segment step, pick a kind of organisation and press Next. */
async function answerSegment(page: Page, label: string, code: string) {
	await page.goto(`${APP}/?setup=segment`, { waitUntil: 'domcontentloaded' })
	const wizard = page
		.getByRole('dialog')
		.filter({ has: page.locator('.cn-stepper__item') })
	await expect(wizard).toBeVisible({ timeout: 30_000 })
	await expect(
		wizard.locator('[data-step-id="segment"][aria-current="step"]'),
	).toBeVisible()
	await wizard
		.locator('.cn-choice-cards__cell')
		.filter({ hasText: label })
		.first()
		.click()
	await expect(
		wizard.locator(`input.cn-choice-cards__input[value="${code}"]`),
	).toBeChecked()
	const posted = page.waitForResponse(
		(res) =>
			res.url().includes(`${API}/config`) && res.request().method() === 'POST',
	)
	await wizard.getByRole('button', { name: /^Next/ }).click()
	return { wizard, response: await posted }
}

test.describe.configure({ mode: 'serial' })

test.describe('who may choose the kind of organisation', () => {
	let segmentBefore = 'corporate'

	test.beforeAll(async () => {
		admin = await playwrightRequest.newContext({
			baseURL: baseUrl(),
			httpCredentials: { ...ADMIN, send: 'always' },
		})
		segmentBefore = (await currentSettings())?.segment ?? 'corporate'

		expect((await ocs('POST', 'groups', { groupid: GROUP })).status).toBe(200)
		const managers = await ocs('POST', 'groups', { groupid: MANAGERS })
		// 102: the group exists already, which is the normal case.
		managersGroupExisted = managers.json?.ocs?.meta?.statuscode === 102
		for (const user of [DELEGATE, MANAGER]) {
			expect(
				(await ocs('POST', 'users', { userid: user, password: PASSWORD }))
					.status,
			).toBe(200)
			expect(
				(await ocs('POST', `users/${user}/groups`, { groupid: GROUP }))
					.status,
			).toBe(200)
		}
		expect(
			(await ocs('POST', `users/${MANAGER}/groups`, { groupid: MANAGERS }))
				.status,
		).toBe(200)

		delegationsBefore = await readDelegations()
		await saveDelegations([...delegationsBefore, { gid: GROUP }])
	})

	test.afterAll(async () => {
		await saveDelegations(delegationsBefore)
		for (const user of [DELEGATE, MANAGER]) {
			await ocs('DELETE', `users/${user}`)
		}
		await ocs('DELETE', `groups/${GROUP}`)
		if (!managersGroupExisted) {
			await ocs('DELETE', `groups/${MANAGERS}`)
		}
		// Leave the kind of organisation as the seed chose it.
		await admin.post(`/index.php${API}/config`, {
			data: { segment: segmentBefore },
			headers: { 'OCS-APIRequest': 'true' },
		})
		await admin.dispose()
	})

	test('a delegated admin outside both groups is refused and nothing is written', async ({
		browser,
	}) => {
		// Pick a kind the instance does not have yet, so a write would show.
		const target =
			segmentBefore === 'vo'
				? { label: 'Primary school', code: 'po' }
				: { label: 'Secondary school', code: 'vo' }
		const before = await currentSettings()

		const page = await signIn(browser, DELEGATE)
		const { wizard, response } = await answerSegment(
			page,
			target.label,
			target.code,
		)

		expect(response.status()).toBe(403)
		// The wizard stays on the step and shows the server's reason.
		await expect(
			wizard.getByText(
				'Only an administrator or an administration manager can choose the kind of organisation.',
			),
		).toBeVisible({ timeout: 15_000 })
		await expect(
			wizard.locator('[data-step-id="done"][aria-current="step"]'),
		).toHaveCount(0)

		const after = await currentSettings()
		expect(after?.segment).toBe(before?.segment)
		expect(after?.setBy ?? null).toBe(before?.setBy ?? null)
		await page.context().close()
	})

	test('an administration manager writes the kind of organisation under their own name', async ({
		browser,
	}) => {
		const startedAt = Date.now() - 60_000
		const target =
			segmentBefore === 'po'
				? { label: 'Secondary school', code: 'vo' }
				: { label: 'Primary school', code: 'po' }

		const page = await signIn(browser, MANAGER)
		const { wizard, response } = await answerSegment(
			page,
			target.label,
			target.code,
		)

		expect(response.status()).toBe(200)
		await expect(
			wizard.locator('[data-step-id="done"][aria-current="step"]'),
		).toBeVisible({ timeout: 30_000 })

		const settings = await currentSettings()
		expect(settings?.segment).toBe(target.code)
		expect(settings?.setBy).toBe(MANAGER)
		expect(Date.parse(settings?.setAt)).toBeGreaterThan(startedAt)
		await page.context().close()
	})
})
