/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The bottom-left app chrome, in a browser (ADR-114).
 *
 * gate-107 reads the manifest and can prove the entries are DECLARED. It
 * cannot prove they RENDER, and this programme has already produced three
 * defects of exactly that shape: an icon name that is not registered renders
 * NO glyph (not a fallback, not a console error), an entry whose `route` names
 * a page the app does not host renders a row that goes nowhere, and
 * `nav.includePersonalSettings: false` silently removed the entry that reaches
 * the user's notification preferences.
 *
 * Every card here points at a page that ALREADY EXISTED and had no menu entry
 * at all. That is what this spec is really for: the cards are the first entry
 * point those seven routes have ever had, so a card pointing at a route that
 * does not resolve would leave them exactly as unreachable as before, while
 * looking fixed.
 *
 * ⚠️ SCOPE EVERY SELECTOR TO `[data-testid="cn-nav"]`. An unscoped selector
 * also matches Nextcloud's own user menu, which is attached-but-hidden:
 * `waitFor({state:'attached'})` passes on it and the click never becomes
 * actionable, so the spec fails with "Target page has been closed" — a timeout
 * wearing a crash's clothes.
 *
 * ⚠️ SETTINGS ENTRIES ARE ATTACHED, NOT VISIBLE, inside a collapsed foldout.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const APP_BASE = '/apps/learniq'

/**
 * Escape a literal string for use inside a RegExp.
 *
 * Replacing only `/` (as a first draft did) leaves every other metacharacter
 * — and the backslash itself — live, which CodeQL flags as
 * js/incomplete-sanitization. These paths are constants today; the point is
 * that the helper stays correct when one of them is not.
 *
 * @param literal The string to match literally.
 * @return The escaped pattern source.
 */
function escapeRegExp(literal: string): string {
	return literal.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')
}

/**
 * Dismiss the first-run setup wizard if it is open.
 *
 * ⚠️ On a FRESH instance CnSetupWizard opens over the app and its modal
 * intercepts pointer events, so every nav click resolves its locator and then
 * times out after 30s — a failure that reads like the navigation is broken.
 * Tests that navigate by URL pass, which is what makes this so easy to miss:
 * only the click-through tests fail, and only on a clean install.
 *
 * @param page The page.
 */
async function dismissSetupWizard(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) === 0) {
		return
	}
	await modal.first().getByRole('button', { name: 'Close' }).click()
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

test.describe('app chrome (ADR-114)', () => {
	test.beforeEach(async ({ page }) => {
		await page.goto(`${APP_BASE}/`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
			timeout: 30_000,
		})
		await dismissSetupWizard(page)
	})

	test('the footer reads Documentation, AI processing disclosure, Marketplace, Features & roadmap, each with a glyph', async ({
		page,
	}) => {
		// Decision 280 names the store Marketplace in the UI (learniq#2023), and
		// ADR-114 Decision 1 keeps Features & roadmap in the footer beside
		// Documentation in every app (coordinator DECIDED 17 Dec 2026, over the
		// learniq boards' foldout placement).
		const footer = page.locator(
			'[data-testid="cn-nav"] .cn-app-nav__footer-list',
		)
		await expect(footer).toBeAttached({ timeout: 15_000 })

		const rows = footer.locator('li')
		const texts = (await rows.allInnerTexts())
			.map((t) => t.trim())
			.filter(Boolean)

		expect(texts).toEqual([
			expect.stringMatching(/^Documentation/),
			expect.stringMatching(/^AI processing disclosure/),
			expect.stringMatching(/^Marketplace/),
			expect.stringMatching(/^Features & roadmap/),
		])

		for (const row of await rows.all()) {
			await expect(
				row.locator('svg, .material-design-icon').first(),
			).toBeAttached()
		}

		await expect(
			footer.locator('[data-testid="cn-nav-entry-FeaturesRoadmapMenu"]'),
			'Features & roadmap sits in the footer',
		).toHaveCount(1)
	})

	test('Reports lists the readings of the workspace segment', async ({ page }) => {
		const nav = page.locator('[data-testid="cn-nav"]')
		// Reports sits in the Advanced foldout, so open it first.
		await nav.locator('[data-testid="cn-nav-settings"]').click()
		await nav
			.locator('[data-testid="cn-nav-entry-ReportsMenu"] a')
			.first()
			.click()
		await expect(page).toHaveURL(/\/apps\/learniq\/reports(\?|$)/, {
			timeout: 15_000,
		})
		const main = page.locator('main')

		for (const label of [
			'Engagement flags',
			'Group trends',
			'Skills gaps',
			'Item statistics',
			'Course quality',
		]) {
			await expect(
				main.getByText(label, { exact: false }).first(),
			).toBeVisible({ timeout: 15_000 })
		}

		// Study progress risk (binding study advice) and Workplace visits (BPV)
		// are segment readings: src/manifest.json shows them only for a he or
		// mbo workspace, never when corporate was chosen. Read the segment the
		// instance runs and assert each card follows it.
		const initial = async (key: string): Promise<string> =>
			await page.evaluate((k) => {
				const el = document.getElementById(
					`initial-state-learniq-${k}`,
				) as HTMLInputElement | null
				return el === null ? '' : String(JSON.parse(atob(el.value)) ?? '')
			}, key)
		const segment = await initial('segment')
		const chosen = await initial('chosenSegment')
		const shows = (allowed: string[]) =>
			allowed.includes(segment) && chosen !== 'corporate'
		for (const [label, allowed] of [
			['Study progress risk', ['he', 'corporate']],
			['Workplace visits', ['mbo', 'corporate']],
		] as Array<[string, string[]]>) {
			if (shows(allowed)) {
				await expect(main.getByText(label).first()).toBeVisible()
			} else {
				await expect(main.getByText(label)).toHaveCount(0)
			}
		}
	})

	test('every carded route resolves, because the card is its only entry point', async ({
		page,
	}) => {
		// Seven real navigations in one test, each mounting a report over the
		// register. The default budget does not cover that.
		test.slow()

		// All seven had NO menu entry — reachable only by someone who already
		// knew the URL. A card pointing at a route that does not resolve would
		// leave them as unreachable as before, while looking fixed.
		for (const path of [
			'/study-progress/risk-dashboard',
			'/progress/engagement-flags',
			'/progress/group-trend-heatmap',
			'/competencies/skills-gap',
			'/assessments/item-statistics',
			'/course-evaluation/quality-report',
			'/bpv/visit-reports',
		]) {
			// 🔴 `domcontentloaded`, NOT the default `load`. Nextcloud's
			// notification poll keeps the network busy, so waiting for the load
			// event waits for something that does not settle: this timed out on
			// the FOURTH route with `page.goto: Test timeout of 40000ms
			// exceeded — navigating to …/competencies/skills-gap, waiting until
			// "load"`, which reads as a broken route rather than a wait that
			// cannot finish. The SPA mounts after DOM ready, and the two
			// assertions below are what prove the mount.
			await page.goto(`${APP_BASE}${path}`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(page).toHaveURL(
				new RegExp(`${escapeRegExp(path)}(\\?|$)`),
				{ timeout: 15_000 },
			)
			await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
				timeout: 15_000,
			})
		}
	})

	test('the export and the thresholds are deliberately not carded', async ({
		page,
	}) => {
		// Two neighbouring orphans stay orphans, because a gate finding is a
		// question rather than an instruction. AuditPackExport BUILDS an export
		// and EngagementRiskThresholds CONFIGURES the thresholds that produce
		// the flags — both are things you DO, and ADR-097 keeps work out of a
		// page of readings. If a later sweep cards them, this fails.
		await page.goto(`${APP_BASE}/reports`)
		const main = page.locator('main, .app-content').first()
		await expect(main).toBeVisible({ timeout: 30_000 })

		// LIVENESS CONTROL: the seven carded reports ARE here, so the two
		// absences below are decisions rather than a page that never rendered.
		await expect(main.locator('a[href*="/apps/learniq/"]')).not.toHaveCount(0)

		// 🔴 ASSERT THE LINK, NOT THE WORD. This used to search the page for the
		// text "threshold" and found it in a neighbouring card's description —
		// "The flags the engagement thresholds have raised, and against whom" —
		// which is correct prose about a DIFFERENT report. A substring cannot
		// tell "the thresholds page is carded" from "a card mentions them"; the
		// card's own target can.
		await expect(
			main.locator('a[href*="/progress/engagement-thresholds"]'),
			'EngagementRiskThresholds is carded — it configures, so it belongs in the menu',
		).toHaveCount(0)
		await expect(
			main.locator('a[href*="/compliance/export"]'),
			'AuditPackExport is carded — it builds an export, so it belongs in the menu',
		).toHaveCount(0)
	})

	test('Marketplace opens the hosted store surface, which this app writes no backend for', async ({
		page,
	}) => {
		const footer = page.locator(
			'[data-testid="cn-nav"] .cn-app-nav__footer-list',
		)
		await footer
			.getByRole('link', { name: /^Marketplace$/ })
			.first()
			.click()

		await expect(page).toHaveURL(/\/apps\/learniq\/store(\?|$)/, {
			timeout: 15_000,
		})

		// The page is declarative: openregister hosts the store plane, so this
		// app ships NO store controller (ADR-080, ADR-114 Decision 4). With no
		// registry configured it renders the app's own items and makes NO
		// network call, so this must pass on a plain instance.
		await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible()
	})

	test('the settings foldout carries Personal settings, Admin settings and Flows', async ({
		page,
	}) => {
		const nav = page.locator('[data-testid="cn-nav"]')

		await expect(nav.locator('[data-testid="cn-nav-settings"]')).toBeAttached({
			timeout: 15_000,
		})
		// The foldout builds its entries the first time it opens.
		await nav.locator('[data-testid="cn-nav-settings"]').click()
		await expect(
			nav.locator('[data-testid="cn-nav-personal-settings"]'),
		).toBeAttached()
		await expect(
			nav.locator('[data-testid="cn-nav-entry-FlowsMenu"]'),
		).toBeAttached()

		const admin = nav.locator('[data-testid="cn-nav-admin-settings"]')
		await expect(admin).toBeAttached()
		await expect(admin.locator('a').first()).toHaveAttribute(
			'href',
			/\/settings\/admin\/learniq$/,
		)
	})
})
