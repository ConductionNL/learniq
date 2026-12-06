import type { Browser, Page } from '@playwright/test'

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
import AxeBuilder from '@axe-core/playwright'
import * as fs from 'fs'
import * as path from 'path'
import { effectiveManifest } from './effective-manifest.ts'
import { expect, test } from './fixtures.ts'

/**
 * The full WCAG 2.1 A/AA audit of learniq's own screens (axe-core).
 *
 * accessibility-axe-scan.spec.ts is the per-PR SAMPLE; this file is the
 * exhaustive sweep the conformance record is drawn from: every page in the
 * effective manifest, signed in as one audience per run. Pages with a route
 * parameter are opened on the first object of their schema the audience can
 * read; a page whose parameter cannot be filled (no readable object) is
 * recorded as `unreachable`, not skipped silently.
 *
 * Opt-in, because it visits every page (~360) and takes a long time:
 *
 *   WCAG_AUDIT=1 WCAG_AUDIENCE=admin PLAYWRIGHT_BASE_URL=... \
 *     npx playwright test tests/e2e/wcag-audit.spec.ts
 *   WCAG_AUDIT=1 WCAG_AUDIENCE=teacher WCAG_USER=... WCAG_PASSWORD=... \
 *     npx playwright test tests/e2e/wcag-audit.spec.ts
 *
 * Every page writes one JSON record (page, route, url, audience, every
 * violation with its impact, rule, WCAG tags and node count) into
 * `WCAG_AUDIT_DIR` (default test-results/wcag-audit/<audience>). A serious or
 * critical violation fails that page's test, as in the sampled scan.
 *
 * @e2e openspec/changes/own-conformance-record-passes-wcag-aa/tasks.md#1-audit
 */

const APP_BASE = '/index.php/apps/learniq'
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']
const BLOCKING_IMPACTS = new Set(['serious', 'critical'])

const AUDIENCE = process.env.WCAG_AUDIENCE ?? 'admin'
const OUT_DIR = process.env.WCAG_AUDIT_DIR
	?? path.resolve(__dirname, '..', '..', 'test-results', 'wcag-audit', AUDIENCE)

type ManifestPage = { id: string, route: string, type?: string, config?: Record<string, any> }

const pages: ManifestPage[] = (effectiveManifest as any).pages
	.filter((p: any) => typeof p.route === 'string')

/**
 * The schema whose first object fills a page's route parameter.
 *
 * @param p The manifest page.
 * @return The schema slug, or null when the page names none.
 */
function schemaOf(p: ManifestPage): string | null {
	const c = p.config ?? {}
	return c.schema ?? c.objectType ?? c.detail?.schema ?? null
}

/**
 * Sign in as the audience under audit. Admin uses the suite's stored session;
 * any other audience signs in with WCAG_USER / WCAG_PASSWORD.
 *
 * @param browser The browser.
 * @param page The default (admin) page.
 * @return The page to audit with.
 */
async function audiencePage(browser: Browser, page: Page): Promise<Page> {
	if (AUDIENCE === 'admin') {
		return page
	}
	const context = await browser.newContext({ storageState: { cookies: [], origins: [] } })
	const p = await context.newPage()
	await p.goto('/index.php/login', { waitUntil: 'domcontentloaded' })
	await p.locator('input[name="user"]').fill(process.env.WCAG_USER ?? '')
	await p.locator('input[name="password"]').fill(process.env.WCAG_PASSWORD ?? '')
	await p.locator('#submit, button[type="submit"], input[type="submit"]').first().click()
	await p.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 120_000, waitUntil: 'commit' })
	await p.evaluate(() => {
		window.localStorage.setItem('cn-walkthrough-seen:learniq', '999.0.0')
		window.localStorage.setItem('cn-support-dialog-shown:learniq', '1')
		for (let v = 0; v <= 20; v++) {
			window.localStorage.setItem(`cn-setup-wizard-dismissed:learniq:${v}`, '1')
		}
	})
	return p
}

/**
 * The schema behind a route parameter of a custom page, whose config names
 * no schema: the parameter name says which object it is.
 */
const PARAM_SCHEMAS: Record<string, string> = {
	courseId: 'course',
	lessonId: 'lesson',
	assignmentId: 'assignment',
	assessmentId: 'exam',
	itemId: 'item',
	itemBankId: 'item-bank',
	cohortId: 'cohort',
	planId: 'learning-plan',
	applicationId: 'admission',
	pokId: 'praktijkovereenkomst',
	campaignId: 'evaluation-campaign',
}

/**
 * Per-page overrides, for a parameter the name alone does not settle (`:id`,
 * and the gradebook's `:planId`, which is a curriculum plan). The register
 * defaults to learniq.
 */
const PAGE_PARAM_SCHEMAS: Record<string, Record<string, { register?: string, schema: string }>> = {
	FlowDetail: { id: { register: 'flows', schema: 'flow' } },
	ElectiveRoster: { id: { schema: 'elective-offer' } },
	MarkSubmissionView: { id: { schema: 'submission' } },
	PeerReviewMarkingView: { id: { schema: 'peer-review' } },
	SelfAssessmentView: { id: { schema: 'submission' } },
	ItemAuthorView: { id: { schema: 'item' } },
	GradeImpactDetail: { id: { schema: 'grade-entry' } },
	RapportvergaderingReviewView: { id: { schema: 'report-period' } },
	HourPlanEditor: { id: { schema: 'hour-plan' } },
	LearningRecordShareVerifyView: { id: { schema: 'learning-record-share' } },
	PortfolioBuilder: { id: { schema: 'portfolio' } },
	PortfolioReviewView: { id: { schema: 'portfolio' } },
	GradebookView: { planId: { schema: 'curriculum-plan' } },
}

/**
 * The id of an object, whatever envelope OpenRegister returned it in.
 *
 * @param o The object.
 * @return The id, or null.
 */
function idOf(o: any): string | null {
	const id = o?.id ?? o?.['@self']?.id ?? o?.uuid
	return id ? String(id) : null
}

/**
 * The first object of a schema the signed-in audience can read.
 *
 * @param page The signed-in page.
 * @param register The register slug.
 * @param schema The schema slug.
 * @return The object, or null when none is readable.
 */
async function firstObject(page: Page, register: string, schema: string): Promise<any | null> {
	// Flows live in OpenRegister's native flow store (ADR-065), not in an
	// object register: read learniq's own flows there.
	const url = register === 'flows' && schema === 'flow'
		? '/index.php/apps/openregister/api/flows?app=learniq&_limit=1'
		: `/index.php/apps/openregister/api/objects/${register}/${schema}?_limit=1`
	const res = await page.request.get(url, { failOnStatusCode: false })
	if (!res.ok()) {
		return null
	}
	const body = await res.json().catch(() => ({}))
	return (body.results ?? body.objects ?? [])[0] ?? null
}

/**
 * Fill a parameterised route with the first object of its schema the
 * signed-in audience can read.
 *
 * A page whose config names a schema fills every parameter with that
 * object's id. A custom page names none: each parameter is read from
 * PAGE_PARAM_SCHEMAS or PARAM_SCHEMAS, the last parameter's object is read
 * first and the parameters before it come from that object's own foreign
 * keys (a lesson's courseId), so a nested route opens on objects that belong
 * together. A parent the child does not name is the first object of its own
 * schema.
 *
 * @param page The signed-in page.
 * @param p The manifest page.
 * @return The concrete route, or null when no readable object exists.
 *
 * @spec openspec/changes/own-conformance-record-passes-wcag-aa/tasks.md#1-audit
 */
async function concreteRoute(page: Page, p: ManifestPage): Promise<string | null> {
	if (!p.route.includes(':')) {
		return p.route
	}
	const register = p.config?.register ?? 'learniq'
	const schema = schemaOf(p)
	if (schema) {
		const id = idOf(await firstObject(page, register, schema))
		return id === null ? null : p.route.replace(/:[A-Za-z]+/g, id)
	}
	const params = [...p.route.matchAll(/:([A-Za-z]+)/g)].map((m) => m[1])
	const values: Record<string, string> = {}
	let child: any = null
	for (const param of [...params].reverse()) {
		const target = PAGE_PARAM_SCHEMAS[p.id]?.[param]
			?? (PARAM_SCHEMAS[param] ? { schema: PARAM_SCHEMAS[param] } : null)
		const fromChild = child?.[param]
		if (typeof fromChild === 'string' && fromChild !== '') {
			values[param] = fromChild
			continue
		}
		if (!target) {
			return null
		}
		const object = await firstObject(page, target.register ?? 'learniq', target.schema)
		const id = idOf(object)
		if (id === null) {
			return null
		}
		values[param] = id
		child = child ?? object
	}
	return p.route.replace(/:([A-Za-z]+)/g, (_m, name: string) => values[name])
}

test.describe(`learniq WCAG 2.1 A/AA audit as ${AUDIENCE} (${pages.length} pages)`, () => {
	// Pages are independent: let --workers spread them.
	test.describe.configure({ mode: 'parallel' })
	test.skip(process.env.WCAG_AUDIT !== '1', 'opt-in: set WCAG_AUDIT=1')
	test.beforeAll(() => fs.mkdirSync(OUT_DIR, { recursive: true }))

	for (const p of pages) {
		test(`${p.id} (${p.route})`, async ({ browser, loggedInPage }) => {
			test.setTimeout(90_000)
			const page = await audiencePage(browser, loggedInPage)
			const record: Record<string, unknown> = {
				page: p.id,
				type: p.type,
				route: p.route,
				audience: AUDIENCE,
				date: new Date().toISOString(),
				tags: TAGS,
			}
			try {
				const route = await concreteRoute(page, p)
				if (route === null) {
					record.status = 'unreachable'
					return
				}
				await page.goto(`${APP_BASE}${route}`, { waitUntil: 'domcontentloaded', timeout: 30_000 })
				// Let the SPA render its page before scanning: wait until the app
				// content has children and no loading spinner remains (networkidle
				// never settles on Nextcloud, ADR-074 rule 4).
				await page.waitForFunction(
					() => {
						// learniq's own content, not Nextcloud's #content wrapper, which
						// has children before the page has rendered anything.
						const content = document.querySelector('#app-content-vue, main.app-content')
						return !!content && content.children.length > 0
							&& (content as HTMLElement).innerText.trim() !== ''
							&& !content.querySelector('.loading-icon, .icon-loading')
					},
					undefined,
					{ timeout: 20_000 },
				).catch(() => undefined)
				record.url = new URL(page.url()).pathname
				const results = await new AxeBuilder({ page }).withTags(TAGS).analyze()
				record.status = 'scanned'
				record.passes = results.passes.length
				record.incomplete = results.incomplete.map((v) => ({ id: v.id, impact: v.impact, tags: v.tags, nodes: v.nodes.length }))
				record.violations = results.violations.map((v) => ({
					id: v.id,
					impact: v.impact,
					help: v.help,
					tags: v.tags,
					nodes: v.nodes.length,
					targets: v.nodes.slice(0, 5).map((n) => n.target.join(' ')),
				}))
				const blocking = results.violations.filter((v) => BLOCKING_IMPACTS.has(v.impact ?? ''))
				expect(
					blocking.map((v) => `${v.id} (${v.impact}): ${v.nodes.length} node(s)`),
					`${p.id}: serious/critical WCAG 2.1 A/AA violations`,
				).toEqual([])
			} finally {
				fs.writeFileSync(path.join(OUT_DIR, `${p.id}.json`), JSON.stringify(record, null, '\t'))
				if (page !== loggedInPage) {
					await page.context().close()
				}
			}
		})
	}
})
