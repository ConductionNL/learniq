/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the settings foldout ("Advanced") holds, per structure and per role.
 *
 * - Full structure (what ci-seed.sh sets): the foldout holds the leaves
 *   `src/menu-layout.json#settingsSection` declares, plus the entries the
 *   manifest itself marks `section: "settings"` (Reports, Flows), and nothing
 *   from the main list; an admin-gated leaf stays out of a teacher's foldout.
 * - Simple structure: the set-up lists sit under "Set up the app", School-year
 *   rollover among them, and "Features & roadmap" sits under "About the app"
 *   next to "Marketplace", while the sidebar footer holds only "Help and
 *   explanation".
 *
 * The structure is switched through `PUT /api/settings` and put back in
 * afterAll, as menu-structure-setting-and-brand.spec.ts does. Selectors are
 * scoped to `[data-testid="cn-nav"]`: Nextcloud's own user menu is
 * attached-but-hidden and matches unscoped selectors.
 *
 * The declared-leaves scenario names `AssistantMenu`; the manifest has no such
 * entry any more, so the test checks the leaves the layout file declares today.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const SETTINGS_API = '/index.php/apps/learniq/api/settings'
/** The admin session global-setup.ts signs in and saves. */
const STORAGE_STATE = 'test-results/.auth/admin.json'

/** `src/menu-layout.json#settingsSection`, the leaves the full layout moves into the foldout. */
const DECLARED = [
	'XapiStatementsMenu',
	'Rollover',
	'DataExchange',
	'FeaturesRoadmapMenu',
]
/** Entries the manifest marks `section: "settings"` itself (the requirement lets those flags stay). */
const FLAGGED = ['ReportsMenu', 'FlowsMenu']
/** The admin-only leaves of the full foldout. */
const ADMIN_ONLY = [
	'XapiStatementsMenu',
	'Rollover',
	'DataExchange',
	'FeaturesRoadmapMenu',
	'FlowsMenu',
]

/**
 * The set-up lists the simple structure must hold in the foldout (REQ-SSP-003):
 * templates, periods, rooms, screens, locations, schools, staff, fees and the
 * import, export and exchange tools. Report-card templates, report periods and
 * the admission/conference rounds are school-segment pages; ci-seed.sh chooses
 * the corporate segment, so they are not drawn here.
 */
const SET_UP_LISTS = [
	'CourseTemplatesMenu',
	'ExamPeriodsMenu',
	'RoomsMenu',
	'DisplayScreensMenu',
	'Locations',
	'Schools',
	'Staff',
	'FeeItemsMenu',
	'CoursePackageImportMenu',
	'CoursePackageExportMenu',
	'DataExchange',
]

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
 * Open the app, wait for its navigation and open the settings foldout.
 *
 * @param page The page.
 * @return The navigation.
 */
async function openFoldout(page: Page): Promise<Locator> {
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) > 0) {
		await modal.first().getByRole('button', { name: 'Close' }).click()
		await expect(modal).toHaveCount(0, { timeout: 15_000 })
	}
	// The main list must have rendered, or "absent from it" proves nothing.
	await expect(
		nav.locator('.app-navigation__list [data-testid="cn-nav-entry-Dashboard"]'),
	).toBeVisible({
		timeout: 30_000,
	})
	await nav.locator('[data-testid="cn-nav-settings"]').click()
	await expect(nav.locator('.cn-app-nav__settings-list')).toBeVisible({
		timeout: 15_000,
	})
	return nav
}

/**
 * The menu entry ids inside one list of the navigation, in order.
 *
 * @param nav The navigation.
 * @param list The list's CSS selector.
 */
async function entryIds(nav: Locator, list: string): Promise<string[]> {
	return nav
		.locator(list)
		.evaluateAll((lists) =>
			lists.flatMap((ul) =>
				[...ul.querySelectorAll('[data-testid^="cn-nav-entry-"]')].map(
					(el) =>
						String(el.getAttribute('data-testid')).replace(
							'cn-nav-entry-',
							'',
						),
				),
			),
		)
}

/**
 * The foldout's entries grouped under the caption above them, in order.
 *
 * @param nav The navigation, foldout open.
 * @return Caption id (or '' before the first caption) to entry ids.
 */
async function foldoutSections(nav: Locator): Promise<Record<string, string[]>> {
	return nav.locator('.cn-app-nav__settings-list').evaluate((ul) => {
		const sections: Record<string, string[]> = { '': [] }
		let current = ''
		for (const el of ul.querySelectorAll(
			'[data-testid^="cn-nav-caption-"], [data-testid^="cn-nav-entry-"]',
		)) {
			const id = String(el.getAttribute('data-testid'))
			if (id.startsWith('cn-nav-caption-')) {
				current = id.replace('cn-nav-caption-', '')
				sections[current] = sections[current] ?? []
			} else {
				sections[current].push(id.replace('cn-nav-entry-', ''))
			}
		}
		return sections
	})
}

test.describe('navigation: what the settings foldout holds', () => {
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
		// ci-seed.sh sets full; an instance that never set the key reads as simple.
		await store(api, before === 'full' ? 'full' : 'simple')
		await api.dispose()
		await fx.teardown()
	})

	// @e2e navigation::settings-foldout-contains-the-declared-leaves
	test('full structure: the foldout holds the declared leaves and nothing from the main list', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'full')).toBe('full')
		const nav = await openFoldout(page)

		const foldout = await entryIds(nav, '.cn-app-nav__settings-list')
		for (const id of DECLARED) {
			expect(foldout, `${id} is in the foldout`).toContain(id)
		}
		// Only the declared leaves and the manifest's own settings entries.
		expect([...foldout].sort()).toEqual([...DECLARED, ...FLAGGED].sort())

		const main = await entryIds(nav, '.app-navigation__list')
		const footer = await entryIds(nav, '.cn-app-nav__footer-list')
		expect(main.length, 'the main list rendered').toBeGreaterThan(5)
		for (const id of foldout) {
			expect(main, `${id} is not also in the main list`).not.toContain(id)
			expect(footer, `${id} is not also in the footer`).not.toContain(id)
		}
	})

	// @e2e navigation::admin-gated-leaf-respects-existing-visibleif-in-foldout
	test("full structure: a teacher's foldout has no admin-only leaf, and keeps the leaf the teacher may see", async ({
		browser,
		request,
	}) => {
		expect(await store(request, 'full')).toBe('full')
		const user = await fx.user('foldoutteacher', ['instructors'])
		const page = await signInAs(browser, user)
		try {
			const nav = await openFoldout(page)
			const foldout = await entryIds(nav, '.cn-app-nav__settings-list')
			for (const id of ADMIN_ONLY) {
				expect(foldout, `${id} is admin-only`).not.toContain(id)
			}
			// Reports is gated to instructors too, so it stays.
			expect(foldout).toEqual(['ReportsMenu'])
			await expect(
				nav.locator('[data-testid="cn-nav-entry-ReportsMenu"]'),
			).toBeVisible()
		} finally {
			await page.context().close()
		}
	})

	// @e2e navigation::rollover-renders-in-the-settings-foldout-for-an-admin
	test('simple structure: School-year rollover sits under "Set up the app", not in the main list', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		const nav = await openFoldout(page)

		const sections = await foldoutSections(nav)
		expect(sections.SetUpCaption ?? [], 'under Set up the app').toContain(
			'Rollover',
		)
		await expect(
			nav.locator('[data-testid="cn-nav-caption-SetUpCaption"]'),
		).toHaveText(/set up the app/i)
		await expect(
			nav.locator(
				'.cn-app-nav__settings-list [data-testid="cn-nav-entry-Rollover"]',
			),
		).toHaveText(/School-year rollover/)
		expect(
			await entryIds(nav, '.app-navigation__list'),
			'not a top-level item',
		).not.toContain('Rollover')
		expect(await entryIds(nav, '.cn-app-nav__footer-list')).not.toContain(
			'Rollover',
		)
	})

	// @e2e navigation::features-roadmap-renders-in-the-foldout
	test('simple structure: Features & roadmap sits under "About the app" next to Marketplace, the footer holds only help', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'simple')).toBe('simple')
		const nav = await openFoldout(page)

		const about = (await foldoutSections(nav)).AboutCaption ?? []
		await expect(
			nav.locator('[data-testid="cn-nav-caption-AboutCaption"]'),
		).toHaveText(/about the app/i)
		expect(about).toContain('FeaturesRoadmapMenu')
		expect(about).toContain('StoreMenu')
		expect(
			Math.abs(
				about.indexOf('FeaturesRoadmapMenu') - about.indexOf('StoreMenu'),
			),
			'next to Marketplace',
		).toBe(1)
		await expect(
			nav.locator('[data-testid="cn-nav-entry-FeaturesRoadmapMenu"]'),
		).toHaveText(/Features & roadmap/)

		const footer = nav.locator('.cn-app-nav__footer-list')
		await expect(footer.locator('[data-testid^="cn-nav-"]')).toHaveCount(1)
		await expect(footer.locator('[data-testid="cn-nav-help"]')).toHaveText(
			/Help and explanation/,
		)
	})

	// @e2e navigation::the-set-up-lists-are-in-settings
	test('simple structure: the foldout keeps the full foldout and adds the set-up lists', async ({
		loggedInPage: page,
		request,
	}) => {
		expect(await store(request, 'full')).toBe('full')
		const fullFoldout = await entryIds(
			await openFoldout(page),
			'.cn-app-nav__settings-list',
		)
		expect(fullFoldout.length).toBeGreaterThan(3)

		expect(await store(request, 'simple')).toBe('simple')
		const nav = await openFoldout(page)
		const simpleFoldout = await entryIds(nav, '.cn-app-nav__settings-list')
		for (const id of fullFoldout) {
			expect(simpleFoldout, `${id} from the full foldout`).toContain(id)
		}
		for (const id of SET_UP_LISTS) {
			expect(simpleFoldout, `set-up list ${id}`).toContain(id)
		}
		const main = await entryIds(nav, '.app-navigation__list')
		for (const id of SET_UP_LISTS) {
			expect(main, `${id} left the main list`).not.toContain(id)
		}
	})
})
