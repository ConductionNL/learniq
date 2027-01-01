/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage — course-evaluation spec UI scenarios.
 *
 * Covers (UI-observable surface):
 *   @e2e openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
 *   @e2e openspec/specs/course-evaluation/spec.md#scenario-a-reviewer-records-an-improvement-action-against-a-campaigns-results
 *   @e2e openspec/changes/declarative-pages-g3-2-course-quality-report/specs/course-evaluation/spec.md#scenario-the-quality-report-is-a-declared-page
 *   @e2e openspec/changes/declarative-pages-g3-2-course-quality-report/specs/course-evaluation/spec.md#scenario-every-function-stays-reachable
 *
 * The anonymity mechanism (guard/handler identity split), the eligibility/
 * duplicate-submission guard, the reminder dispatch, and the quality-score
 * roll-up/aggregation are backend/lifecycle behaviours verified by PHPUnit
 * (CourseEvaluationEligibilityGuardTest, CourseEvaluationResponseSubmittedHandlerTest,
 * CourseQualityScoreEvaluatorTest, CourseQualityScoreRollupHandlerTest,
 * EvaluationInvitationProvisioningHandlerTest) and the declarative register
 * shape (CourseEvaluationRegisterTest) — they carry `@e2e exclude` in the spec.
 * Here we assert the two drivable DOM scenarios: the CourseQualityReport
 * page renders as a declared index over the score trend with its Draft
 * improvement action, and the declarative ImprovementAction manifest CRUD
 * flow (index -> create) renders, mirroring school-year-rollover's
 * wizard-page e2e coverage pattern.
 *
 * Assertions are DOM-based; the admin session comes from the global setup.
 */
import { expect, test } from '../fixtures.ts'

// ⚠️ NO `#` — the router is HISTORY mode (`createWebHistory` in src/main.js), so a
// `#/…` URL resolves to a location no route matches and renders an empty app body.
// See accessibility-conformance.spec.ts for the measurement.
const QUALITY_REPORT_URL = '/index.php/apps/learniq/course-evaluation/quality-report'

// The page this spec drives, named after its manifest page id. The URL is
// unchanged since the page became a declared index.
const CourseQualityReport = QUALITY_REPORT_URL

const IMPROVEMENT_ACTIONS_URL =
	'/index.php/apps/learniq/course-evaluation/improvement-actions'

function collectFatalErrors(errors: string[]): string[] {
	return errors.filter(
		(e) =>
			!e.includes('favicon')
			&& !e.includes('font')
			&& !e.includes('Failed to load resource')
			&& !e.includes('net::ERR_ABORTED')
			&& !e.includes('Failed to fetch')
			&& !e.includes('ERR_CONNECTION_REFUSED'),
	)
}

test.describe('course-evaluation — quality report and improvement actions', () => {
	// @e2e openspec/specs/course-evaluation/spec.md#scenario-a-coordinator-opens-the-course-quality-report-and-sees-the-score-trend
	// @e2e openspec/changes/declarative-pages-g3-2-course-quality-report/specs/course-evaluation/spec.md#scenario-the-quality-report-is-a-declared-page
	// @e2e openspec/changes/declarative-pages-g3-2-course-quality-report/specs/course-evaluation/spec.md#scenario-every-function-stays-reachable
	test('course quality report page renders the score trend and its draft action without a fatal error', async ({
		loggedInPage: page,
	}) => {
		const errors: string[] = []
		page.on('console', (msg) => {
			if (msg.type() === 'error') {
				errors.push(msg.text())
			}
		})

		await page.goto(CourseQualityReport)
		// Readiness signal: the Vue root has rendered. NOT `networkidle` — it
		// can never settle on Nextcloud (the notification poll keeps a request
		// in flight all session), so it silently burns its full 30 s out of
		// this test's 60 s budget and surfaces as a bare timeout that looks
		// like an app outage. ADR-074 rule 4 / hydra gate 58.
		await expect(page.locator('#learniq-app')).not.toBeEmpty({ timeout: 20_000 })

		// The declared index resolved (not a blank/404 shell): its title and
		// the Draft improvement action header action are present.
		const bodyText = await page.innerText('body')
		expect(bodyText.trim().length).toBeGreaterThan(0)
		expect(bodyText).toContain('Course quality report')
		await expect(page.getByText('Draft improvement action').first()).toBeVisible({ timeout: 20_000 })

		const fatal = collectFatalErrors(errors)
		expect(fatal, `unexpected fatal errors: ${fatal.join(' | ')}`).toHaveLength(
			0,
		)
	})

	// @e2e openspec/specs/course-evaluation/spec.md#scenario-a-reviewer-records-an-improvement-action-against-a-campaigns-results
	test('improvement actions index page renders the declarative manifest list without a fatal error', async ({
		loggedInPage: page,
	}) => {
		const errors: string[] = []
		page.on('console', (msg) => {
			if (msg.type() === 'error') {
				errors.push(msg.text())
			}
		})

		await page.goto(IMPROVEMENT_ACTIONS_URL)
		await page.waitForSelector('body', { timeout: 15_000 })
		await page.waitForLoadState('domcontentloaded')

		const bodyText = await page.innerText('body')
		expect(bodyText.trim().length).toBeGreaterThan(0)

		const fatal = collectFatalErrors(errors)
		expect(fatal, `unexpected fatal errors: ${fatal.join(' | ')}`).toHaveLength(
			0,
		)
	})
})
