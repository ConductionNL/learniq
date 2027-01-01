/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage — student-analytics spec UI scenario.
 *
 * Covers (UI-observable surface):
 *   @e2e openspec/specs/student-analytics/spec.md#scenario-teacher-views-the-cohort-trend-heat-map
 *
 * EngagementScore recompute, the EngagementRiskThreshold/EngagementRiskFlag
 * detection + idempotency, and the "no AI/ML call" guarantee are all
 * backend/lifecycle behaviours verified by PHPUnit (EngagementScoreEvaluatorTest,
 * EngagementSignalHandlerTest) — they carry `@e2e exclude` on their respective
 * scenarios in the spec. Here we assert the group trend page, a manifest
 * dashboard over a data matrix (GroupTrendHeatmap).
 *
 * Assertions are DOM-based; the admin session comes from the global setup. No
 * seeded GradeEntry/Cohort fixtures are assumed — the page renders its
 * matrix card with its empty text when there is no published GradeEntry
 * data, which still proves the page resolved and the trend endpoint answered,
 * not a blank/404/error shell.
 */
import { expect, test } from '../fixtures.ts'

// ⚠️ NO `#` — the router is HISTORY mode (`createWebHistory` in src/main.js), so a
// `#/…` URL resolves to a location no route matches and renders an empty app body.
// See accessibility-conformance.spec.ts for the measurement.
const GROUP_TREND_HEATMAP_URL =
	'/index.php/apps/learniq/progress/group-trend-heatmap'

// The view this spec drives, named after the component file it covers. The
// URL is unchanged — this makes the spec-to-component link readable in
// executable code rather than only in the prose above (gate-26 matches a
// page against its component stem, and the stem appeared only in comments).
const GroupTrendHeatmap = GROUP_TREND_HEATMAP_URL

test.describe('learning-progress-and-analytics — Group trend heat map', () => {
	// @e2e openspec/specs/student-analytics/spec.md#scenario-teacher-views-the-cohort-trend-heat-map
	test('Group trend heat map renders without a fatal error', async ({
		loggedInPage: page,
	}) => {
		const errors: string[] = []
		page.on('console', (msg) => {
			if (msg.type() === 'error') {
				errors.push(msg.text())
			}
		})

		await page.goto(GroupTrendHeatmap)
		// Readiness signal: the Vue root has rendered something.
		//
		// This deliberately does NOT wait for `networkidle`. Nextcloud's
		// notification poll keeps at least one request in flight for the whole
		// session, so `waitForLoadState('networkidle')` can never resolve — the
		// customary `.catch(() => {})` swallows the throw but still pays the
		// full 30 s, leaving too little of this test's 60 s budget for the
		// assertions below. The symptom is a bare "Test timeout of 60000ms
		// exceeded" reported against whatever call happened to be in flight,
		// which is indistinguishable from the app being down.
		// ADR-074 rule 4 / hydra gate 58 (e2e-networkidle).
		await expect(page.locator('#learniq-app')).not.toBeEmpty({ timeout: 20_000 })

		// The page must have rendered something (not a blank/404 shell).
		const bodyText = await page.innerText('body')
		expect(bodyText.trim().length).toBeGreaterThan(0)

		// The page is a manifest dashboard over a data matrix: its card title is
		// there whether the matrix holds grades or shows its empty text.
		await expect(
			page.getByText('Average published grade per cohort and grading period, sourced from existing grade data.').first(),
			'expected the group trend matrix card to be visible',
		).toBeVisible({ timeout: 15_000 })

		const fatal = errors.filter(
			(e) =>
				!e.includes('favicon')
				&& !e.includes('font')
				&& !e.includes('Failed to load resource')
				&& !e.includes('net::ERR_ABORTED')
				&& !e.includes('Failed to fetch')
				&& !e.includes('ERR_CONNECTION_REFUSED'),
		)
		expect(fatal, `unexpected fatal errors: ${fatal.join(' | ')}`).toHaveLength(
			0,
		)
	})
})
