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
 * The inventory a person judges for learniq's WCAG 2.1 manual pass, after
 * wcag-audit, wcag-keyboard, wcag-states and wcag-forms decided what a
 * script can decide.
 *
 * Per page (every manifest page without a route parameter):
 *
 * - 2.4.6 Headings and labels: every heading in the app content with its
 *   level and text. An empty heading is a finding; the texts are kept for
 *   the person judging whether they describe.
 * - 2.4.4 Link purpose and 3.2.4 consistent identification: every link in
 *   the app content and the navigation with its accessible name and target.
 *   A link without a name is a finding; across pages the report lists one
 *   target reached under different names and one name leading to different
 *   targets.
 * - 4.1.2 for toggle groups: in a `role="group"` of two or more buttons, a
 *   button drawn as the chosen one (primary) while its peers are not must
 *   say so with `aria-pressed`; a chosen look without the state is a
 *   finding.
 * - 1.1.1 Non-text content: every img, svg with role img, canvas and
 *   input[type=image] in the app content with its text alternative; one
 *   without is a finding.
 *
 *   WCAG_AUDIT=1 PLAYWRIGHT_BASE_URL=... \
 *     npx playwright test tests/e2e/wcag-judgement.spec.ts
 *
 * One JSON record per page lands in WCAG_AUDIT_DIR (default
 * test-results/wcag-judgement/<audience>).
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
		'wcag-judgement',
		AUDIENCE,
	)

const pages = (effectiveManifest as any).pages.filter(
	(p: any) => typeof p.route === 'string' && !p.route.includes(':'),
)

/**
 * Collect headings, links, toggle groups and non-text content of the page.
 *
 * @param page The page.
 * @return The inventory.
 */
async function inventory(page: Page) {
	return page.evaluate(() => {
		const content =
			document.querySelector('#app-content-vue, main.app-content')
			?? document.body
		const visible = (el: Element) => {
			const r = (el as HTMLElement).getBoundingClientRect()
			const s = getComputedStyle(el)
			return (
				r.width > 0
				&& r.height > 0
				&& s.visibility !== 'hidden'
				&& s.display !== 'none'
			)
		}
		const nameOf = (el: Element): string => {
			const labelled = el.getAttribute('aria-labelledby')
			if (labelled) {
				return labelled
					.split(/\s+/)
					.map((id) => document.getElementById(id)?.textContent ?? '')
					.join(' ')
					.trim()
			}
			const label =
				el.getAttribute('aria-label') ?? el.getAttribute('alt') ?? ''
			if (label.trim() !== '') {
				return label.trim()
			}
			return (
				((el as HTMLElement).innerText ?? el.textContent ?? '')
					.replace(/\s+/g, ' ')
					.trim() || (el.getAttribute('title') ?? '').trim()
			)
		}
		const headings = [
			...content.querySelectorAll('h1, h2, h3, h4, h5, h6, [role="heading"]'),
		]
			.filter(visible)
			.map((h) => ({
				level: Number(h.getAttribute('aria-level') ?? h.tagName.slice(1)),
				text: nameOf(h),
			}))
		const linkRoots = [
			content,
			document.querySelector('#app-navigation-vue, .app-navigation'),
		].filter(Boolean) as Element[]
		const links = linkRoots
			.flatMap((root) => [...root.querySelectorAll('a[href]')])
			.filter(visible)
			.map((a) => ({
				name: nameOf(a),
				href:
					a.getAttribute('href') === '#'
						? '#'
						: new URL((a as HTMLAnchorElement).href).pathname.replace(
								/\/index\.php/,
								'',
							),
			}))
		const toggles: string[] = []
		for (const group of content.querySelectorAll('[role="group"]')) {
			const buttons = [
				...group.querySelectorAll(':scope > button, :scope > * > button'),
			].filter(visible)
			if (buttons.length < 2) {
				continue
			}
			const primary = buttons.filter(
				(b) =>
					b.className.includes('--vue-primary')
					|| b.className.includes('primary'),
			)
			if (primary.length === 0 || primary.length === buttons.length) {
				continue
			}
			for (const b of primary) {
				if (
					!b.hasAttribute('aria-pressed')
					&& !b.hasAttribute('aria-checked')
					&& !b.hasAttribute('aria-selected')
					&& !b.hasAttribute('aria-current')
				) {
					toggles.push(
						`${group.getAttribute('aria-label') ?? 'group'}: ${nameOf(b)}`,
					)
				}
			}
		}
		const nonText = [
			...content.querySelectorAll(
				'img, svg[role="img"], canvas, input[type="image"]',
			),
		]
			.filter(visible)
			.filter(
				(el) =>
					el.getAttribute('aria-hidden') !== 'true'
					&& el.getAttribute('role') !== 'presentation',
			)
			.map((el) => ({
				tag: el.tagName.toLowerCase(),
				alt:
					nameOf(el)
					|| (el.querySelector('title')?.textContent ?? '').trim(),
			}))
		return { headings, links, toggles, nonText, title: document.title }
	})
}

test.describe(`learniq WCAG 2.1 judgement inventory as ${AUDIENCE} (${pages.length} pages)`, () => {
	test.describe.configure({ mode: 'parallel' })
	test.skip(process.env.WCAG_AUDIT !== '1', 'opt-in: set WCAG_AUDIT=1')
	test.beforeAll(() => fs.mkdirSync(OUT_DIR, { recursive: true }))

	for (const p of pages) {
		test(`${p.id} (${p.route})`, async ({ browser, loggedInPage }) => {
			test.setTimeout(90_000)
			const page = await audiencePage(browser, loggedInPage)
			const record: Record<string, unknown> = {
				page: p.id,
				route: p.route,
				audience: AUDIENCE,
				date: new Date().toISOString(),
			}
			try {
				await page.goto(`${APP_BASE}${p.route}`, {
					waitUntil: 'domcontentloaded',
					timeout: 30_000,
				})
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
								&& !content.querySelector(
									'.loading-icon, .icon-loading',
								)
							)
						},
						undefined,
						{ timeout: 20_000 },
					)
					.catch(() => undefined)
				const found = await inventory(page)
				Object.assign(record, found, { status: 'scanned' })
				const emptyHeadings = found.headings.filter(
					(h) => h.text === '',
				).length
				const unnamedLinks = found.links
					.filter((l) => l.name === '')
					.map((l) => l.href)
				const noAlt = found.nonText
					.filter((n) => n.alt === '')
					.map((n) => n.tag)
				record.findings = {
					emptyHeadings,
					unnamedLinks,
					toggles: found.toggles,
					noAlt,
				}
				expect(
					record.findings,
					`${p.id}: judgement inventory findings`,
				).toEqual({
					emptyHeadings: 0,
					unnamedLinks: [],
					toggles: [],
					noAlt: [],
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
