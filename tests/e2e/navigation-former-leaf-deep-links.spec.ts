/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * navigation: the pages that left the menu when the Learning and People groups
 * collapsed (and the engagement pages that left the sidebar) still open by
 * their own address. Each route is opened directly and must stay on that
 * address and mount THAT page, named by its own h1, so a redirect to the dashboard or a
 * landing page, a blank shell or the wrong component all fail. A page-loaded
 * check is not enough: pages.spec.ts already does that for a smaller table.
 *
 * Covers:
 *   @e2e openspec/specs/navigation/spec.md#scenario-a-former-learning-leaf-still-opens
 *   @e2e openspec/specs/navigation/spec.md#scenario-former-leaf-routes-remain-directly-deep-linkable
 *   @e2e openspec/specs/navigation/spec.md#scenario-all-former-learning-leaf-routes-remain-routable-after-collapse
 *   @e2e openspec/specs/navigation/spec.md#scenario-all-former-people-leaf-routes-remain-routable-after-collapse
 *   @e2e openspec/specs/navigation/spec.md#scenario-a-former-engagement-page-still-opens
 *
 * @spec openspec/specs/navigation/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'

/** A route and the title its own page draws (src/manifest.json, manifest.d). */
interface Leaf {
	path: string
	title: string
}

/** REQ-LPC-003: the former Learning leaves. */
const LEARNING: Leaf[] = [
	{ path: '/courses', title: 'Courses' },
	{ path: '/curriculum/programmes', title: 'Programmes' },
	{ path: '/learning-plans', title: 'Learning plans' },
	{ path: '/assignments', title: 'Assignments' },
	{ path: '/assessments', title: 'Assessments' },
	{ path: '/grades/entries', title: 'Grade entries' },
]

/** REQ-LPC-003: the former People leaves. */
const PEOPLE: Leaf[] = [
	{ path: '/learner-profiles', title: 'Learners' },
	{ path: '/enrolments', title: 'Enrolments' },
	{ path: '/attendance/records', title: 'Attendance records' },
	{ path: '/credentials', title: 'Credentials' },
]

/**
 * Open a route by its own address and assert it stayed there and mounted its own page.
 *
 * @param page A signed-in page.
 * @param leaf The route and the title of its page.
 */
async function opensDirectly(page: Page, leaf: Leaf): Promise<void> {
	const response = await page.goto(APP + leaf.path)
	expect(response?.status(), `${leaf.path} answers`).toBeLessThan(400)
	await expect(
		page.getByRole('heading', { name: leaf.title, exact: true, level: 1 }),
		`${leaf.path} mounts its own page`,
		// Attached, not visible: a list page with a toolbar (Credentials) keeps its h1 for screen readers only.
	).toBeAttached({ timeout: 30_000 })
	// No redirect to the dashboard or a landing page.
	expect(new URL(page.url()).pathname, `${leaf.path} keeps its address`).toBe(
		APP + leaf.path,
	)
}

test.describe('navigation: former leaves open by their own address', () => {
	test('every former Learning leaf opens its own page, starting with Courses', async ({
		loggedInPage: page,
	}) => {
		for (const leaf of LEARNING) {
			await opensDirectly(page, leaf)
		}
	})

	test('every former People leaf opens its own page', async ({
		loggedInPage: page,
	}) => {
		for (const leaf of PEOPLE) {
			await opensDirectly(page, leaf)
		}
	})

	test('the leaderboard, which left the sidebar, still opens by its address', async ({
		loggedInPage: page,
	}) => {
		await page.goto(APP + '/engagement/leaderboard')
		await expect(
			page.getByRole('heading', {
				name: 'Leaderboard',
				exact: true,
				level: 1,
			}),
		).toBeVisible({ timeout: 30_000 })
		expect(new URL(page.url()).pathname).toBe(APP + '/engagement/leaderboard')
	})
})
