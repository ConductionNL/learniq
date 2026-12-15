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
 * The scripted states part of learniq's WCAG 2.1 manual pass: what
 * wcag-keyboard.spec.ts left to a human that a script can still measure.
 *
 * Per page (every manifest page without a route parameter), signed in as
 * the audience of WCAG_AUDIENCE (admin by default; any other signs in with
 * WCAG_USER / WCAG_PASSWORD, as wcag-audit.spec.ts):
 *
 * - 2.4.3 Focus order against the visual order: Tab is pressed up to
 *   TAB_STEPS times from the start of the content and the box of every
 *   focused element is kept (layout coordinates, scroll offsets added back). A step whose box lies wholly
 *   above the previous one and does not start to its right (a next column)
 *   goes backwards in the reading order and is recorded.
 * - 1.4.11 Non-text contrast of selected states (aria-selected, aria-current,
 *   aria-pressed, aria-checked, checked inputs): the colours that differ
 *   between the selected element and an unselected peer (same tag and role,
 *   same parent or grandparent; ::before and ::after included, where tabs
 *   draw their underline) are measured against what is behind them and
 *   against the peer's colour in the same slot; the best must reach 3:1. A
 *   state shown without a colour change (weight, underline, a check icon) is
 *   recorded as a non-colour cue and needs no ratio. A selected element that
 *   looks the same as its peer is a finding.
 * - 1.4.11 for icon-only controls: a button or link whose only content is an
 *   icon is identified by that icon, so its colour must reach 3:1 against
 *   the control's background.
 * - 1.4.11 for graphics: an svg of 48 x 48 px or more outside a control
 *   (a chart, a diagram) has every distinct fill and stroke measured against
 *   its background; the lowest is recorded for review, a part under 3:1 is a
 *   finding.
 *
 * - 1.4.13 Content on hover or focus: the first 25 visible controls are
 *   hovered; content the page draws itself (not a native title) must stay
 *   while the pointer moves onto it and go away on Escape.
 * - An inventory for the criteria judged across pages: the document title
 *   (2.4.2), the page language (3.1.1) and the navigation's entries in order
 *   (3.2.3); an empty title or language is a finding.
 *
 * Hover is not measured: WCAG's Understanding 1.4.11 does not require a
 * hover indicator to reach 3:1. Disabled controls are inactive components
 * and exempt; they are counted only.
 *
 * Opt-in, like wcag-keyboard.spec.ts:
 *
 *   WCAG_AUDIT=1 PLAYWRIGHT_BASE_URL=... \
 *     npx playwright test tests/e2e/wcag-states.spec.ts
 *
 * One JSON record per page lands in WCAG_AUDIT_DIR (default
 * test-results/wcag-states).
 *
 * @e2e openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md#1-audit
 */

const APP_BASE = '/index.php/apps/learniq'
const TAB_STEPS = 40
const HOVER_PROBES = 25
const NON_TEXT_CONTRAST = 3
const OUT_DIR =
	process.env.WCAG_AUDIT_DIR
	?? path.resolve(__dirname, '..', '..', 'test-results', 'wcag-states', AUDIENCE)

const pages = (effectiveManifest as any).pages.filter(
	(p: any) => typeof p.route === 'string' && !p.route.includes(':'),
)

type Box = {
	target: string
	scroller: string
	x: number
	y: number
	fx: number
	fy: number
	w: number
	h: number
}

/**
 * Press Tab and return the box of the element that then has focus, when it
 * is inside the app content and visible.
 *
 * @param page The page.
 * @return The box, 'outside' when focus left the content, or null for an
 *  element without a box.
 */
async function tabBox(page: Page): Promise<Box | 'outside' | null> {
	await page.keyboard.press('Tab')
	return page.evaluate(() => {
		const el = document.activeElement as HTMLElement | null
		const content = document.querySelector('#app-content-vue, main.app-content')
		if (!el || !content || !content.contains(el) || el === content) {
			return 'outside'
		}
		const r = el.getBoundingClientRect()
		if (r.width === 0 && r.height === 0) {
			return null
		}
		const id = el.id ? `#${el.id}` : ''
		const cls =
			typeof el.className === 'string' && el.className.trim() !== ''
				? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.')
				: ''
		const label = (el.getAttribute('aria-label') ?? el.innerText ?? '')
			.trim()
			.slice(0, 30)
		// Layout position, not viewport position: the content scrolls inside
		// its own container as focus moves, so add back the scroll offset of
		// the content and its ancestors (x, y). A scroll area inside the
		// content (a widget, a board column) scrolls too; within one such area
		// the full offsets are used (fx, fy), between areas the outer ones, as
		// the inner offsets would push an area's rows past the areas below it.
		let sx = window.scrollX
		let sy = window.scrollY
		for (let a: Element | null = content; a; a = a.parentElement) {
			sx += a.scrollLeft
			sy += a.scrollTop
		}
		let fx = sx
		let fy = sy
		let scroller = ''
		for (let a = el.parentElement; a && a !== content; a = a.parentElement) {
			fx += a.scrollLeft
			fy += a.scrollTop
			const cs = getComputedStyle(a)
			if (
				scroller === ''
				&& /(auto|scroll)/.test(cs.overflowY + cs.overflowX)
				&& (a.scrollHeight > a.clientHeight || a.scrollWidth > a.clientWidth)
			) {
				const h = a as HTMLElement
				if (!h.dataset.kbScroller) {
					h.dataset.kbScroller = String(
						document.querySelectorAll('[data-kb-scroller]').length + 1,
					)
				}
				scroller = h.dataset.kbScroller
			}
		}
		return {
			target: `${el.tagName.toLowerCase()}${id}${cls}${label ? ` "${label}"` : ''}`,
			scroller,
			x: Math.round(r.left + sx),
			y: Math.round(r.top + sy),
			fx: Math.round(r.left + fx),
			fy: Math.round(r.top + fy),
			w: Math.round(r.width),
			h: Math.round(r.height),
		}
	})
}

/**
 * Measure the selected states, icon-only controls and graphics of the
 * content.
 *
 * @param page The page.
 * @return The measurements.
 */
async function measureStates(page: Page) {
	return page.evaluate((minRatio) => {
		const content = document.querySelector(
			'#app-content-vue, main.app-content',
		) as HTMLElement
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
			return Math.round(((hi + 0.05) / (lo + 0.05)) * 100) / 100
		}
		// The opaque background behind a box, starting at the box itself when
		// `self` is set (an icon inside a coloured button).
		const behind = (box: Element, self = false): Rgb => {
			for (
				let n: Element | null = self ? box : box.parentElement;
				n;
				n = n.parentElement
			) {
				const c = parse(getComputedStyle(n).backgroundColor)
				if (c && c.a > 0.9) {
					return c
				}
			}
			return { r: 255, g: 255, b: 255, a: 1 }
		}
		const visible = (el: Element) => {
			const r = el.getBoundingClientRect()
			const cs = getComputedStyle(el)
			return (
				r.width > 0
				&& r.height > 0
				&& cs.visibility !== 'hidden'
				&& cs.display !== 'none'
			)
		}
		const describe = (el: Element) => {
			const h = el as HTMLElement
			const cls =
				typeof h.className === 'string' && h.className.trim() !== ''
					? '.' + h.className.trim().split(/\s+/).slice(0, 2).join('.')
					: ''
			const label = (h.getAttribute('aria-label') ?? h.innerText ?? '')
				.trim()
				.slice(0, 30)
			return `${h.tagName.toLowerCase()}${cls}${label ? ` "${label}"` : ''}`
		}
		// Colours a box paints, by slot, pseudo-elements included.
		const paints = (el: Element): Record<string, string> => {
			const out: Record<string, string> = {}
			for (const pseudo of ['', '::before', '::after']) {
				const cs = getComputedStyle(el, pseudo || null)
				if (pseudo && (cs.content === 'none' || cs.content === 'normal')) {
					continue
				}
				out[`${pseudo}background`] = cs.backgroundColor
				for (const side of ['top', 'right', 'bottom', 'left']) {
					if (
						parseFloat(cs.getPropertyValue(`border-${side}-width`)) > 0
						&& cs.getPropertyValue(`border-${side}-style`) !== 'none'
					) {
						out[`${pseudo}border-${side}`] = cs.getPropertyValue(
							`border-${side}-color`,
						)
					}
				}
				if (cs.outlineStyle !== 'none' && parseFloat(cs.outlineWidth) > 0) {
					out[`${pseudo}outline`] = cs.outlineColor
				}
				;(cs.boxShadow.match(/rgba?\([^)]+\)/g) ?? []).forEach((c, i) => {
					out[`${pseudo}shadow-${i}`] = c
				})
			}
			return out
		}
		const nonColour = (el: Element): string => {
			const cs = getComputedStyle(el)
			return [
				cs.fontWeight,
				cs.textDecorationLine,
				cs.fontStyle,
				el.querySelectorAll('svg').length,
				(el as HTMLElement).innerText?.trim() ?? '',
			].join('|')
		}

		// Selected states.
		const selector =
			'[aria-selected="true"], [aria-current]:not([aria-current="false"]), '
			+ '[aria-pressed="true"], [aria-checked="true"], input:checked'
		const selected: Array<Record<string, unknown>> = []
		for (const raw of Array.from(content.querySelectorAll(selector))) {
			let el: Element = raw
			const isInput = raw.matches('input')
			if (isInput) {
				// A styled checkbox or radio hides the input and draws an icon.
				const r = raw.getBoundingClientRect()
				if (
					r.width <= 2
					|| r.height <= 2
					|| getComputedStyle(raw).opacity === '0'
				) {
					el = raw.closest('.checkbox-radio-switch, label') ?? raw
				}
			}
			if (!visible(el)) {
				continue
			}
			const role = raw.getAttribute('role') ?? ''
			const peerSel = isInput
				? `input[type="${(raw as HTMLInputElement).type}"]:not(:checked)`
				: `${raw.tagName.toLowerCase()}${role ? `[role="${role}"]` : ''}`
			const scopes = [
				raw.parentElement,
				raw.parentElement?.parentElement,
				raw.parentElement?.parentElement?.parentElement,
			]
			let peerRaw: Element | null = null
			for (const scope of scopes) {
				if (!scope) {
					continue
				}
				peerRaw =
					Array.from(scope.querySelectorAll(peerSel)).find(
						(c) =>
							c !== raw
							&& !c.matches(selector)
							&& !c.hasAttribute('disabled'),
					) ?? null
				if (peerRaw) {
					break
				}
			}
			const record: Record<string, unknown> = {
				target: describe(el),
				state: raw.getAttribute('aria-selected')
					? 'aria-selected'
					: raw.getAttribute('aria-current')
						? 'aria-current'
						: raw.getAttribute('aria-pressed')
							? 'aria-pressed'
							: raw.getAttribute('aria-checked')
								? 'aria-checked'
								: 'checked',
			}
			if (isInput && el !== raw) {
				// The icon is the indicator: checked and unchecked draw different
				// shapes, so the cue is the shape and its colour must reach 3:1.
				const svg = el.querySelector('svg')
				const fill = svg ? parse(getComputedStyle(svg).color) : null
				record.cue = 'icon shape'
				record.ratio = fill ? ratio(fill, behind(el, true)) : null
				record.pass =
					record.ratio !== null && (record.ratio as number) >= minRatio
				selected.push(record)
				continue
			}
			if (!peerRaw) {
				record.cue = 'no unselected peer'
				record.pass = true
				selected.push(record)
				continue
			}
			const a = paints(raw)
			const b = paints(peerRaw)
			const bg = behind(raw)
			let best = 0
			let differs = false
			for (const slot of new Set([...Object.keys(a), ...Object.keys(b)])) {
				const ca = a[slot] ?? 'rgba(0, 0, 0, 0)'
				const cb = b[slot] ?? 'rgba(0, 0, 0, 0)'
				if (ca === cb) {
					continue
				}
				const pa = parse(ca)
				if (!pa || pa.a === 0) {
					continue
				}
				differs = true
				const pb = parse(cb)
				best = Math.max(
					best,
					ratio(pa, bg),
					pb && pb.a > 0.9 ? ratio(pa, pb) : 0,
				)
			}
			const cueText = nonColour(raw) !== nonColour(peerRaw)
			record.peer = describe(peerRaw)
			if (differs && best >= minRatio) {
				record.cue = 'colour'
				record.ratio = best
				record.pass = true
			} else if (cueText) {
				record.cue = 'non-colour (weight, decoration or icon)'
				record.ratio = differs ? best : null
				record.pass = true
			} else {
				record.cue = differs ? 'colour' : 'none'
				record.ratio = differs ? best : null
				record.pass = false
			}
			selected.push(record)
		}

		// Icon-only controls.
		const icons: Array<Record<string, unknown>> = []
		for (const el of Array.from(
			content.querySelectorAll('button, a[href], [role="button"]'),
		)) {
			if (
				!visible(el)
				|| (el as HTMLElement).innerText.trim() !== ''
				|| el.matches('[disabled], [aria-disabled="true"]')
			) {
				continue
			}
			const svg = el.querySelector('svg')
			if (!svg) {
				continue
			}
			const shape = svg.querySelector('path, circle, rect, polygon') ?? svg
			const scs = getComputedStyle(shape)
			const colour =
				parse(scs.fill !== 'none' ? scs.fill : scs.stroke)
				?? parse(getComputedStyle(svg).color)
			if (!colour || colour.a === 0) {
				continue
			}
			const r = ratio(colour, behind(el, true))
			icons.push({ target: describe(el), ratio: r, pass: r >= minRatio })
		}

		// Graphics: larger svgs outside a control.
		const graphics: Array<Record<string, unknown>> = []
		for (const svg of Array.from(content.querySelectorAll('svg'))) {
			const rect = svg.getBoundingClientRect()
			if (
				rect.width < 48
				|| rect.height < 48
				|| svg.closest('button, a, [role="button"]')
				|| !visible(svg)
			) {
				continue
			}
			const bg = behind(svg, true)
			const seen = new Map<string, number>()
			for (const shape of Array.from(
				svg.querySelectorAll(
					'path, circle, rect, line, polyline, polygon, ellipse',
				),
			)) {
				const cs = getComputedStyle(shape)
				for (const c of [cs.fill, cs.stroke]) {
					const p = parse(c)
					if (p && p.a > 0.2 && !seen.has(c)) {
						seen.set(c, ratio(p, bg))
					}
				}
			}
			if (seen.size === 0) {
				continue
			}
			const ratios = [...seen.values()]
			// A shape in the background colour is the ground, not a part.
			const parts = ratios.filter((r) => r > 1.05)
			const lowest = parts.length ? Math.min(...parts) : null
			graphics.push({
				target: describe(svg.parentElement ?? svg),
				size: `${Math.round(rect.width)}x${Math.round(rect.height)}`,
				colours: Object.fromEntries(seen),
				lowest,
				pass: lowest === null || lowest >= minRatio,
			})
		}

		const disabled = content.querySelectorAll(
			'[disabled], [aria-disabled="true"]',
		).length
		// Inventory for the criteria a person judges across pages: the title
		// (2.4.2), the language (3.1.1) and the navigation's order (3.2.3).
		const nav = Array.from(
			document.querySelectorAll('#app-navigation-vue a, .app-navigation a'),
		)
			.map((a) => (a as HTMLElement).innerText.trim().split('\n')[0])
			.filter((t) => t !== '')
		return {
			selected,
			icons,
			graphics,
			disabled,
			title: document.title,
			lang: document.documentElement.lang,
			nav,
		}
	}, NON_TEXT_CONTRAST)
}

/** Content a page draws on hover or focus itself (not a native title). */
const HOVER_CONTENT =
	'[role="tooltip"], .v-popper__popper--shown, .popover, .tooltip'

/**
 * WCAG 1.4.13 Content on hover or focus: hover the first HOVER_PROBES
 * visible controls of the content. Where the page draws content of its own
 * (a tooltip or popover, not a native title, which the browser controls),
 * it must be hoverable (it stays while the pointer moves onto it) and
 * dismissible (Escape removes it without moving the pointer or focus).
 *
 * @param page The page.
 * @return One record per control that showed content.
 */
async function hoverContent(
	page: Page,
): Promise<Array<{ target: string; hoverable: boolean; dismissible: boolean }>> {
	const shown = () =>
		page.evaluate(
			(sel) =>
				Array.from(document.querySelectorAll(sel)).filter(
					(e) =>
						(e as HTMLElement).offsetParent !== null
						|| getComputedStyle(e).position === 'fixed',
				).length,
			HOVER_CONTENT,
		)
	const out: Array<{ target: string; hoverable: boolean; dismissible: boolean }> =
		[]
	const controls = await page
		.locator(
			'#app-content-vue button, #app-content-vue a[href], main.app-content button, main.app-content a[href]',
		)
		.all()
	let probed = 0
	for (const control of controls) {
		if (probed >= HOVER_PROBES) {
			break
		}
		if (!(await control.isVisible().catch(() => false))) {
			continue
		}
		probed++
		const before = await shown()
		await control.hover({ timeout: 2_000 }).catch(() => undefined)
		await page.waitForTimeout(350)
		if ((await shown()) <= before) {
			continue
		}
		const target = (
			(await control.getAttribute('aria-label'))
			?? (await control.innerText().catch(() => ''))
			?? ''
		)
			.trim()
			.slice(0, 40)
		// Hoverable: move the pointer onto the content; it must stay.
		const box = await page
			.locator(HOVER_CONTENT)
			.last()
			.boundingBox()
			.catch(() => null)
		if (box) {
			await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, {
				steps: 4,
			})
			await page.waitForTimeout(300)
		}
		const hoverable = (await shown()) > before
		// Dismissible: back on the control, Escape must remove it.
		await control.hover({ timeout: 2_000 }).catch(() => undefined)
		await page.waitForTimeout(300)
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
		const dismissible = (await shown()) <= before
		out.push({ target, hoverable, dismissible })
		await page.mouse.move(0, 0)
	}
	return out
}

/**
 * Steps that go backwards in the reading order: wholly above the previous
 * focused box and not starting to its right (which would be a next column).
 *
 * @param boxes The focused boxes in Tab order.
 * @return One line per backward step.
 */
function backwardSteps(boxes: Box[]): string[] {
	const out: string[] = []
	for (let i = 1; i < boxes.length; i++) {
		const same =
			boxes[i - 1].scroller !== ''
			&& boxes[i - 1].scroller === boxes[i].scroller
		const at = (b: Box) => (same ? { ...b, x: b.fx, y: b.fy } : b)
		const prev = at(boxes[i - 1])
		const next = at(boxes[i])
		const whollyAbove = next.y + next.h <= prev.y - 4
		const nextColumn = next.x >= prev.x + prev.w
		if (whollyAbove && !nextColumn) {
			out.push(
				`${prev.target} (${prev.x},${prev.y}) -> ${next.target} (${next.x},${next.y})`,
			)
		}
	}
	return out
}

test.describe(`learniq WCAG 2.1 states pass as ${AUDIENCE} (${pages.length} pages)`, () => {
	test.describe.configure({ mode: 'parallel' })
	test.skip(process.env.WCAG_AUDIT !== '1', 'opt-in: set WCAG_AUDIT=1')
	test.beforeAll(() => fs.mkdirSync(OUT_DIR, { recursive: true }))

	for (const p of pages) {
		test(`${p.id} (${p.route})`, async ({ browser, loggedInPage }) => {
			test.setTimeout(150_000)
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
				const states = await measureStates(page)
				await page.evaluate(() => {
					const content = document.querySelector(
						'#app-content-vue, main.app-content',
					) as HTMLElement | null
					if (content) {
						content.setAttribute('tabindex', '-1')
						content.focus({ preventScroll: true })
					}
				})
				const boxes: Box[] = []
				for (let i = 0; i < TAB_STEPS; i++) {
					const box = await tabBox(page)
					if (box === 'outside') {
						break
					}
					if (box !== null) {
						boxes.push(box)
					}
				}
				const backward = backwardSteps(boxes)
				const hovers = await hoverContent(page)
				record.hoverContent = hovers
				const hoverFindings = hovers
					.filter((h) => !h.hoverable || !h.dismissible)
					.map(
						(h) =>
							`${h.target}${h.hoverable ? '' : ' not hoverable'}${h.dismissible ? '' : ' not dismissible'}`,
					)
				record.status = 'scanned'
				record.focusSteps = boxes.length
				record.backwardSteps = backward
				record.selected = states.selected
				record.iconControls = states.icons
				record.graphics = states.graphics
				record.disabledCount = states.disabled
				record.title = states.title
				record.lang = states.lang
				record.navigation = states.nav
				const lowSelected = states.selected
					.filter((s) => !s.pass)
					.map((s) => `${s.target} ${s.cue} ${s.ratio ?? ''}`)
				const lowIcons = states.icons
					.filter((s) => !s.pass)
					.map((s) => `${s.target} ${s.ratio}:1`)
				const lowGraphics = states.graphics
					.filter((s) => !s.pass)
					.map((s) => `${s.target} ${s.lowest}:1`)
				const untitled =
					states.title.trim() === '' || states.lang.trim() === ''
				record.findings = {
					backward,
					lowSelected,
					lowIcons,
					lowGraphics,
					untitled,
					hoverFindings,
				}
				expect(
					{
						backward,
						lowSelected,
						lowIcons,
						lowGraphics,
						untitled,
						hoverFindings,
					},
					`${p.id}: states findings`,
				).toEqual({
					backward: [],
					lowSelected: [],
					lowIcons: [],
					lowGraphics: [],
					untitled: false,
					hoverFindings: [],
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
