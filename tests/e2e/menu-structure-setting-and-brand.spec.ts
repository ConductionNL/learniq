/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The menu structure as an app setting, the menu per role in the simple
 * structure, and the brand block of the simple navigation, in a browser
 * (navigation REQ-SSP-002, -003, -004, -006).
 *
 * The CI instance runs on the full structure (tests/e2e/ci-seed.sh sets it), so
 * every test here stores the structure it needs through the endpoint the admin
 * section uses, and afterAll puts back what beforeAll found. The suite runs one
 * worker, serially, so no other spec sees the menu change under it.
 *
 * The brand block reads the instance's theming capabilities at boot, from the
 * `core/capabilities` initial state Nextcloud writes into the page. Some tests
 * change an initial state for one page load by rewriting the page's HTML on its
 * way in (no theming block; a thematiq set with an emblem; no menu_structure at
 * all): that is the input the scenario names, read exactly as a real one.
 *
 * WHAT WOULD MAKE THESE PASS FOR THE WRONG REASON, and what stops it. A menu
 * that failed to build draws nothing, so the simple menu is asserted by its
 * captions being PRESENT and the full one by an entry only it has, never by
 * absence alone. A brand block that is not drawn has no caption either, so the
 * no-theming test first sees the block and its app name.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const APP_PATH = '/apps/learniq'
const SETTINGS_API = '/index.php/apps/learniq/api/settings'
/** The admin session global-setup.ts signs in and saves. */
const STORAGE_STATE = 'test-results/.auth/admin.json'
const ADMIN_SETTINGS = '/index.php/settings/admin/learniq#menu'

/** The teacher's ten, in order (REQ-SSP-002). */
const TEACHER = [
	'Dashboard',
	'GroupMyLearning',
	'GroupsSimple',
	'MyTimetableMenu',
	'GroupLearning',
	'GradesSimple',
	'LearnersSimple',
	'AttendanceSimple',
	'GroupProgress',
	'CareSimple',
]

/** The learner's entries, in order (REQ-SSP-002); Pick electives only in a school segment. */
const LEARNER = [
	'Dashboard',
	'GroupMyLearning',
	'MyTimetableMenu',
	'CatalogueMenu',
	'MyLearningRecordMenu',
	'CheckInMenu',
	'MyWorkGroupsMenu',
	'MyEvaluationsMenu',
	'MyElectivesMenu',
	'SubjectChoicePickerSimple',
]

/** Captions only the simple structure draws, for every role. */
const SIMPLE_CAPTIONS = ['cn-nav-caption-TeachingCaption']

/**
 * The CSRF token for a write.
 *
 * @param api The request context.
 */
async function requestToken(api: APIRequestContext): Promise<string> {
	const answer = await api.get('/index.php/csrftoken')
	return (await answer.json()).token
}

/**
 * Store a value under `menu_structure` and return what the server kept.
 *
 * @param api The request context.
 * @param structure The word to store.
 */
async function store(api: APIRequestContext, structure: string): Promise<string> {
	const saved = await api.put(SETTINGS_API, {
		headers: {
			requesttoken: await requestToken(api),
			'Content-Type': 'application/json',
		},
		data: { menu_structure: structure },
	})
	expect(saved.status(), `PUT menu_structure=${structure}`).toBe(200)
	return String((await saved.json()).config.menu_structure)
}

/**
 * Read the stored `menu_structure`.
 *
 * @param api The request context.
 */
async function stored(api: APIRequestContext): Promise<string> {
	const current = await api.get(SETTINGS_API, {
		headers: { requesttoken: await requestToken(api) },
	})
	expect(current.status(), 'GET /api/settings').toBe(200)
	return String((await current.json()).menu_structure ?? '')
}

/**
 * Open the app and wait for its navigation.
 *
 * @param page The page.
 * @param path The app path.
 */
async function openApp(page: Page, path = '/'): Promise<Locator> {
	await page.goto(`${APP}${path}`, { waitUntil: 'domcontentloaded' })
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	return nav
}

/**
 * Assert the simple menu is drawn: its captions are there.
 *
 * @param nav The navigation.
 */
async function expectSimpleMenu(nav: Locator): Promise<void> {
	for (const id of SIMPLE_CAPTIONS) {
		await expect(nav.getByTestId(id), `${id} (simple menu)`).toBeVisible({
			timeout: 30_000,
		})
	}
}

/**
 * The ids of the main menu's entries (not the footer, not settings), in order.
 *
 * @param nav The navigation.
 */
async function mainEntries(nav: Locator): Promise<string[]> {
	await expect(nav.locator('[data-testid^="cn-nav-entry-"]').first()).toBeVisible({
		timeout: 30_000,
	})
	return nav.evaluate((root) =>
		Array.from(root.querySelectorAll('[data-testid^="cn-nav-entry-"]'))
			.filter(
				(node) =>
					!node.closest('[data-testid="cn-nav-settings"]')
					&& !node.closest(
						'.app-navigation__footer, .app-navigation-entry__children',
					),
			)
			.map((node) =>
				(node.getAttribute('data-testid') ?? '').replace(
					'cn-nav-entry-',
					'',
				),
			),
	)
}

/**
 * Rewrite the `core/capabilities` initial state of the next app page load.
 *
 * @param page The page.
 * @param change Turns the capabilities the server wrote into the ones to serve.
 */
async function withCapabilities(
	page: Page,
	change: (capabilities: Record<string, any>) => Record<string, any>,
): Promise<void> {
	await page.route(
		(url) => url.pathname.replace(/^\/index\.php/, '').startsWith(APP_PATH),
		async (route) => {
			if (route.request().resourceType() !== 'document') {
				await route.fallback()
				return
			}
			const response = await route.fetch()
			const html = await response.text()
			const pattern =
				/(id="initial-state-core-capabilities"\s+value=")([^"]*)(")/
			const match = html.match(pattern)
			expect(match, 'the page carries core/capabilities').not.toBeNull()
			const capabilities = JSON.parse(
				Buffer.from(match![2], 'base64').toString('utf8'),
			)
			const served = Buffer.from(
				JSON.stringify(change(capabilities)),
				'utf8',
			).toString('base64')
			await route.fulfill({
				response,
				body: html.replace(pattern, `$1${served}$3`),
			})
		},
	)
}

test.describe('The menu structure setting and the brand block', () => {
	test.describe.configure({ mode: 'serial', timeout: 360_000 })

	const fx = new LiveFixtures()
	let before = ''

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		before = await stored(api)
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		// An instance that never set the key reads as simple; ci-seed.sh sets
		// full, and that is what goes back.
		await store(api, before === 'full' ? 'full' : 'simple')
		await api.dispose()
		await fx.teardown()
	})
	// @e2e navigation::a-stored-value-that-is-not-a-structure
	test('a stored word that is not a structure opens the simple menu', async ({
		loggedInPage: page,
		request,
	}) => {
		// The settings endpoint keeps what it is given: `ful` is stored as is.
		expect(await store(request, 'ful')).toBe('ful')
		await expectSimpleMenu(await openApp(page))
	})

	// @e2e navigation::the-start-page-survives-a-setting-it-cannot-read
	test('a page without the menu_structure state renders with the simple menu', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'full')).toBe('full')
		await page.route(
			(url) => url.pathname.replace(/^\/index\.php/, '').startsWith(APP_PATH),
			async (route) => {
				if (route.request().resourceType() !== 'document') {
					await route.fallback()
					return
				}
				const response = await route.fetch()
				const html = await response.text()
				const pattern =
					/<input[^>]*id="initial-state-learniq-menu_structure"[^>]*>/
				expect(html, 'the page carries the menu_structure state').toMatch(
					pattern,
				)
				await route.fulfill({ response, body: html.replace(pattern, '') })
			},
		)
		const nav = await openApp(page)
		await expectSimpleMenu(nav)
		await expect(page.locator('#app-content-vue')).toBeVisible()
	})

	// @e2e navigation::an-administrator-brings-the-full-menu-back
	test('an administrator chooses Full on the admin page and the next open shows the full menu', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		await page.goto(ADMIN_SETTINGS, { waitUntil: 'domcontentloaded' })
		const section = page.getByTestId('menu-structure')
		await expect(section).toBeVisible({ timeout: 60_000 })
		await expect(section.getByRole('radio', { name: 'Simple' })).toBeChecked()
		await section.getByText('Full', { exact: true }).click()
		await expect(section).toContainText(/Saved\.|Opgeslagen\./, {
			timeout: 30_000,
		})
		expect(await stored(request)).toBe('full')

		const nav = await openApp(page)
		// Documentation is an entry of the full menu only (the simple one has Help).
		await expect(nav.getByTestId('cn-nav-entry-Documentation')).toBeAttached({
			timeout: 30_000,
		})
		for (const id of SIMPLE_CAPTIONS) {
			await expect(nav.getByTestId(id)).toHaveCount(0)
		}
	})

	// @e2e navigation::a-save-the-server-did-not-keep-is-not-reported-as-saved
	test('a save the server answers without the stored word is reported as not saved', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		await page.route(
			(url) => url.pathname.endsWith('/apps/learniq/api/settings'),
			async (route) => {
				if (route.request().method() !== 'PUT') {
					await route.fallback()
					return
				}
				await route.fulfill({
					status: 200,
					contentType: 'application/json',
					body: JSON.stringify({ success: true, config: {} }),
				})
			},
		)
		await page.goto(ADMIN_SETTINGS, { waitUntil: 'domcontentloaded' })
		const section = page.getByTestId('menu-structure')
		await expect(section).toBeVisible({ timeout: 60_000 })
		await expect(section.getByRole('radio', { name: 'Simple' })).toBeChecked()
		await section.getByText('Full', { exact: true }).click()

		await expect(
			page.getByText(
				/The menu could not be saved\. Try again\.|Het menu kon niet worden opgeslagen/,
			),
		).toBeVisible({ timeout: 30_000 })
		await expect(section.getByRole('radio', { name: 'Simple' })).toBeChecked()
		expect(await stored(request)).toBe('simple')
	})

	// @e2e navigation::the-brand-block-names-the-instance
	test('the simple navigation names the app and the instance', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		const capabilities = await (
			await request.get('/ocs/v2.php/cloud/capabilities?format=json', {
				headers: { 'OCS-APIRequest': 'true' },
			})
		).json()
		const theming = capabilities.ocs.data.capabilities.theming
		expect(theming?.name, 'the instance answers a theming name').toBeTruthy()

		await expectSimpleMenu(await openApp(page))
		const brand = page.getByTestId('cn-brand-bar-brand')
		await expect(brand).toBeVisible({ timeout: 30_000 })
		await expect(brand.locator('.cn-brand-bar__name')).toHaveText('learniq')
		await expect(brand.locator('.cn-brand-bar__caption')).toHaveText(
			theming.name,
		)
		await expect(brand.locator('img')).toHaveAttribute('src', theming.logo)
	})

	// @e2e navigation::the-instance-has-no-theming-answer
	test('without theming capabilities the brand block has no caption and no logo', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		await withCapabilities(page, (capabilities) => {
			const { theming: _dropped, ...rest } = capabilities
			return rest
		})
		await expectSimpleMenu(await openApp(page))
		const brand = page.getByTestId('cn-brand-bar-brand')
		await expect(brand).toBeVisible({ timeout: 30_000 })
		await expect(brand.locator('.cn-brand-bar__name')).toHaveText('learniq')
		await expect(brand.locator('.cn-brand-bar__caption')).toHaveCount(0)
		await expect(brand.locator('img')).toHaveCount(0)
	})

	// @e2e navigation::the-brand-block-shows-the-emblem-not-the-wordmark
	test('the brand block shows the set emblem, and the theming logo when the set has none', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		const emblem = '/apps/learniq/img/app.svg'
		await withCapabilities(page, (capabilities) => ({
			...capabilities,
			nldesign: { logos: { emblem } },
		}))
		await expectSimpleMenu(await openApp(page))
		const brand = page.getByTestId('cn-brand-bar-brand')
		await expect(brand.locator('img')).toHaveAttribute('src', emblem, {
			timeout: 30_000,
		})

		await page.unrouteAll({ behavior: 'wait' })
		await withCapabilities(page, (capabilities) => ({
			...capabilities,
			nldesign: { logos: {} },
		}))
		await openApp(page)
		const logo = await page.evaluate(
			() =>
				JSON.parse(
					atob(
						(
							document.getElementById(
								'initial-state-core-capabilities',
							) as HTMLInputElement
						).value,
					),
				).theming.logo,
		)
		expect(logo).toBeTruthy()
		await expect(brand.locator('img')).toHaveAttribute('src', logo, {
			timeout: 30_000,
		})
	})

	// @e2e navigation::the-button-follows-the-role
	// @e2e navigation::a-teacher-sees-the-teachers-ten
	test("a teacher gets Fill in attendance and the teacher's ten entries", async ({
		browser,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		const teacher = await fx.user('instructor', ['instructors'])
		const page = await signInAs(browser, teacher)
		const nav = await openApp(page)
		await expectSimpleMenu(nav)
		const entries = await mainEntries(nav)
		test.info().annotations.push({
			type: 'teacher main entries',
			description: entries.join(' | '),
		})
		expect(entries).toEqual(TEACHER)

		const primary = page.getByTestId('cn-nav-primary-action')
		await expect(primary).toContainText(
			/Fill in attendance|Aanwezigheid invullen/,
		)
		await primary.getByRole('link').first().click()
		await expect(page).toHaveURL(/\/apps\/learniq\/attendance\/roll-call/, {
			timeout: 30_000,
		})
		await page.context().close()
	})

	// @e2e navigation::a-learner-keeps-their-own-entries
	test('a learner keeps their own entries and gets no primary button', async ({
		browser,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		const learner = await fx.user('learner', ['learners'])
		const page = await signInAs(browser, learner)
		const nav = await openApp(page)
		await expect(
			nav.getByTestId('cn-nav-entry-MyLearningRecordMenu'),
		).toBeVisible({
			timeout: 30_000,
		})
		const entries = await mainEntries(nav)
		test.info().annotations.push({
			type: 'learner main entries',
			description: entries.join(' | '),
		})
		// Pick electives is for schools: a workspace whose chosen segment is
		// corporate does not offer it (menu-layout.simple.json gate).
		const chosenSegment = await page.evaluate(() => {
			const node = document.getElementById(
				'initial-state-learniq-chosenSegment',
			) as HTMLInputElement | null
			return node ? JSON.parse(atob(node.value)) : null
		})
		test.info().annotations.push({
			type: 'chosen segment',
			description: String(chosenSegment),
		})
		expect(entries).toEqual(
			chosenSegment === 'corporate'
				? LEARNER.filter((id) => id !== 'SubjectChoicePickerSimple')
				: LEARNER,
		)
		// Only now is the button's absence worth reading.
		await expect(page.getByTestId('cn-nav-primary-action')).toHaveCount(0)
		await page.context().close()
	})
})
