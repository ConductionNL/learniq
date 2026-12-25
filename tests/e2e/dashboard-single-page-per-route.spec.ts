/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every dashboard route renders exactly one dashboard page, and its page
 * heading appears once. The Learning and People dashboards are covered in
 * domain-dashboards.spec.ts; this walks the other manifest dashboards an
 * admin can open.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

const ROUTES: Array<{ path: string; heading: string }> = [
	{ path: '/progress-overview', heading: 'Progress' },
	{ path: '/compliance-overview', heading: 'Compliance' },
	{ path: '/privacy-governance', heading: 'Privacy governance' },
]

test.describe('dashboard: one dashboard page per route', () => {
	test.describe.configure({ timeout: 180_000 })

	// @e2e dashboard::single-cndashboardpage-per-route
	for (const { path, heading } of ROUTES) {
		test(`${path} renders one dashboard page and its heading once`, async ({
			page,
		}) => {
			await page.goto(`${APP}${path}`, { waitUntil: 'domcontentloaded' })
			const dashboard = page.getByTestId('cn-dashboard-page')
			await expect(dashboard.first()).toBeVisible({ timeout: 60_000 })
			await expect(dashboard).toHaveCount(1)
			await expect(
				page.getByRole('heading', { level: 1, name: heading, exact: true }),
			).toHaveCount(1)
		})
	}
})
