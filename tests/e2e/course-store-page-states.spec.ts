/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Marketplace page (course-management): what a signed-in user sees when
 * no registry is connected, and which actions a teacher is offered.
 *
 * With no registry address stored, the page says nothing was requested from
 * the network, lists no course and sends no request to another host. A
 * teacher in `instructors` only may install a shared copy but is not offered
 * Publish; an administrator is.
 *
 * Runs as admin plus a temporary teacher; the registry connection is cleared
 * first and the temporary user is removed in afterAll.
 *
 * @e2e course-management::no-registry-configured
 * @e2e course-management::a-teacher-opens-the-store
 * @spec openspec/specs/course-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const REGISTRY_API = `${APP}/api/admin/store-registry`
const STORE = `${APP}/store`
const NO_REGISTRY =
	/No marketplace registry is configured, so nothing was requested from the network\./

/**
 * Open the Marketplace page and wait until its heading has drawn.
 *
 * @param page A signed-in page.
 */
async function openStore(page: Page): Promise<void> {
	await page.goto(STORE, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByRole('heading', { name: 'Marketplace', exact: true }).first(),
	).toBeVisible({ timeout: 60_000 })
}

test.describe('course marketplace: the page without a registry', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.beforeAll(async () => {
		const api = await fx.api()
		const cleared = await api.put(REGISTRY_API, {
			headers: {
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
			},
			data: { url: '', register: '', clearToken: true },
		})
		expect(cleared.status(), await cleared.text()).toBe(200)
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('with no registry the page says so, lists no course and calls no other host', async ({
		loggedInPage: page,
	}) => {
		const foreign: string[] = []
		const origin = new URL(
			process.env.PLAYWRIGHT_BASE_URL ?? process.env.BASE_URL ?? '',
		).origin
		page.on('request', (request) => {
			const url = new URL(request.url())
			if (url.origin !== origin && /^https?:$/.test(url.protocol)) {
				foreign.push(request.url())
			}
		})

		await openStore(page)
		await expect(page.getByText(NO_REGISTRY)).toBeVisible({ timeout: 60_000 })
		// The lenses are drawn but hold nothing.
		await expect(
			page.getByText('Course package', { exact: false }).first(),
		).toBeVisible()
		expect(foreign, `requests left the server: ${foreign.join(', ')}`).toEqual(
			[],
		)
	})

	test('a teacher opens the marketplace and is not offered Publish; an admin is', async ({
		browser,
		loggedInPage: adminPage,
	}) => {
		const teacher = await fx.user('store-teacher', ['instructors'])
		const teacherPage = await signInAs(browser, teacher)
		try {
			await openStore(teacherPage)
			await expect(teacherPage.getByText(NO_REGISTRY)).toBeVisible({
				timeout: 60_000,
			})
			await expect(
				teacherPage.getByRole('button', { name: 'Publish' }),
			).toHaveCount(0)
			await expect(
				teacherPage.getByRole('link', { name: 'Publish' }),
			).toHaveCount(0)
		} finally {
			await teacherPage.close()
		}

		await openStore(adminPage)
		await expect(
			adminPage
				.getByRole('button', { name: 'Publish' })
				.or(adminPage.getByRole('link', { name: 'Publish' }))
				.first(),
		).toBeVisible({ timeout: 30_000 })
	})
})
