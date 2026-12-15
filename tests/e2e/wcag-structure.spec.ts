import type { Page } from '@playwright/test'

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
import * as fs from 'fs'
import * as path from 'path'
import { effectiveManifest } from './effective-manifest.ts'
import { expect, test } from './fixtures.ts'
import { AUDIENCE, audiencePage } from './helpers/wcag-audience.ts'

/**
 * The structure pass of learniq's WCAG 2.1 manual audit: the criteria the
 * axe, keyboard, states, forms and judgement passes left without a record.
 *
 * Per page (every manifest page without a route parameter):
 *
 * - 2.4.1 Bypass blocks: a "Skip to main content" link whose target exists,
 *   and a main landmark. Missing either is a finding.
 * - 1.3.4 Orientation: the page drawn at 390x844 (portrait) and 844x390
 *   (landscape) shows its content in both, and nothing on the page is
 *   rotated to force one orientation. Blank content in one is a finding.
 * - 3.2.1 On focus: tabbing through the first 40 focusable elements of the
 *   app content changes neither the address nor opens a dialog. Either is a
 *   finding.
 * - 1.3.1 Info and relationships: a data table in the app content without a
 *   header cell is a finding.
 * - 2.4.5 Multiple ways and 3.1.2 Language of parts: the content links
 *   (navigation left out), whether the page has a search field, and every
 *   `lang` attribute inside the content, for the person judging.
 *
 *   WCAG_AUDIT=1 PLAYWRIGHT_BASE_URL=... \
 *     npx playwright test tests/e2e/wcag-structure.spec.ts
 *
 * One JSON record per page lands in WCAG_AUDIT_DIR (default
 * test-results/wcag-structure/<audience>).
 *
 * @e2e openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md#1-audit
 */

const APP_BASE = '/index.php/apps/learniq'
const OUT_DIR =
	process.env.WCAG_AUDIT_DIR
	?? path.resolve(
		__dirname,
		'..',
		'..',
		'test-results',
		'wcag-structure',
		AUDIENCE,
	)

const pages = (effectiveManifest as any).pages.filter(
	(p: any) => typeof p.route === 'string' && !p.route.includes(':'),
)

/**
 * Wait until learniq's own content has drawn.
 *
 * @param page The page.
 * @return Resolves when drawn or after 20 s.
 */
async function drawn(page: Page) {
	await page
		.waitForFunction(
			() => {
				const content = document.querySelector(
					'#app-content-vue, main.app-content',
				)
				return (
					!!content
					&& content.children.length > 0
					&& (content as HTMLElement).innerText.trim() !== ''
					&& !content.querySelector('.loading-icon, .icon-loading')
				)
			},
			undefined,
			{ timeout: 20_000 },
		)
		.catch(() => undefined)
}

/**
 * Collect landmarks, skip link, tables, content links, search fields and
 * language attributes.
 *
 * @param page The page.
 * @return The inventory.
 */
async function structure(page: Page) {
	return page.evaluate(() => {
		const content =
			document.querySelector('#app-content-vue, main.app-content')
			?? document.body
		const skip = [...document.querySelectorAll('a[href^="#"]')].find((a) =>
			/skip to main content|naar de hoofdinhoud/i.test(a.textContent ?? ''),
		)
		const skipTarget = skip
			? document.getElementById((skip.getAttribute('href') ?? '#').slice(1))
			: null
		const hasMain = !!document.querySelector('main, [role="main"]')
		const tables = [...content.querySelectorAll('table')].filter(
			(t) =>
				t.getAttribute('role') !== 'presentation'
				&& t.querySelectorAll('tr').length > 1,
		)
		const tablesWithoutHeaders = tables
			.filter(
				(t) =>
					!t.querySelector(
						'th, [role="columnheader"], [role="rowheader"]',
					),
			)
			.map((t) => (t.className || t.id || 'table').toString())
		const contentLinks = [
			...new Set(
				[...content.querySelectorAll('a[href]')]
					.filter(
						(a) => !a.closest('#app-navigation-vue, .app-navigation'),
					)
					.map(
						(a) =>
							(a.getAttribute('href') ?? '')
								.replace(/^.*\/apps\/learniq/, '')
								.split(/[?#]/)[0],
					)
					.filter((h) => h.startsWith('/')),
			),
		]
		const search = !!content.querySelector(
			'input[type="search"], [role="search"], input[placeholder*="earch" i], input[placeholder*="oek" i]',
		)
		const langs = [...content.querySelectorAll('[lang]')].map((el) =>
			el.getAttribute('lang'),
		)
		const rotated = [document.documentElement, document.body, content].some(
			(el) => {
				const t = getComputedStyle(el as Element).transform
				return t !== 'none' && t !== '' && !/^matrix\(1, 0, 0, 1,/.test(t)
			},
		)
		return {
			skipLink: !!skip,
			skipTarget: !!skipTarget,
			hasMain,
			tables: tables.length,
			tablesWithoutHeaders,
			contentLinks,
			search,
			langs: [...new Set(langs)],
			htmlLang: document.documentElement.lang,
			rotated,
		}
	})
}

/**
 * Whether the content shows text at the current viewport.
 *
 * @param page The page.
 * @return True when the content has visible text.
 */
async function contentShows(page: Page): Promise<boolean> {
	return page.evaluate(() => {
		const content = document.querySelector(
			'#app-content-vue, main.app-content',
		) as HTMLElement | null
		if (!content) {
			return false
		}
		const r = content.getBoundingClientRect()
		return r.width > 0 && r.height > 0 && content.innerText.trim() !== ''
	})
}

/**
 * Tab through the first focusable elements and report a change of context.
 *
 * @param page The page.
 * @return The changes seen (empty when none).
 */
async function focusChanges(page: Page): Promise<string[]> {
	const changes: string[] = []
	const start = page.url()
	const dialogs = async () =>
		page.locator('[role="dialog"]:visible, .modal-mask:visible').count()
	const before = await dialogs()
	await page
		.locator('#app-content-vue, main.app-content')
		.first()
		.evaluate((el) => {
			;(el as HTMLElement).setAttribute('tabindex', '-1')
			;(el as HTMLElement).focus()
		})
		.catch(() => undefined)
	for (let i = 0; i < 40; i++) {
		await page.keyboard.press('Tab')
		const inContent = await page.evaluate(
			() =>
				!!document.activeElement?.closest(
					'#app-content-vue, main.app-content',
				),
		)
		if (!inContent) {
			break
		}
		if (page.url() !== start) {
			changes.push(`address changed on focus ${i + 1}: ${page.url()}`)
			break
		}
		if ((await dialogs()) > before) {
			changes.push(`dialog opened on focus ${i + 1}`)
			break
		}
	}
	return changes
}

test.describe(`learniq WCAG 2.1 structure pass as ${AUDIENCE} (${pages.length} pages)`, () => {
	test.describe.configure({ mode: 'parallel' })
	test.skip(process.env.WCAG_AUDIT !== '1', 'opt-in: set WCAG_AUDIT=1')
	test.beforeAll(() => fs.mkdirSync(OUT_DIR, { recursive: true }))

	for (const p of pages) {
		test(`${p.id} (${p.route})`, async ({ browser, loggedInPage }) => {
			test.setTimeout(120_000)
			const page = await audiencePage(browser, loggedInPage)
			const record: Record<string, unknown> = {
				page: p.id,
				route: p.route,
				audience: AUDIENCE,
				date: new Date().toISOString(),
			}
			try {
				await page.setViewportSize({ width: 1280, height: 800 })
				await page.goto(`${APP_BASE}${p.route}`, {
					waitUntil: 'domcontentloaded',
					timeout: 30_000,
				})
				await drawn(page)
				const found = await structure(page)
				const onFocus = await focusChanges(page)
				await page.goto(`${APP_BASE}${p.route}`, {
					waitUntil: 'domcontentloaded',
					timeout: 30_000,
				})
				await page.setViewportSize({ width: 390, height: 844 })
				await drawn(page)
				const portrait = await contentShows(page)
				await page.setViewportSize({ width: 844, height: 390 })
				await page.waitForTimeout(300)
				const landscape = await contentShows(page)
				await page.setViewportSize({ width: 1280, height: 800 })
				Object.assign(record, found, {
					onFocus,
					portrait,
					landscape,
					status: 'scanned',
				})
				record.findings = {
					bypass:
						found.skipLink && found.skipTarget && found.hasMain
							? []
							: ['no working skip link or main landmark'],
					orientation: [
						...(portrait ? [] : ['portrait']),
						...(landscape ? [] : ['landscape']),
						...(found.rotated ? ['rotated'] : []),
					],
					onFocus,
					tablesWithoutHeaders: found.tablesWithoutHeaders,
				}
				expect(record.findings, `${p.id}: structure findings`).toEqual({
					bypass: [],
					orientation: [],
					onFocus: [],
					tablesWithoutHeaders: [],
				})
			} finally {
				fs.writeFileSync(
					path.join(OUT_DIR, `${p.id}.json`),
					JSON.stringify(record, null, '\t'),
				)
			}
		})
	}
})
