/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The role-grouped sidebar of the simple structure: an unlabelled top block
 * that opens with Today (the board's "Vandaag"), then the caption Learning
 * (the board's "Onderwijs") and, for roles that work with pupils, the caption
 * Learners ("Leerlingen"), every item one level deep.
 *
 * The board labels in the spec are Dutch; the instance runs in English, so the
 * tests read the entry ids and the English labels the manifest gives them.
 * The structure is switched through `PUT /api/settings` and put back in
 * afterAll, as menu-structure-setting-and-brand.spec.ts does. Selectors are
 * scoped to `[data-testid="cn-nav"]`: Nextcloud's own user menu is
 * attached-but-hidden and matches unscoped selectors.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const SETTINGS_API = '/index.php/apps/learniq/api/settings'
/** The admin session global-setup.ts signs in and saves. */
const STORAGE_STATE = 'test-results/.auth/admin.json'

/** The three role rows the single Dashboard entry replaced. */
const RETIRED_DASHBOARD_ROWS = [
	'DashboardAdmin',
	'DashboardTeacher',
	'DashboardStudent',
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
 * Open the app root and wait for the main list.
 *
 * @param page The page.
 * @return The navigation.
 */
async function openApp(page: Page): Promise<Locator> {
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 60_000 })
	await expect(
		nav.locator('.app-navigation__list [data-testid="cn-nav-entry-Dashboard"]'),
	).toBeVisible({
		timeout: 30_000,
	})
	return nav
}

interface Block {
	caption: string
	entries: { id: string; label: string; children: number; collapsible: boolean }[]
}

/**
 * The main list as blocks: the unlabelled top block (caption '') and one block
 * per caption, saved views left out.
 *
 * @param nav The navigation.
 */
async function blocks(nav: Locator): Promise<Block[]> {
	return nav
		.locator('.app-navigation__list')
		.first()
		.evaluate((ul) => {
			const out: Block[] = [{ caption: '', entries: [] }]
			for (const el of ul.children) {
				const id = String(el.getAttribute('data-testid') ?? '')
				if (id.startsWith('cn-nav-caption-')) {
					out.push({
						caption: id.replace('cn-nav-caption-', ''),
						entries: [],
					})
				} else if (id.startsWith('cn-nav-entry-')) {
					out[out.length - 1].entries.push({
						id: id.replace('cn-nav-entry-', ''),
						label: (
							el.querySelector('.app-navigation-entry__name')
								?.textContent ?? ''
						).trim(),
						children: el.querySelectorAll(
							'.app-navigation-entry__children > li',
						).length,
						collapsible:
							el.className.includes(
								'app-navigation-entry--collapsible',
							)
							|| el.querySelector(
								'.app-navigation-entry__children > li, button.collapse, .icon-collapse',
							) !== null,
					})
				}
			}
			return out.filter(
				(b) =>
					b.caption !== 'saved-views-caption'
					&& b.caption !== 'edit-saved-views-caption',
			)
		})
}

/**
 * The entry ids of one block.
 *
 * @param all The blocks.
 * @param caption The caption id ('' for the top block).
 */
function idsOf(all: Block[], caption: string): string[] {
	return (all.find((b) => b.caption === caption)?.entries ?? []).map((e) => e.id)
}

test.describe('navigation: the role-grouped sidebar (simple structure)', () => {
	test.describe.configure({ mode: 'serial', timeout: 360_000 })

	const fx = new LiveFixtures()
	let before = ''
	let teacherPage: Page | undefined
	let learnerPage: Page | undefined

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		before = await stored(api)
		expect(await store(api, 'simple')).toBe('simple')
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		await teacherPage?.context().close()
		await learnerPage?.context().close()
		const api = await playwright.request.newContext({
			baseURL,
			storageState: STORAGE_STATE,
		})
		// ci-seed.sh sets full; an instance that never set the key reads as simple.
		await store(api, before === 'full' ? 'full' : 'simple')
		await api.dispose()
		await fx.teardown()
	})

	/**
	 * A signed-in teacher (group instructors), created once.
	 *
	 * @param browser The browser.
	 */
	async function teacher(browser: Parameters<typeof signInAs>[0]): Promise<Page> {
		if (!teacherPage) {
			teacherPage = await signInAs(
				browser,
				await fx.user('sidebarteacher', ['instructors']),
			)
		}
		return teacherPage
	}

	/**
	 * A signed-in learner (group learners), created once.
	 *
	 * @param browser The browser.
	 */
	async function learner(browser: Parameters<typeof signInAs>[0]): Promise<Page> {
		if (!learnerPage) {
			learnerPage = await signInAs(
				browser,
				await fx.user('sidebarlearner', ['learners']),
			)
		}
		return learnerPage
	}

	// @e2e navigation::a-teacher-sees-the-top-block-and-two-groups
	test('a teacher sees Today, My learning and Groups on top, then Learning and Learners', async ({
		browser,
	}) => {
		const nav = await openApp(await teacher(browser))
		const all = await blocks(nav)

		expect(all.map((b) => b.caption)).toEqual([
			'',
			'TeachingCaption',
			'LearnersCaption',
		])
		expect(all[0].entries.map((e) => e.label)).toEqual([
			'Today',
			'My learning',
			'Groups',
		])
		await expect(
			nav.locator('[data-testid="cn-nav-caption-TeachingCaption"]'),
		).toHaveText(/learning/i)
		await expect(
			nav.locator('[data-testid="cn-nav-caption-LearnersCaption"]'),
		).toHaveText(/learners/i)

		const ids = all.flatMap((b) => b.entries.map((e) => e.id))
		const labels = all.flatMap((b) => b.entries.map((e) => e.label))
		for (const gone of ['GroupInsight', 'GroupPeople']) {
			expect(ids).not.toContain(gone)
		}
		for (const parent of ['Insight', 'Dashboard', 'Learning', 'People']) {
			expect(labels, `no ${parent} entry`).not.toContain(parent)
		}
	})

	// @e2e navigation::a-teachers-sidebar-holds-ten-items-in-three-blocks
	test("a teacher's main sidebar holds exactly ten items, in the three blocks of the teacher row", async ({
		browser,
	}) => {
		const all = await blocks(await openApp(await teacher(browser)))
		expect(all.map((b) => [b.caption, b.entries.map((e) => e.id)])).toEqual([
			['', ['Dashboard', 'GroupMyLearning', 'GroupsSimple']],
			[
				'TeachingCaption',
				['MyTimetableMenu', 'GroupLearning', 'GradesSimple'],
			],
			[
				'LearnersCaption',
				[
					'LearnersSimple',
					'AttendanceSimple',
					'GroupProgress',
					'CareSimple',
				],
			],
		])
		expect(all.flatMap((b) => b.entries)).toHaveLength(10)
		// Footer and foldout items are not part of the ten.
		const nav = (await teacher(browser)).locator('[data-testid="cn-nav"]')
		await expect(
			nav.locator('.cn-app-nav__footer-list [data-testid="cn-nav-help"]'),
		).toHaveCount(1)
	})

	// @e2e navigation::app-root-lands-on-vandaag
	test('the app root renders the role-aware dashboard with Today active', async ({
		browser,
	}) => {
		const page = await teacher(browser)
		const nav = await openApp(page)
		expect(new URL(page.url()).pathname).toMatch(/\/apps\/learniq\/?$/)
		await expect(page.locator('[data-testid="cn-dashboard-page"]')).toBeVisible({
			timeout: 30_000,
		})

		const active = await nav
			.locator('.active, [aria-current="page"]')
			.evaluateAll((els) => [
				...new Set(
					els.map(
						(el) =>
							el
								.closest('[data-testid^="cn-nav-entry-"]')
								?.getAttribute('data-testid') ?? '',
					),
				),
			])
		expect(active).toEqual(['cn-nav-entry-Dashboard'])
		await expect(
			nav.locator(
				'[data-testid="cn-nav-entry-Dashboard"] .app-navigation-entry__name',
			),
		).toHaveText('Today')
	})

	// @e2e navigation::the-teachers-onderwijs-group-has-no-sub-items
	test("a teacher's Learning group lists My timetable, Lessons and assignments and Grades, flat", async ({
		browser,
	}) => {
		const all = await blocks(await openApp(await teacher(browser)))
		const group = all.find((b) => b.caption === 'TeachingCaption')
		expect(group?.entries.map((e) => e.label)).toEqual([
			'My timetable',
			'Lessons and assignments',
			'Grades',
		])
		for (const entry of group?.entries ?? []) {
			expect(entry.collapsible, `${entry.id} has no disclosure control`).toBe(
				false,
			)
		}
	})

	// @e2e navigation::the-teachers-leerlingen-group-has-no-sub-items
	test("a teacher's Learners group lists Learners, Attendance, Progress and Care and dossier, flat", async ({
		browser,
	}) => {
		const all = await blocks(await openApp(await teacher(browser)))
		const group = all.find((b) => b.caption === 'LearnersCaption')
		expect(group?.entries.map((e) => e.label)).toEqual([
			'Learners',
			'Attendance',
			'Progress',
			'Care and dossier',
		])
		for (const entry of group?.entries ?? []) {
			expect(entry.collapsible, `${entry.id} has no disclosure control`).toBe(
				false,
			)
		}
	})

	// @e2e navigation::no-sidebar-item-has-children-of-its-own
	test('no item under Learning or Learners has children, for a teacher or a learner', async ({
		browser,
	}) => {
		for (const page of [await teacher(browser), await learner(browser)]) {
			const all = await blocks(await openApp(page))
			const grouped = all
				.filter((b) => b.caption !== '')
				.flatMap((b) => b.entries)
			expect(grouped.length).toBeGreaterThan(2)
			for (const entry of grouped) {
				expect(entry.children, `${entry.id} has no children`).toBe(0)
				expect(
					entry.collapsible,
					`${entry.id} has no disclosure control`,
				).toBe(false)
			}
		}
	})

	// @e2e navigation::a-learner-has-no-leerlingen-group
	test('a learner sees the top block and the Learning group only', async ({
		browser,
	}) => {
		const all = await blocks(await openApp(await learner(browser)))
		expect(all.map((b) => b.caption)).toEqual(['', 'TeachingCaption'])
		expect(idsOf(all, '')).toEqual(['Dashboard', 'GroupMyLearning'])
		expect(idsOf(all, 'TeachingCaption').length).toBeGreaterThan(3)
		await expect(
			(await learner(browser)).locator(
				'[data-testid="cn-nav"] [data-testid="cn-nav-caption-LearnersCaption"]',
			),
		).toHaveCount(0)
	})

	// @e2e navigation::one-dashboard-entry-replaces-three-role-rows
	test('an admin, a teacher and a learner each see exactly one Today entry, and it opens the dashboard', async ({
		browser,
		loggedInPage,
	}) => {
		for (const page of [
			loggedInPage,
			await teacher(browser),
			await learner(browser),
		]) {
			const nav = await openApp(page)
			const ids = (await blocks(nav)).flatMap((b) =>
				b.entries.map((e) => e.id),
			)
			expect(ids.filter((id) => id === 'Dashboard')).toHaveLength(1)
			for (const row of RETIRED_DASHBOARD_ROWS) {
				expect(ids).not.toContain(row)
			}
			await expect(
				nav.locator('.app-navigation__list .app-navigation-entry__name', {
					hasText: /^Today$/,
				}),
			).toHaveCount(1)

			await nav
				.locator('[data-testid="cn-nav-entry-GroupMyLearning"] a')
				.first()
				.click()
			await expect(page).not.toHaveURL(/\/apps\/learniq\/?$/)
			await nav
				.locator('[data-testid="cn-nav-entry-Dashboard"] a')
				.first()
				.click()
			await expect(page).toHaveURL(/\/apps\/learniq\/?$/)
			await expect(
				page.locator('[data-testid="cn-dashboard-page"]'),
			).toBeVisible({ timeout: 30_000 })
		}
	})
})
