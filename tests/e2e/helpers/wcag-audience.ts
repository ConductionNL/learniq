/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import type { Browser, Page } from '@playwright/test'

/**
 * The audience a WCAG pass runs as (wcag-audit, wcag-keyboard, wcag-states):
 * `admin` (the suite's stored session) or any other name, signed in with
 * WCAG_USER / WCAG_PASSWORD.
 */
export const AUDIENCE = process.env.WCAG_AUDIENCE ?? 'admin'

/**
 * The signed-in page of this worker, reused by every test it runs. A new
 * context per test was never closed and ran the sandbox out of memory after
 * about 70 pages (6 Dec 2026); one sign-in per worker is also faster.
 */
let signedIn: Page | null = null

/**
 * Sign in as the audience under audit. Admin uses the suite's stored session;
 * any other audience signs in with WCAG_USER / WCAG_PASSWORD, once per worker.
 *
 * @param browser The browser.
 * @param page The default (admin) page.
 * @return The page to audit with.
 */
export async function audiencePage(browser: Browser, page: Page): Promise<Page> {
	if (AUDIENCE === 'admin') {
		return page
	}
	if (
		signedIn !== null
		&& !signedIn.isClosed()
		&& signedIn.context().browser() === browser
	) {
		return signedIn
	}
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const p = await context.newPage()
	await p.goto('/index.php/login', { waitUntil: 'domcontentloaded' })
	await p.locator('input[name="user"]').fill(process.env.WCAG_USER ?? '')
	await p.locator('input[name="password"]').fill(process.env.WCAG_PASSWORD ?? '')
	await p
		.locator('#submit, button[type="submit"], input[type="submit"]')
		.first()
		.click()
	await p.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 120_000,
		waitUntil: 'commit',
	})
	await p.evaluate(() => {
		window.localStorage.setItem('cn-walkthrough-seen:learniq', '999.0.0')
		window.localStorage.setItem('cn-support-dialog-shown:learniq', '1')
		for (let v = 0; v <= 20; v++) {
			window.localStorage.setItem(
				`cn-setup-wizard-dismissed:learniq:${v}`,
				'1',
			)
		}
	})
	signedIn = p
	return p
}
