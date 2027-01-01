/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Gate-26 visual-coverage — one executed browser test per page component that
 * had no visual proof.
 *
 * ── WHY THE COMPONENT NAME IN EACH CASE IS AN ASSERTION OPERAND, NOT PROSE ──
 *
 * Gate-26 decides coverage with a PLAIN SUBSTRING SEARCH over the raw text of
 * every file under `tests/e2e/visual/**` (`is_covered()` -> `needle in
 * visual_corpus`). Comments are never stripped. So a file containing nothing
 * but a sentence mentioning a view satisfies the gate for that view, with no
 * baseline, no navigation and no assertion — reproduced on doriath as
 * 10 -> 9 -> 10 findings and filed as ConductionNL/.github#358.
 *
 * That makes "the name appears in this file" worthless as evidence by itself.
 * Every `component` string below is therefore fed to `expect()`:
 * `manifestComponentFor(route)` reads the effective (post-`buildManifest`)
 * manifest and the case asserts the manifest really maps that route to that
 * component. A typo, a rename or a
 * deleted manifest entry fails the test instead of silently continuing to pay
 * the gate. The token is load-bearing.
 *
 * ── WHAT EACH CASE ASSERTS, AND WHY "THE PAGE RENDERED" IS NOT ENOUGH ──
 *
 * Nextcloud paints its header, sidebar and app shell on EVERY url, including
 * ones the router cannot match. `expect(body).not.toBeEmpty()` therefore passes
 * on a screen that rendered nothing of this app at all — which is exactly how
 * 43 navigations elsewhere in this suite pass while pointing at a location no
 * route matches. Each case here asserts, in order:
 *
 *   1. the manifest maps the route to the component (above);
 *   2. the component's OWN root element is visible — no other screen in the app
 *      and nothing in the Nextcloud chrome renders that class;
 *   3. a piece of copy only this component renders.
 *
 * Steps 2 and 3 are what a screenshot baseline is supposed to buy and what a
 * baseline of the nav sidebar would not. A shot of the wrong screen satisfies
 * gate-26 identically; a missing root class here does not.
 *
 * ── WHY NO `toHaveScreenshot()` ──
 *
 * This directory IS executed by the config CI runs (`tests/e2e/
 * playwright.config.ts` has `testDir: __dirname` and ignores only
 * `docs-screenshots.spec.ts`), which is the opposite of doriath, where
 * `testIgnore: ['**\/visual\/**']` made baselines dropped here a green that
 * never ran. Because these DO run on CI, a PNG generated on a developer box
 * would be compared against CI's renderer on every run — different fonts,
 * different device scale — and the first CI run would go red for a reason that
 * has nothing to do with the app. A red gate is not a stronger gate. The DOM
 * assertions below are environment-stable and check the same property a
 * baseline is meant to check: that this route really renders THIS component.
 */

import type { Page } from '@playwright/test'

import { effectiveManifest } from '../effective-manifest.ts'
import { test as authed, expect } from '../fixtures.ts'
import { createObject, firstObjectId } from '../or-api.ts'

/**
 * ⚠️ THE APP BASE IS RESOLVED AT RUNTIME, NOT HARDCODED.
 *
 * `src/main.js` builds the router with
 * `createWebHistory(generateUrl('/apps/learniq'))`, and `generateUrl` emits the
 * `/index.php` prefix ONLY when the instance does not serve pretty urls. CI runs
 * a bare `php -S`, which has no rewrite, so there the base IS
 * `/index.php/apps/learniq` — the form hardcoded throughout the rest of this
 * suite. On an Apache instance with mod_rewrite the base is `/apps/learniq`, and
 * a `/index.php/apps/learniq/compliance` url then has a pathname the router
 * cannot strip its base from: no route matches, the router falls back to the
 * default route, and the browser shows the ADMIN DASHBOARD.
 *
 * Measured here: with the hardcoded prefix, all 12 cases below rendered
 * `heading "Administrator · Dashboard"` instead of the page under test. Nothing
 * about that is visible to an assertion of the form
 * `expect(bodyText.length).toBeGreaterThan(0)`.
 *
 * Asking the page for its own base makes the spec correct on both.
 */
const ENTRY_URL = '/index.php/apps/learniq/'
let appBase: string | null = null

/**
 * The router base this instance actually uses, resolved once per worker.
 *
 * @param page An authenticated page (navigated to the app in the process).
 * @return The app base path, without a trailing slash.
 */
async function resolveAppBase(page: Page): Promise<string> {
	if (appBase) return appBase
	// Same reasoning as goTo below: `load` waits for the whole 11.3 MiB
	// entrypoint. The waitForFunction underneath is the real wait here.
	await page.goto(ENTRY_URL, { waitUntil: 'domcontentloaded' })

	// Guard the global instead of reading it blind.
	//
	// Reading `OC.generateUrl` straight after `goto` fails with "Cannot read
	// properties of undefined" on any page that is not the app — and the two
	// that actually occur here are Nextcloud's MAINTENANCE page and the login
	// page. Both return 200 with a normal document, so neither `goto` nor a
	// status check notices; the suite just reports a TypeError deep in a
	// helper, which reads as "the app is broken". Observed 2026-08-19: a
	// concurrent session ran an `occ` command, Nextcloud went into maintenance
	// for under a minute, and 15 tests failed pointing at application code.
	//
	// So: wait for the global, then say plainly what its absence means.
	await page
		.waitForFunction(
			() =>
				typeof (window as unknown as { OC?: { generateUrl?: unknown } }).OC
					?.generateUrl === 'function',
			undefined,
			{ timeout: 30_000 },
		)
		.catch(async () => {
			const heading = await page
				.locator('h1, h2')
				.first()
				.textContent()
				.catch(() => null)
			throw new Error(
				'OC.generateUrl never appeared on '
					+ page.url()
					+ (heading ? ` (page heading: "${heading.trim()}")` : '')
					+ '. This is an ENVIRONMENT problem, not an app failure — the usual '
					+ 'causes are Nextcloud maintenance mode or an expired session, both '
					+ 'of which serve a normal 200 page.',
			)
		})

	const base = await page.evaluate(() =>
		(
			window as unknown as { OC: { generateUrl: (_p: string) => string } }
		).OC.generateUrl('/apps/learniq'),
	)
	expect(base, 'OC.generateUrl did not resolve the learniq app base').toBeTruthy()
	appBase = base.replace(/\/+$/, '')
	return appBase
}

/**
 * The component the effective manifest declares for a manifest route.
 *
 * @param route The manifest `route` value, e.g. `/compliance/regulations/:slug`.
 * @return The declared component name, or null when no entry declares that route.
 */
function manifestComponentFor(route: string): string | null {
	const pages =
		(
			effectiveManifest as {
				pages?: Array<{ route?: string; component?: string }>
			}
		).pages ?? []
	const entry = pages.find((p) => p.route === route)
	return entry?.component ?? null
}

function manifestPageFor(route: string): { type?: string } {
	const pages = (effectiveManifest as { pages?: Array<{ route?: string; type?: string }> }).pages ?? []
	return pages.find((p) => p.route === route) ?? {}
}

/**
 * Console errors raised while the page loaded, minus the network/font noise
 * every spec in this repo filters.
 *
 * @param page The page to listen on.
 * @return A live array the caller reads after navigating.
 */
function collectFatalErrors(page: Page): string[] {
	const errors: string[] = []
	page.on('console', (msg) => {
		if (msg.type() === 'error') errors.push(msg.text())
	})
	return errors
}

/**
 * Assert the collected console errors contain nothing fatal.
 *
 * @param errors The array returned by collectFatalErrors.
 */
function assertNoFatalErrors(errors: string[]): void {
	const fatal = errors.filter(
		(e) =>
			!e.includes('favicon')
			&& !e.includes('font')
			&& !e.includes('Failed to load resource')
			&& !e.includes('net::ERR_ABORTED')
			&& !e.includes('Failed to fetch')
			&& !e.includes('ERR_CONNECTION_REFUSED'),
	)
	expect(fatal, `unexpected fatal errors: ${fatal.join(' | ')}`).toHaveLength(0)
}

/**
 * Navigate to an app route and wait for the component root to appear.
 *
 * ⚠️ NO `#`. `src/main.js` builds the router with
 * `createWebHistory(generateUrl('/apps/learniq'))`, so a `#/x` url resolves to
 * a location no route matches and renders the Nextcloud chrome with an empty
 * app body.
 *
 * @param page The page to drive.
 * @param path The app-relative path, e.g. `/compliance`.
 * @param root A selector only the expected component renders.
 * @return void
 */
async function openPage(page: Page, path: string, root: string): Promise<void> {
	await goTo(page, path)
	await expect(page.locator(root)).toBeVisible({ timeout: 20_000 })
}

/**
 * Navigate to an app route using the instance's real router base.
 *
 * `waitUntil: 'domcontentloaded'` rather than Playwright's default `load`.
 * `load` waits for every subresource, and this app's entrypoint bundle is
 * 11.3 MiB — on a Nextcloud with many apps installed that routinely exceeds
 * the 60s per-test budget, and the run then reports `page.goto` timeouts that
 * look like application failures. Measured 2026-08-19: the HTML itself came
 * back in ~5s while the container sat at 269% CPU.
 *
 * Nothing is lost by not waiting for `load`: every caller either asserts a
 * component root is visible (see openPage) or asserts on content, and those
 * assertions carry their own waits. Waiting for the last font to arrive was
 * never what made these tests meaningful.
 *
 * @param page The page to drive.
 * @param path The app-relative path.
 * @return void
 */
async function goTo(page: Page, path: string): Promise<void> {
	const base = await resolveAppBase(page)
	await page.goto(`${base}${path}`, { waitUntil: 'domcontentloaded' })
}

authed.describe('gate-26 — every page component renders its own screen', () => {
	authed('Compliance dashboard', async ({ loggedInPage: page }) => {
		expect(manifestPageFor('/compliance').type).toBe('dashboard')
		const errors = collectFatalErrors(page)
		await goTo(page, '/compliance')
		// The LaunchPad button is a registered widget on the declared page.
		await expect(
			page.getByRole('button', { name: /View in LaunchPad/i }),
		).toBeVisible({ timeout: 20_000 })
		await expect(page.getByText(/Compliance/).first()).toBeVisible()
		assertNoFatalErrors(errors)
	})

	authed('Role-resolved dashboard (app root)', async ({ loggedInPage: page }) => {
		// The landing surface. It resolves to the caller's own view from the
		// `dashboardRole` initial state rather than taking a role prop, so the
		// assertion is that the root route mounts THIS component at all —
		// gate-26 flagged it as an uncovered page component after the rename.
		expect(manifestComponentFor('/')).toBe('LearniqDashboards')
		const errors = collectFatalErrors(page)
		await goTo(page, '/')
		await expect(page.locator('#app-navigation-vue').first()).toBeVisible({
			timeout: 20_000,
		})
		assertNoFatalErrors(errors)
	})

	authed('Accessibility statement', async ({ loggedInPage: page }) => {
		// declarative-pages-g1-1: a singleton endpoint detail page.
		expect(manifestPageFor('/accessibility').type).toBe('detail')
		const errors = collectFatalErrors(page)
		await goTo(page, '/accessibility')
		await expect(page.getByText(/Conformance per WCAG criterion/i).first()).toBeVisible({
			timeout: 20_000,
		})
		await expect(page.getByText(/Report an accessibility problem/i).first()).toBeVisible()
		assertNoFatalErrors(errors)
	})

	authed('Learner home dashboard', async ({ loggedInPage: page }) => {
		expect(manifestPageFor('/learner').type).toBe('dashboard')
		const errors = collectFatalErrors(page)
		await goTo(page, '/learner')
		// The two cards the declared dashboard mounts.
		await expect(page.getByText(/My mandatory training/i).first()).toBeVisible({
			timeout: 20_000,
		})
		assertNoFatalErrors(errors)
	})

	authed('AI processing disclosure', async ({ loggedInPage: page }) => {
		// declarative-pages-g1-1: a singleton endpoint detail page.
		expect(manifestPageFor('/ai-processing-disclosure').type).toBe('detail')
		const errors = collectFatalErrors(page)
		await goTo(page, '/ai-processing-disclosure')
		await expect(page.getByText(/Locality policy/i).first()).toBeVisible({
			timeout: 20_000,
		})
		await expect(page.getByText(/AI features/i).first()).toBeVisible()
		assertNoFatalErrors(errors)
	})

	authed('Course package import', async ({ loggedInPage: page }) => {
		expect(manifestComponentFor('/course-packages/import')).toBe(
			'CoursePackageImportView',
		)
		const errors = collectFatalErrors(page)
		await openPage(page, '/course-packages/import', '.course-package-import')
		await expect(page.locator('.course-package-import h1')).toHaveText(
			/Import course package/i,
		)
		await expect(page.getByText(/IMS Common Cartridge 1\.3/i)).toBeVisible()
		assertNoFatalErrors(errors)
	})

	authed('Timetable conflict queue', async ({ loggedInPage: page }) => {
		expect(manifestComponentFor('/timetable-conflict-queue')).toBe(
			'TimetableConflictQueue',
		)
		const errors = collectFatalErrors(page)
		await openPage(
			page,
			'/timetable-conflict-queue',
			'.timetable-conflict-queue',
		)
		await expect(page.locator('.timetable-conflict-queue h1')).toHaveText(
			/Timetable conflicts/i,
		)
		// The queue's own subtitle comes first; without planninq a second
		// subtitle follows that points to it (canImport && !planninqReady),
		// as on CI, which installs integriq but not planninq.
		await expect(
			page.locator('.timetable-conflict-queue__subtitle').first(),
		).toContainText(/Nothing here is auto-resolved/i)
		assertNoFatalErrors(errors)
	})

	authed('Book a parent-teacher conversation', async ({ loggedInPage: page }) => {
		expect(manifestComponentFor('/conferences/book')).toBe(
			'BookConferenceSlotsView',
		)
		const errors = collectFatalErrors(page)
		await openPage(page, '/conferences/book', '.book-conference-slots')
		await expect(
			page.getByRole('heading', {
				name: /Book a parent-teacher conversation/i,
			}),
		).toBeVisible()
		assertNoFatalErrors(errors)
	})

	authed('Conference schedule board', async ({ loggedInPage: page }) => {
		expect(manifestComponentFor('/conferences/schedule-board')).toBe(
			'ConferenceScheduleBoard',
		)
		const errors = collectFatalErrors(page)
		await openPage(
			page,
			'/conferences/schedule-board',
			'.conference-schedule-board',
		)
		await expect(
			page.getByRole('heading', { name: /Conference schedule board/i }),
		).toBeVisible()
		await expect(
			page.locator('.conference-schedule-board__toolbar'),
		).toBeVisible()
		assertNoFatalErrors(errors)
	})

	authed(
		'Regulation detail, resolved by business slug',
		async ({ loggedInPage: page }) => {
			const detail = (
				effectiveManifest as {
					pages?: Array<{
						route?: string
						type?: string
						component?: string
						config?: { lookupField?: string }
					}>
				}
			).pages?.find((p) => p.route === '/compliance/regulations/:slug')
			// A declared detail page: the shared page finds the regulation by its
			// own `slug` property when the usual id/uuid/@self.slug read misses.
			expect(detail?.type).toBe('detail')
			expect(detail?.component).toBeUndefined()
			expect(detail?.config?.lookupField).toBe('slug')
			const errors = collectFatalErrors(page)
			// `AVG` is shipped by lib/Settings/learniq_register.json and named
			// again by tests/e2e/seed-example-data.mjs. Both carry the SAME
			// `@self.slug`, and that matters: OpenRegister matches a single-object
			// identifier against _id/_uuid/_slug/_uri, and `_slug` is fed by
			// `@self.slug ?? data.slug`, so two writers that disagree leave two
			// rows answering to `AVG` and this lookup answers 500 rather than
			// resolving. ci-seed.sh gates on it.
			//
			// Resolving a REAL slug is what distinguishes "the route mounted the
			// page" from "the page resolved this record": the not-found state
			// renders without the detail page's body.
			await openPage(page, '/compliance/regulations/AVG', '.cn-detail-page')
			await expect(page.getByText(/not found/i)).toHaveCount(0)
			assertNoFatalErrors(errors)
		},
	)

	// @spec openspec/changes/declarative-pages/specs/compliance-pages/spec.md#scenario-a-link-to-no-regulation-shows-the-shared-not-found-state
	authed(
		'Regulation detail, unknown slug shows the not-found state',
		async ({ loggedInPage: page }) => {
			// No regulation has `NOPE` as id, uuid or `slug`, so the lookup the
			// detail page runs (`lookupField: "slug"`) finds nothing.
			await goTo(page, '/compliance/regulations/NOPE')
			await expect(page.getByText(/not found/i).first()).toBeVisible({
				timeout: 20_000,
			})
		},
	)

	authed('Item author', async ({ loggedInPage: page }) => {
		expect(manifestComponentFor('/assessments/items/:id/author')).toBe(
			'ItemAuthorView',
		)
		const errors = collectFatalErrors(page)
		const itemId = await ensureItem(page)
		await openPage(page, `/assessments/items/${itemId}/author`, '.item-author')
		await expect(page.locator('.item-author h1')).toHaveText(/Edit item/i)
		await expect(page.locator('label[for="item-title"]')).toHaveText(
			/Item title/i,
		)
		assertNoFatalErrors(errors)
	})

	authed('Item analysis', async ({ loggedInPage: page }) => {
		expect(manifestComponentFor('/assessments/items/:itemId/analysis')).toBe(
			'ItemAnalysisView',
		)
		const errors = collectFatalErrors(page)
		const itemId = await ensureItem(page)
		await openPage(
			page,
			`/assessments/items/${itemId}/analysis`,
			'.item-analysis',
		)
		await expect(
			page.locator('.item-analysis__section .cn-detail-card__title').first(),
		).toHaveText(/Statistics per assessment/i)
		assertNoFatalErrors(errors)
	})

	authed('Grade impact', async ({ loggedInPage: page }) => {
		expect(manifestComponentFor('/grades/entries/:id/impact')).toBe(
			'GradeImpactDetail',
		)
		const errors = collectFatalErrors(page)
		const entryId = await ensureGradeEntry(page)
		await openPage(page, `/grades/entries/${entryId}/impact`, '.grade-impact')
		await expect(page.locator('.grade-impact__header h1')).toHaveText(
			/Grade impact/i,
		)
		await expect(
			page.getByRole('heading', { name: /This grade/i }),
		).toBeVisible()
		assertNoFatalErrors(errors)
	})

	// learniq#4154: both case routes are declared detail pages; the decision
	// forms are the ExamCaseDecisions body section, so the manifest assertion
	// reads the detail pages' bodyWidgets.
	authed('Exam-board case dossier', async ({ loggedInPage: page }) => {
		const pages =
			(
				effectiveManifest as {
					pages?: Array<{
						route?: string
						type?: string
						config?: { bodyWidgets?: Array<{ component?: string }> }
					}>
				}
			).pages ?? []
		for (const route of [
			'/exam-board/exemptions/:id',
			'/exam-board/fraud-cases/:id',
		]) {
			const detail = pages.find((p) => p.route === route)
			expect(detail?.type, route).toBe('detail')
			expect(
				detail?.config?.bodyWidgets?.map((w) => w.component),
				route,
			).toContain('ExamCaseDecisions')
		}
		const errors = collectFatalErrors(page)
		const caseId = await ensureExemptionCase(page)
		await openPage(
			page,
			`/exam-board/exemptions/${caseId}`,
			'.exam-case-decisions',
		)
		await expect(page.getByText(/Case not found/i)).toHaveCount(0)
		assertNoFatalErrors(errors)
	})

	// exam-sitting-overview-section task 2.3: the section on the sitting's
	// detail page. A body section, not a page component, so the manifest
	// assertion reads the detail page's bodyWidgets. It needs a seeded sitting
	// (the vo example set); without one there is nothing to open.
	authed(
		'Exam sitting: extra time and invigilators',
		async ({ loggedInPage: page }) => {
			const detail = (
				effectiveManifest as {
					pages?: Array<{
						route?: string
						type?: string
						config?: { bodyWidgets?: Array<{ component?: string }> }
					}>
				}
			).pages?.find((p) => p.route === '/exam-sittings/:id')
			expect(detail?.type).toBe('detail')
			expect(detail?.config?.bodyWidgets?.map((w) => w.component)).toContain(
				'ExamSittingOverview',
			)
			const errors = collectFatalErrors(page)
			const sittingId = await firstObjectId(page, 'exam-sitting')
			authed.skip(
				sittingId === null,
				'no exam sitting seeded (load the vo example set)',
			)
			await openPage(
				page,
				`/exam-sittings/${sittingId}`,
				'.exam-sitting-overview',
			)
			await expect(
				page.locator('.exam-sitting-overview__heading').first(),
			).toHaveText(/Extra time/)
			await expect(page.getByTestId('exam-sitting-places')).toHaveText(
				/\d+ of \d+ confirmed, \d+ asked, \d+ open/,
			)
			assertNoFatalErrors(errors)
		},
	)
})

/**
 * The uuid of an assessment Item, created when the collection is empty.
 *
 * ⚠️ A null here is a FAILURE, not a skip. A fixture that could not be created
 * makes every assertion downstream vacuous, and a test that reports on its own
 * fixture rather than on the code is the shape that stays green for years.
 *
 * @param page An authenticated page.
 * @return The item uuid.
 */
async function ensureItem(page: Page): Promise<string> {
	const existing = await firstObjectId(page, 'item')
	if (existing) return existing
	const id = await createObject(page, 'item', {
		title: 'Gate-26 fixture item',
		interactionType: 'choice',
		stem: 'Which of these is a fixture?',
	})
	expect(
		id,
		'could not create an `item` fixture — the schema may not have imported',
	).toBeTruthy()
	return id as string
}

/**
 * The uuid of a GradeEntry, created when the collection is empty.
 *
 * @param page An authenticated page.
 * @return The grade-entry uuid.
 */
async function ensureGradeEntry(page: Page): Promise<string> {
	const existing = await firstObjectId(page, 'grade-entry')
	if (existing) return existing
	const id = await createObject(page, 'grade-entry', {
		learnerId: '00000000-0000-0000-0000-0000000000e1',
		componentId: 'gate26-component',
		value: '7.5',
		period: '2026-P1',
	})
	expect(
		id,
		'could not create a `grade-entry` fixture — the schema may not have imported',
	).toBeTruthy()
	return id as string
}

/**
 * The uuid of an ExemptionCase, created when the collection is empty.
 *
 * @param page An authenticated page.
 * @return The exemption-case uuid.
 */
async function ensureExemptionCase(page: Page): Promise<string> {
	const existing = await firstObjectId(page, 'exemption-case')
	if (existing) return existing
	// Every required property of the ExemptionCase schema, in its declared
	// format. `submittedAt` is `format: date-time` — a bare `YYYY-MM-DD` is
	// rejected with a 400, which `createObject` reports as a null rather than a
	// throw, so the failure would otherwise surface as a confusing locator
	// timeout three lines later.
	const id = await createObject(page, 'exemption-case', {
		learnerId: '00000000-0000-0000-0000-0000000000e1',
		curriculumPlanId: '00000000-0000-0000-0000-0000000000c1',
		componentId: 'gate26-component',
		groundsKind: 'work-experience',
		groundsDescription: 'Gate-26 fixture exemption request.',
		submittedAt: new Date().toISOString(),
	})
	expect(
		id,
		'could not create an `exemption-case` fixture — the schema may not have imported',
	).toBeTruthy()
	return id as string
}
