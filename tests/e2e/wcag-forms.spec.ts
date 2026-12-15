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
 * The scripted forms part of learniq's WCAG 2.1 manual pass: what a script
 * can decide about a page's create dialog before a person judges the words.
 *
 * Per page (every manifest page without a route parameter that shows an
 * "Add ..." or "New ..." button in its content), signed in as admin, the
 * create dialog is opened and left empty:
 *
 * - 3.3.2 Labels or instructions: every field has an accessible name, and a
 *   field the dialog marks "(optional)" in its label is not required while
 *   every other field is (so the label tells which fields must be filled);
 *   checkboxes, switches and radios have no empty state and are left out,
 *   as are read-only fields and selects that hold a value without a clear
 *   button.
 * - 3.3.1 Error identification: with the required fields empty the dialog
 *   either refuses in text that names each empty required text field (the
 *   "Fill in: ..." line next to a disabled Create), or, when Create can be
 *   pressed, marks the empty required fields aria-invalid after pressing it.
 *   A select or combobox is not read (its value is not in its input); a disabled Create
 *   without any refusal text is a finding.
 * - 4.1.3 Status messages: that text sits in a live region (aria-live,
 *   role status or alert), so a screen reader hears it without focus moving.
 *
 * The dialog is closed without creating anything.
 *
 *   WCAG_AUDIT=1 PLAYWRIGHT_BASE_URL=... \
 *     npx playwright test tests/e2e/wcag-forms.spec.ts
 *
 * One JSON record per page lands in WCAG_AUDIT_DIR (default
 * test-results/wcag-forms).
 *
 * @e2e openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md#1-audit
 */

const APP_BASE = '/index.php/apps/learniq'
const OUT_DIR =
	process.env.WCAG_AUDIT_DIR
	?? path.resolve(__dirname, '..', '..', 'test-results', 'wcag-forms')

const pages = (effectiveManifest as any).pages.filter(
	(p: any) => typeof p.route === 'string' && !p.route.includes(':'),
)

/**
 * Describe the open dialog's fields and its refusal text.
 *
 * @param page The page.
 * @return The fields and the refusal, or null without a dialog.
 */
async function readDialog(page: Page) {
	return page.evaluate(() => {
		const dialogs = Array.from(
			document.querySelectorAll('[role="dialog"]'),
		).filter(
			(d) =>
				(d as HTMLElement).offsetParent !== null
				|| getComputedStyle(d).position === 'fixed',
		)
		const dialog = dialogs[dialogs.length - 1] as HTMLElement | undefined
		if (!dialog) {
			return null
		}
		const fields = Array.from(dialog.querySelectorAll('input, textarea, select'))
			.filter((f) => {
				const i = f as HTMLInputElement
				return (
					i.type !== 'hidden'
					&& i.getAttribute('aria-hidden') !== 'true'
					&& !i.closest('[aria-hidden="true"]')
					&& i.getBoundingClientRect().width > 1
				)
			})
			.map((f) => {
				const i = f as HTMLInputElement
				const byFor = i.id
					? dialog.querySelector(`label[for="${CSS.escape(i.id)}"]`)
					: null
				const labelledby = (i.getAttribute('aria-labelledby') ?? '')
					.split(/\s+/)
					.filter(Boolean)
					.map((id) => document.getElementById(id)?.textContent ?? '')
					.join(' ')
				const label =
					(i.getAttribute('aria-label') ?? labelledby ?? '').trim()
					|| (byFor?.textContent ?? '').trim()
					|| (i.closest('label')?.textContent ?? '').trim()
					|| (i.getAttribute('placeholder') ?? '').trim()
				return {
					name: i.name || i.id,
					label: label.replace(/\s+/g, ' '),
					required:
						i.required || i.getAttribute('aria-required') === 'true',
					invalid: i.getAttribute('aria-invalid') === 'true',
					optionalInLabel: /\(optional\)/i.test(label),
					// A checkbox, switch or radio has no empty state: unticked is an
					// answer, so the "(optional)" convention does not apply to it.
					choice: i.type === 'checkbox' || i.type === 'radio',
					// A read-only field is shown, not asked; a select that holds a
					// value and offers no clear button can never be empty. Neither
					// is "optional" or "required" to the person filling the form.
					fixed:
						i.readOnly
						|| (i.getAttribute('role') === 'combobox'
							&& !!i
								.closest('.v-select')
								?.querySelector('.vs__selected')
							&& !Array.from(
								i
									.closest('.v-select')
									?.querySelectorAll('.vs__clear') ?? [],
							).some((c) => getComputedStyle(c).display !== 'none')),
					// Empty as the user sees it: a text field without a value. A
					// select's search input is always empty, whatever is picked, so
					// a select is never read as empty here.
					type:
						i.getAttribute('role') === 'combobox'
							? 'combobox'
							: i.type || i.tagName.toLowerCase(),
					empty:
						!i.classList.contains('vs__search')
						&& i.getAttribute('role') !== 'combobox'
						&& i.type !== 'checkbox'
						&& i.type !== 'radio'
						&& (i.tagName === 'TEXTAREA' || i.tagName === 'INPUT')
						&& i.value === '',
				}
			})
		// The refusal: a "Fill in: ..." line, wherever the dialog draws it.
		const refusalEl = Array.from(dialog.querySelectorAll('*')).find(
			(e) =>
				e.children.length === 0
				&& /^Fill in:/i.test((e.textContent ?? '').trim()),
		) as HTMLElement | undefined
		const live = refusalEl
			? !!refusalEl.closest(
					'[aria-live]:not([aria-live="off"]), [role="status"], [role="alert"]',
				)
			: false
		const buttons = Array.from(
			dialog.querySelectorAll('button'),
		) as HTMLButtonElement[]
		const submit = buttons
			.reverse()
			.find((b) => /^\s*(\+\s*)?(Create|Save|Add)\b/i.test(b.innerText))
		return {
			title: (dialog.querySelector('h1, h2, h3')?.textContent ?? '').trim(),
			fields,
			refusal: refusalEl
				? refusalEl.textContent!.trim().replace(/\s+/g, ' ')
				: null,
			refusalLive: live,
			submitDisabled: submit
				? submit.disabled || submit.getAttribute('aria-disabled') === 'true'
				: null,
		}
	})
}

test.describe(`learniq WCAG 2.1 forms pass (${pages.length} pages)`, () => {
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
				const add = page
					.locator('#app-content-vue button, main.app-content button')
					.filter({ hasText: /^\s*(Add|New) \S/ })
					.first()
				if ((await add.count()) === 0 || !(await add.isVisible())) {
					record.status = 'no create dialog'
					return
				}
				record.button = (await add.innerText()).trim()
				await add.click()
				await page
					.locator('[role="dialog"]')
					.last()
					.waitFor({ state: 'visible', timeout: 10_000 })
					.catch(() => undefined)
				await page.waitForTimeout(500)
				let dialog = await readDialog(page)
				if (dialog === null || dialog.fields.length === 0) {
					record.status = 'no form in dialog'
					await page.keyboard.press('Escape')
					return
				}
				// Create can be pressed with the required fields empty: press it
				// and read the fields again for aria-invalid.
				if (
					dialog.submitDisabled === false
					&& dialog.fields.some((f) => f.required)
				) {
					await page
						.locator('[role="dialog"]')
						.last()
						.locator('button')
						.filter({ hasText: /^\s*(\+\s*)?(Create|Save|Add)\b/ })
						.last()
						.click()
					await page.waitForTimeout(800)
					dialog = (await readDialog(page)) ?? dialog
					record.pressedSubmit = true
				}
				const required = dialog.fields.filter((f) => f.required)
				const unnamed = dialog.fields
					.filter((f) => f.label === '')
					.map((f) => f.name)
				const optionalButRequired = dialog.fields
					.filter((f) => f.optionalInLabel && f.required)
					.map((f) => f.label)
				const unmarkedNotRequired = dialog.fields.some(
					(f) => f.optionalInLabel,
				)
					? dialog.fields
							.filter(
								(f) =>
									!f.choice
									&& !f.fixed
									&& !f.optionalInLabel
									&& !f.required,
							)
							.map((f) => f.label)
					: []
				// A required field is identified when the refusal names it (the
				// label's first words) or, after Create was pressed, it is
				// aria-invalid.
				const short = (label: string) =>
					label
						.replace(/\(optional\)/i, '')
						.trim()
						.split(' ')
						.slice(0, 2)
						.join(' ')
						.toLowerCase()
				const unidentified = required
					.filter(
						(f) =>
							f.empty
							&& !f.invalid
							&& !(dialog!.refusal ?? '')
								.toLowerCase()
								.includes(short(f.label)),
					)
					.map((f) => f.label)
				const refusalNotLive = dialog.refusal !== null && !dialog.refusalLive
				const silentRefusal =
					dialog.submitDisabled === true && dialog.refusal === null
				record.status = 'scanned'
				record.dialog = dialog
				record.findings = {
					unnamed,
					optionalButRequired,
					unmarkedNotRequired,
					unidentified,
					refusalNotLive,
					silentRefusal,
				}
				await page.keyboard.press('Escape')
				expect(
					{
						unnamed,
						optionalButRequired,
						unmarkedNotRequired,
						unidentified,
						refusalNotLive,
						silentRefusal,
					},
					`${p.id}: form findings`,
				).toEqual({
					unnamed: [],
					optionalButRequired: [],
					unmarkedNotRequired: [],
					unidentified: [],
					refusalNotLive: false,
					silentRefusal: false,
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
