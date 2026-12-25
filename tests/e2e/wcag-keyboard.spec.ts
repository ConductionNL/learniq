import type { Page } from '@playwright/test'

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
import * as fs from 'fs'
import * as path from 'path'
import { effectiveManifest } from './effective-manifest.ts'
import { expect, test } from './fixtures.ts'

/**
 * The scripted keyboard part of learniq's WCAG 2.1 manual pass: what axe
 * cannot decide about the keyboard on learniq's own content.
 *
 * Per page (every manifest page without a route parameter), signed in as
 * admin: focus moves into the app content, then Tab is pressed up to
 * TAB_STEPS times. For every element that receives focus inside the content:
 *
 * - 2.4.7 Focus visible: its computed outline, box-shadow, border and
 *   background while focused (on the element and its five nearest
 *   ancestors, where a select draws its ring) are compared with the same
 *   boxes blurred; no difference means no visible focus.
 * - 1.4.11 Non-text contrast: every colour the focus adds (outline, border,
 *   ring, background) is measured against what is behind its box, and the
 *   best must reach 3:1; a text field's border must reach 3:1 too.
 * - 2.4.3 Focus order: a positive tabindex inside the content reorders focus
 *   away from the reading order and is recorded; so is focus that stops
 *   moving (a trap, 2.1.2).
 *
 * Opt-in, like wcag-audit.spec.ts:
 *
 *   WCAG_AUDIT=1 PLAYWRIGHT_BASE_URL=... \
 *     npx playwright test tests/e2e/wcag-keyboard.spec.ts
 *
 * One JSON record per page lands in WCAG_AUDIT_DIR (default
 * test-results/wcag-keyboard). A focused element without a visible focus or
 * under 3:1, a positive tabindex or a trap fails that page's test.
 *
 * @e2e openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md#1-audit
 */

const APP_BASE = '/index.php/apps/learniq'
const TAB_STEPS = 15
const OUT_DIR =
	process.env.WCAG_AUDIT_DIR
	?? path.resolve(__dirname, '..', '..', 'test-results', 'wcag-keyboard')

const pages = (effectiveManifest as any).pages.filter(
	(p: any) => typeof p.route === 'string' && !p.route.includes(':'),
)

type FocusStep = {
	probe: string
	target: string
	visible: boolean
	tabindex: number | null
	focusContrast: number | null
	boundaryContrast: number | null
}

/** WCAG 1.4.11: a focus indicator and a control's boundary need 3:1. */
const NON_TEXT_CONTRAST = 3

/**
 * Press Tab and describe the element that then has focus, when it is inside
 * the app content.
 *
 * @param page The page.
 * @return The step, or null when focus left the content.
 */
async function tabStep(page: Page): Promise<FocusStep | null> {
	await page.keyboard.press('Tab')
	return page.evaluate(() => {
		const el = document.activeElement as HTMLElement | null
		const content =
			document.querySelector('#app-content-vue, main.app-content')
			?? document.querySelector('#content')
		if (!el || !content || !content.contains(el) || el === content) {
			return null
		}
		// Identity, not the selector: many buttons share one class list.
		const seen = !!el.dataset.kbProbe
		if (!seen) {
			el.dataset.kbProbe = String(
				document.querySelectorAll('[data-kb-probe]').length + 1,
			)
		}
		let visible = el.dataset.kbVisible === '1'
		let focusContrast = el.dataset.kbFocusContrast
			? Number(el.dataset.kbFocusContrast)
			: null
		let boundaryContrast = el.dataset.kbBoundaryContrast
			? Number(el.dataset.kbBoundaryContrast)
			: null
		// Measure on the first visit only: blurring and refocusing an element
		// that takes several Tabs itself (a date input's day, month and year)
		// would reset it to its first part and read as a trap.
		if (!seen) {
			const props = [
				'outline-style',
				'outline-width',
				'outline-color',
				'box-shadow',
				'border-top-color',
				'border-bottom-color',
				'background-color',
				'text-decoration-line',
			]
			// The element and its five nearest ancestors: a select draws its
			// focus ring on its toggle (:focus-within), not on the search input.
			const boxes: Element[] = [el]
			for (
				let a = el.parentElement;
				a && boxes.length < 6 && a !== content;
				a = a.parentElement
			) {
				boxes.push(a)
			}
			const look = () =>
				boxes
					.map((box) => {
						const cs = getComputedStyle(box)
						return props.map((p) => cs.getPropertyValue(p)).join('|')
					})
					.join('/')
			// 1.4.11 helpers: the colours a box paints around itself, and their
			// contrast against what is behind it.
			type Rgb = { r: number; g: number; b: number; a: number }
			const parse = (c: string): Rgb | null => {
				const m = c.match(/rgba?\(([^)]+)\)/)
				if (!m) {
					return null
				}
				const [r, g, b, a = 1] = m[1]
					.split(/[\s,/]+/)
					.filter(Boolean)
					.map(Number)
				return { r, g, b, a }
			}
			const lum = ({ r, g, b }: Rgb) => {
				const f = (v: number) => {
					const c = v / 255
					return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
				}
				return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b)
			}
			const ratio = (x: Rgb, y: Rgb) => {
				const [hi, lo] = [lum(x), lum(y)].sort((p, q) => q - p)
				return (hi + 0.05) / (lo + 0.05)
			}
			const behind = (box: Element): Rgb => {
				for (let n = box.parentElement; n; n = n.parentElement) {
					const c = parse(getComputedStyle(n).backgroundColor)
					if (c && c.a > 0.9) {
						return c
					}
				}
				return { r: 255, g: 255, b: 255, a: 1 }
			}
			// The colours a box paints, by slot, so a slot that changes on focus
			// is told apart from the same colour elsewhere on the box.
			const paints = (box: Element): Record<string, string> => {
				const cs = getComputedStyle(box)
				const out: Record<string, string> = {
					background: cs.backgroundColor,
				}
				if (cs.outlineStyle !== 'none' && parseFloat(cs.outlineWidth) > 0) {
					out.outline = cs.outlineColor
				}
				for (const side of ['top', 'bottom']) {
					if (
						parseFloat(cs.getPropertyValue(`border-${side}-width`)) > 0
					) {
						out[`border-${side}`] = cs.getPropertyValue(
							`border-${side}-color`,
						)
					}
				}
				;(cs.boxShadow.match(/rgba?\([^)]+\)/g) ?? []).forEach((c, i) => {
					out[`shadow-${i}`] = c
				})
				return out
			}
			const painted = () => boxes.map((box) => paints(box))
			const focused = look()
			const focusedPaint = painted()
			const outlineShown =
				getComputedStyle(el).outlineStyle !== 'none'
				&& parseFloat(getComputedStyle(el).outlineWidth) > 0
			el.blur()
			const blurred = look()
			const blurredPaint = painted()
			el.focus({ preventScroll: true })
			visible = outlineShown || focused !== blurred
			el.dataset.kbVisible = visible ? '1' : '0'
			// The focus indicator: every colour painted only while focused, at its
			// best contrast against what is behind its box.
			let best = 0
			boxes.forEach((box, i) => {
				const bg = behind(box)
				for (const [slot, c] of Object.entries(focusedPaint[i])) {
					if (blurredPaint[i][slot] === c) {
						continue
					}
					const rgb = parse(c)
					if (rgb && rgb.a > 0) {
						best = Math.max(best, ratio(rgb, bg))
					}
				}
			})
			focusContrast = visible ? Math.round(best * 100) / 100 : null
			if (focusContrast !== null) {
				el.dataset.kbFocusContrast = String(focusContrast)
			}
			// A text field's boundary while not focused (its border).
			if (
				el.matches(
					'input:not([type=checkbox]):not([type=radio]):not([type=hidden]), textarea, select',
				)
			) {
				const cs = getComputedStyle(el)
				const border =
					parseFloat(cs.borderBottomWidth) > 0
						? parse(cs.borderBottomColor)
						: null
				if (border && border.a > 0) {
					boundaryContrast =
						Math.round(ratio(border, behind(el)) * 100) / 100
					el.dataset.kbBoundaryContrast = String(boundaryContrast)
				}
			}
		}
		const id = el.id ? `#${el.id}` : ''
		const cls =
			typeof el.className === 'string' && el.className.trim() !== ''
				? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.')
				: ''
		const ti = el.getAttribute('tabindex')
		return {
			probe: el.dataset.kbProbe,
			target: `${el.tagName.toLowerCase()}${id}${cls}`,
			visible,
			tabindex: ti === null ? null : Number(ti),
			focusContrast,
			boundaryContrast,
		}
	})
}

test.describe(`learniq WCAG 2.1 keyboard pass (${pages.length} pages)`, () => {
	test.describe.configure({ mode: 'parallel' })
	test.skip(process.env.WCAG_AUDIT !== '1', 'opt-in: set WCAG_AUDIT=1')
	test.beforeAll(() => fs.mkdirSync(OUT_DIR, { recursive: true }))

	for (const p of pages) {
		test(`${p.id} (${p.route})`, async ({ loggedInPage: page }) => {
			test.setTimeout(90_000)
			const record: Record<string, unknown> = {
				page: p.id,
				route: p.route,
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
							// learniq's own content, not Nextcloud's #content wrapper, which
							// has children before the page has rendered anything.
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
				// Start just before the content, so the first Tab lands on its first
				// focusable element, as a keyboard user arriving via the skip link.
				await page.evaluate(() => {
					const content = (document.querySelector(
						'#app-content-vue, main.app-content',
					) ?? document.querySelector('#content')) as HTMLElement | null
					if (content) {
						content.setAttribute('tabindex', '-1')
						content.focus({ preventScroll: true })
					}
				})
				const steps: FocusStep[] = []
				for (let i = 0; i < TAB_STEPS; i++) {
					const step = await tabStep(page)
					if (step === null) {
						break
					}
					steps.push(step)
				}
				const invisible = steps
					.filter((s) => !s.visible)
					.map((s) => s.target)
				const positive = steps
					.filter((s) => (s.tabindex ?? 0) > 0)
					.map((s) => s.target)
				const trapped =
					steps.length === TAB_STEPS
					&& new Set(steps.map((s) => s.probe)).size === 1
				const lowFocus = steps
					.filter(
						(s) =>
							s.focusContrast !== null
							&& s.focusContrast < NON_TEXT_CONTRAST,
					)
					.map((s) => `${s.target} ${s.focusContrast}:1`)
				const lowBoundary = steps
					.filter(
						(s) =>
							s.boundaryContrast !== null
							&& s.boundaryContrast < NON_TEXT_CONTRAST,
					)
					.map((s) => `${s.target} ${s.boundaryContrast}:1`)
				record.status = 'scanned'
				record.steps = steps
				record.focusNotVisible = invisible
				record.positiveTabindex = positive
				record.trapped = trapped
				record.focusContrastLow = lowFocus
				record.boundaryContrastLow = lowBoundary
				expect(
					{ invisible, positive, trapped, lowFocus, lowBoundary },
					`${p.id}: keyboard findings`,
				).toEqual({
					invisible: [],
					positive: [],
					trapped: false,
					lowFocus: [],
					lowBoundary: [],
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
