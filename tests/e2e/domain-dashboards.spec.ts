/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Learning and People domain dashboards of the dashboard spec: each is
 * one CnDashboardPage with its heading once, its KPI tiles as widgets of
 * their own whose numbers agree with the lists under them, and a manage list
 * per area whose entry point opens that area's leaf page.
 *
 * Reads the example data ci-seed.sh installs; writes nothing.
 *
 * @spec openspec/specs/dashboard/spec.md
 *
 * Covers:
 *   @e2e openspec/specs/dashboard/spec.md#scenario-learning-dashboard-renders-one-cndashboardpage-with-learning-kpis
 *   @e2e openspec/specs/dashboard/spec.md#scenario-learning-dashboard-manage-lists-link-into-the-learning-leaves
 *   @e2e openspec/specs/dashboard/spec.md#scenario-people-dashboard-renders-one-cndashboardpage-with-people-kpis
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

/**
 * Open a domain dashboard and wait until its first tile holds a number.
 *
 * @param page The signed-in page.
 * @param path The dashboard route, `/learning` or `/people`.
 * @param tile The aria-label of a KPI tile on it.
 * @return The dashboard page element.
 */
async function openDashboard(
	page: Page,
	path: string,
	tile: string,
): Promise<Locator> {
	await page.goto(`${APP}${path}`, { waitUntil: 'domcontentloaded' })
	const dashboard = page.getByTestId('cn-dashboard-page')
	await expect(dashboard).toBeVisible({ timeout: 60_000 })
	await expect(kpi(page, tile)).toHaveText(/\d/, { timeout: 60_000 })
	return dashboard
}

/**
 * One KPI tile, by the label its widget carries.
 *
 * @param page The page.
 * @param label The tile's label.
 */
function kpi(page: Page, label: string): Locator {
	return page
		.getByRole('region', { name: label, exact: true })
		.locator('.cn-kpi-card')
}

/**
 * The number a KPI tile shows.
 *
 * @param page The page.
 * @param label The tile's label.
 */
async function kpiValue(page: Page, label: string): Promise<number> {
	const text = (await kpi(page, label).innerText()).replace(label, '')
	const match = text.match(/\d+/)
	expect(match, `the ${label} tile shows a number`).not.toBeNull()
	return Number(match![0])
}

/**
 * The manage-list widget titled `title` (not the KPI tile of the same name).
 *
 * @param page The page.
 * @param title The widget title.
 */
function manageList(page: Page, title: string): Locator {
	return page.locator('.cn-widget-wrapper').filter({
		has: page.locator('.cn-widget-wrapper__title', {
			hasText: new RegExp(`^${title}$`),
		}),
	})
}

test.describe('dashboard: domain dashboards', () => {
	test.describe.configure({ timeout: 180_000 })

	// @e2e dashboard::learning-dashboard-renders-one-cndashboardpage-with-learning-kpis
	test('Learning is one dashboard page with its course count and a widget per area', async ({
		page,
	}) => {
		await openDashboard(page, '/learning', 'Courses')
		await expect(page.getByTestId('cn-dashboard-page')).toHaveCount(1)
		await expect(
			page.getByRole('heading', { level: 1, name: 'Learning', exact: true }),
		).toHaveCount(1)

		// Each learning area is its own widget, one each.
		for (const area of [
			'Courses',
			'Curriculum',
			'Assignments',
			'Assessments',
			'Learning plans',
			'Grades',
		]) {
			await expect(manageList(page, area), `${area} widget`).toHaveCount(1)
		}

		// The course count tile counts what the Courses list holds.
		const courses = await kpiValue(page, 'Courses')
		const rows = manageList(page, 'Courses').getByTestId('cn-object-row')
		await expect(rows).toHaveCount(Math.min(courses, 6), { timeout: 30_000 })
	})

	// @e2e dashboard::learning-dashboard-manage-lists-link-into-the-learning-leaves
	test('the Courses list on Learning opens the courses page', async ({ page }) => {
		await openDashboard(page, '/learning', 'Courses')
		await manageList(page, 'Courses')
			.getByRole('button', { name: /New course/ })
			.click()
		await expect(page).toHaveURL(/\/apps\/learniq\/courses$/)
		await expect(
			page.getByRole('heading', { level: 1, name: 'Courses' }),
		).toBeVisible({
			timeout: 60_000,
		})
	})

	// @e2e dashboard::people-dashboard-renders-one-cndashboardpage-with-people-kpis
	test('People is one dashboard page with a tile per people figure', async ({
		page,
	}) => {
		await openDashboard(page, '/people', 'Learners')
		await expect(page.getByTestId('cn-dashboard-page')).toHaveCount(1)
		await expect(
			page.getByRole('heading', { level: 1, name: 'People', exact: true }),
		).toHaveCount(1)

		// Four distinct KPI tiles, each a widget with a number.
		for (const label of [
			'Learners',
			'Active enrolments',
			'Cohorts',
			'Open attendance flags',
		]) {
			await expect(kpi(page, label), `${label} tile`).toHaveCount(1)
			await expect(kpi(page, label)).toHaveText(/\d/)
		}

		// The learner tile counts what the Learners list holds, and the other
		// people areas have their list beside it.
		const learners = await kpiValue(page, 'Learners')
		await expect(
			manageList(page, 'Learners').getByTestId('cn-object-row'),
		).toHaveCount(Math.min(learners, 6), { timeout: 30_000 })
		for (const area of ['Enrolments', 'Attendance', 'Credentials']) {
			await expect(manageList(page, area), `${area} widget`).toHaveCount(1)
		}
	})

	// @e2e dashboard::people-dashboard-manage-lists-link-into-the-people-leaves
	test('the Learners list on People opens the learners page', async ({ page }) => {
		await openDashboard(page, '/people', 'Learners')
		await manageList(page, 'Learners')
			.getByRole('button', { name: /New learner/ })
			.click()
		await expect(page).toHaveURL(/\/apps\/learniq\/learner-profiles$/)
		await expect(
			page.getByTestId('cn-object-list').or(page.getByRole('table')).first(),
		).toBeVisible({
			timeout: 60_000,
		})
	})
})
