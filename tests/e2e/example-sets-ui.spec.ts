/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The example-sets spec where it has a screen: the setup wizard's steps and
 * its "What kind of organisation is this?" step, the admin page's Example
 * data section, and the detail pages the primary school set fills.
 *
 * Covers:
 *   @e2e openspec/specs/example-sets/spec.md#scenario-a-school-picks-primary-school
 *   @e2e openspec/specs/example-sets/spec.md#scenario-the-primary-school-example-set-pre-selects-primary-school
 *   @e2e openspec/specs/example-sets/spec.md#scenario-the-wizard-has-no-removal-step
 *   @e2e openspec/specs/example-sets/spec.md#scenario-opening-the-wizard-after-loading-a-set
 *   @e2e openspec/specs/example-sets/spec.md#scenario-removing-the-company-set
 *   @e2e openspec/specs/example-sets/spec.md#scenario-the-administrator-changes-their-mind
 *   @e2e openspec/specs/example-sets/spec.md#scenario-nothing-loaded
 *   @e2e openspec/specs/example-sets/spec.md#scenario-the-certificate-page-opens
 *   @e2e openspec/specs/example-sets/spec.md#scenario-the-peer-review-page-opens
 *
 * The Example data section's list and removal answers are stubbed with
 * page.route: what the section shows, asks and posts is what these scenarios
 * describe, while the server side of a removal (OpenRegister's trash) is
 * covered by PHPUnit (ExampleSetsControllerTest, SetupControllerTest). A real
 * removal would also take the po set the detail-page tests read away.
 */

import type { Page, Route } from '@playwright/test'

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'
const API = '/apps/learniq/api/setup'
const ADMIN_PAGE = '/index.php/settings/admin/learniq#example-data'

const CREDENTIAL = 'ee010025-0000-4000-8000-000000000001'
const ASSIGNMENT = 'ee01001e-0000-4000-8000-000000000010'
const PEER_REVIEW = 'ee010028-0000-4000-8000-000000000001'

/** One authenticated JSON call from inside the logged-in page. */
async function api(
	page: Page,
	method: string,
	url: string,
	body?: unknown,
): Promise<{ status: number; json: any }> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const res = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken: (window as any).OC?.requestToken || '',
					'OCS-APIREQUEST': 'true',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			let json: any
			try {
				json = await res.json()
			} catch {
				json = null
			}
			return { status: res.status, json }
		},
		{ method, url, body },
	)
}

/** Open the app so `OC.requestToken` exists for api(). */
async function openApp(page: Page): Promise<void> {
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
	await page.waitForFunction(() => (window as any).OC?.requestToken, null, {
		timeout: 30_000,
	})
}

/** The current LearniqSettings record, newest first. */
async function currentSettings(page: Page): Promise<any> {
	const res = await api(
		page,
		'GET',
		'/index.php/apps/openregister/api/objects/learniq/learniqsettings?_limit=1&_order%5B%40self.updated%5D=desc',
	)
	expect(res.status).toBe(200)
	return res.json?.results?.[0] ?? null
}

/** The wizard dialog, opened by address at one step. */
async function openWizardAt(page: Page, step: string) {
	await page.goto(`${APP}/?setup=${step}`, { waitUntil: 'domcontentloaded' })
	const wizard = page
		.getByRole('dialog')
		.filter({ has: page.locator('.cn-stepper__item') })
	await expect(wizard).toBeVisible({ timeout: 30_000 })
	return wizard
}

/**
 * Make sure the po set is loaded, loading it through the wizard's own action
 * when its certificate is missing. A first load takes about three minutes.
 */
async function ensurePrimarySchoolSet(page: Page): Promise<void> {
	await openApp(page)
	const probe = await api(
		page,
		'GET',
		`/index.php/apps/openregister/api/objects/learniq/credential/${CREDENTIAL}`,
	)
	if (probe.status === 200) {
		return
	}
	const saved = await api(page, 'POST', `${API}/config`, { example_profile: 'po' })
	expect(saved.status, JSON.stringify(saved.json)).toBe(200)
	const loaded = await api(page, 'POST', `${API}/action/load-example-set`)
	expect(loaded.json?.success, JSON.stringify(loaded.json)).toBe(true)
}

test.describe.configure({ mode: 'serial' })

test.describe('the setup wizard', () => {
	let segmentBefore = 'corporate'

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		await openApp(page)
		segmentBefore = (await currentSettings(page))?.segment ?? 'corporate'
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		// Leave the kind of organisation as the seed chose it: the menus of
		// every other spec depend on it.
		const page = await browser.newPage()
		await openApp(page)
		await api(page, 'POST', `${API}/config`, { segment: segmentBefore })
		await page.close()
	})

	test('its steps are welcome, example data, kind of organisation and done; none removes data', async ({
		loggedInPage: page,
	}) => {
		const wizard = await openWizardAt(page, 'open')
		const steps = wizard.locator('.cn-stepper__item')
		await expect(steps).toHaveCount(4)
		expect(
			await steps.evaluateAll((items) =>
				items.map((li) => li.getAttribute('data-step-id')),
			),
		).toEqual(['welcome', 'example-set', 'segment', 'done'])
		await expect(steps.nth(2)).toContainText(
			'What kind of organisation is this?',
		)
		await expect(steps.filter({ hasText: /remove|verwijder/i })).toHaveCount(0)
	})

	test('picking Primary school writes segment po with who and when', async ({
		loggedInPage: page,
	}) => {
		const startedAt = Date.now() - 60_000
		const wizard = await openWizardAt(page, 'segment')
		await expect(
			wizard.locator('[data-step-id="segment"][aria-current="step"]'),
		).toBeVisible()

		await wizard
			.locator('.cn-choice-cards__cell')
			.filter({ hasText: 'Primary school' })
			.click()
		await expect(
			wizard.locator('input.cn-choice-cards__input[value="po"]'),
		).toBeChecked()
		await wizard.getByRole('button', { name: /^Next/ }).click()

		// The wizard moves on to its last step once the answer is saved.
		await expect(
			wizard.locator('[data-step-id="done"][aria-current="step"]'),
		).toBeVisible({ timeout: 30_000 })

		const settings = await currentSettings(page)
		expect(settings?.segment).toBe('po')
		expect(settings?.setBy).toBe('admin')
		expect(Date.parse(settings?.setAt)).toBeGreaterThan(startedAt)

		const status = await api(page, 'GET', `${API}/status`)
		expect(status.json?.steps?.segment?.done).toBe(true)
	})

	test('after picking the po example set, Primary school is pre-selected', async ({
		loggedInPage: page,
	}) => {
		// The admin picks the po card on the example data step (its own Load
		// button is not pressed) and goes on to the next step.
		const wizard = await openWizardAt(page, 'example-set')
		await expect(
			wizard.locator('[data-step-id="example-set"][aria-current="step"]'),
		).toBeVisible()
		const poCard = wizard
			.locator('.cn-choice-cards__cell')
			.filter({ has: page.locator('input[value="po"]') })
		await poCard.locator('.cn-card__header').click()
		await expect(
			wizard.locator('input.cn-choice-cards__input[value="po"]'),
		).toBeChecked()
		await wizard.getByRole('button', { name: /^Next/ }).click()

		await expect(
			wizard.locator('[data-step-id="segment"][aria-current="step"]'),
		).toBeVisible({ timeout: 30_000 })
		const segmentCards = wizard
			.locator('.cn-choice-cards__cell')
			.filter({ hasText: 'Primary school' })
		await expect(segmentCards.locator('input[value="po"]')).toBeChecked({
			timeout: 15_000,
		})
		await expect(
			wizard.locator('input.cn-choice-cards__input:checked'),
		).toHaveCount(1)
	})
})

test.describe('the Example data section on the admin page', () => {
	const company = { id: 'corporate', label: 'Company', objects: 1234 }
	const training = { id: 'training', label: 'Training institute', objects: 456 }

	/** Serve the list from `sets()` and record every removal post. */
	async function stub(
		page: Page,
		sets: () => object[],
		posted: string[],
	): Promise<void> {
		await page.route(`**${API}/example-sets`, (route: Route) =>
			route.fulfill({ json: { sets: sets() } }),
		)
		await page.route(`**${API}/action/remove-example-set-*`, (route: Route) => {
			posted.push(new URL(route.request().url()).pathname)
			return route.fulfill({
				json: {
					success: true,
					message:
						'The example set "Company" was removed: 1234 objects moved to the trash.',
				},
			})
		})
	}

	test('with no set loaded it says so', async ({ loggedInPage: page }) => {
		const posted: string[] = []
		await stub(page, () => [], posted)
		await page.goto(ADMIN_PAGE)
		const section = page.locator('#section-example-data')
		await expect(section).toBeVisible({ timeout: 30_000 })
		await expect(section.getByTestId('example-data-empty')).toHaveText(
			'No example set is loaded.',
		)
		await expect(section.getByRole('button', { name: /Remove/ })).toHaveCount(0)
	})

	test('cancelling the question posts nothing and keeps the set listed', async ({
		loggedInPage: page,
	}) => {
		const posted: string[] = []
		await stub(page, () => [company], posted)
		await page.goto(ADMIN_PAGE)
		const row = page.getByTestId('example-set-corporate')
		await expect(row).toContainText('Company', { timeout: 30_000 })

		await row
			.getByRole('button', { name: 'Remove the example set "Company"' })
			.click()
		const question = page.getByRole('dialog', { name: 'Remove example data' })
		await expect(question).toBeVisible()
		await question.getByRole('button', { name: 'Cancel' }).click()
		await expect(question).toBeHidden()

		await expect(row).toBeVisible()
		await expect(page.getByTestId('example-data-result')).toHaveCount(0)
		expect(posted).toEqual([])
	})

	// @e2e example-sets::removing-the-company-set-administrator-removes-a-loaded-example-set-on-the-admin
	test('removing the company set asks with its count, posts its action and leaves training listed', async ({
		loggedInPage: page,
	}) => {
		const posted: string[] = []
		await stub(
			page,
			() => (posted.length === 0 ? [company, training] : [training]),
			posted,
		)
		await page.goto(ADMIN_PAGE)
		await expect(page.getByTestId('example-set-corporate')).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByTestId('example-set-training')).toBeVisible()

		await page
			.getByRole('button', { name: 'Remove the example set "Company"' })
			.click()
		const question = page.getByRole('dialog', { name: 'Remove example data' })
		await expect(question).toContainText(
			'Remove the example set "Company"? Its 1234 objects move to the trash of OpenRegister.',
		)
		await question.getByRole('button', { name: 'Remove' }).click()

		await expect(page.getByTestId('example-data-result')).toContainText(
			'was removed',
		)
		expect(posted).toEqual([
			'/index.php/apps/learniq/api/setup/action/remove-example-set-corporate',
		])
		await expect(page.getByTestId('example-set-corporate')).toHaveCount(0)
		await expect(page.getByTestId('example-set-training')).toBeVisible()
	})
})

test.describe('the primary school set', () => {
	test.beforeAll(async ({ browser }) => {
		test.setTimeout(8 * 60_000)
		const page = await browser.newPage()
		await ensurePrimarySchoolSet(page)
		await page.close()
	})

	test('after a set was loaded the wizard does not open by itself', async ({
		loggedInPage: page,
	}) => {
		await openApp(page)
		const status = await api(page, 'GET', `${API}/status`)
		expect(status.json?.steps?.['remove-example-set']?.done).toBe(true)

		await expect(page.getByRole('navigation').first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.locator('.cn-stepper__item')).toHaveCount(0)
	})

	test('the certificate page shows the issued certificate of a groep 8 pupil', async ({
		loggedInPage: page,
	}) => {
		await page.goto(`${APP}/credentials/${CREDENTIAL}`)
		const data = page.locator('#app-content-vue, #app-content').first()
		// The holder is among the fields behind "Show all".
		await data.getByText(/^Show all \d+ fields$/).click({ timeout: 30_000 })
		await expect(data.getByText('Holder', { exact: true })).toBeVisible()
		// The holder: Hanna Beekdal, a pupil of groep 8 in the set.
		await expect(data.getByText('Hanna Beekdal')).toBeVisible()
		await expect(
			data.getByText('Certificate', { exact: true }).last(),
		).toBeVisible()
		await expect(data.getByText('Issued', { exact: true })).toBeVisible()
		await expect(
			data.getByText('did:web:wilgenboom.zuiddrecht.example'),
		).toBeVisible()

		// The certificate is the Verkeersdiploma, and its holder is in a
		// Groep 8 cohort of the set.
		await openApp(page)
		const credential = await api(
			page,
			'GET',
			`/index.php/apps/openregister/api/objects/learniq/credential/${CREDENTIAL}`,
		)
		expect(credential.json?.openbadges3Payload?.name).toBe('Verkeersdiploma')
		const cohorts = await api(
			page,
			'GET',
			'/index.php/apps/openregister/api/objects/learniq/cohort?name=Groep%208&_limit=50',
		)
		const groep8 = (cohorts.json?.results ?? []).filter(
			(c: any) => c?.name === 'Groep 8',
		)
		expect(
			groep8.some((c: any) =>
				(c.learnerIds ?? []).includes(credential.json?.learnerUserId),
			),
		).toBe(true)
	})

	test('the peer review page names a reviewer who is not the pupil who handed in', async ({
		loggedInPage: page,
	}) => {
		await page.goto(
			`${APP}/assignments/${ASSIGNMENT}/peer-reviews/${PEER_REVIEW}`,
		)
		const data = page.locator('#app-content-vue, #app-content').first()
		await expect(data.getByText('Reviewer ID', { exact: true })).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			data.getByText('Netjes uitgewerkt. Bij opgave 4 mist de tussenstap.'),
		).toBeVisible()
		const reviewer = (
			await data
				.getByText(/^po-leerling-\d+$/)
				.first()
				.innerText()
		).trim()
		expect(reviewer).toBe('po-leerling-140')

		// The submission it reviews was handed in by someone else.
		const submissionId = (
			await data
				.getByText(/^ee01001f-/)
				.first()
				.innerText()
		).trim()
		await openApp(page)
		const submission = await api(
			page,
			'GET',
			`/index.php/apps/openregister/api/objects/learniq/submission/${submissionId}`,
		)
		expect(submission.status).toBe(200)
		expect(submission.json?.learnerIds ?? []).not.toContain(reviewer)
		expect((submission.json?.learnerIds ?? []).length).toBeGreaterThan(0)
	})
})
