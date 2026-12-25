/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * school-structure: the Staff form's roles picker reads labels, translated,
 * never the stored codes.
 *
 * Covers:
 *   @e2e openspec/specs/school-structure/spec.md#scenario-the-roles-picker-shows-labels-not-codes
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'

const OCS_USER = '/ocs/v2.php/cloud/users/admin?format=json'

/** Set the signed-in admin's language; the page reads it on the next load. */
async function setLanguage(page: Page, lang: string): Promise<void> {
	const res = await page.request.put(OCS_USER, {
		headers: { 'OCS-APIRequest': 'true' },
		form: { key: 'language', value: lang },
	})
	expect(res.ok()).toBeTruthy()
}

test.describe('school-structure staff roles', () => {
	test('a Dutch user sees Examensecretaris and Vertrouwenspersoon in the roles picker', async ({
		loggedInPage: page,
	}) => {
		await setLanguage(page, 'nl')
		try {
			await page.goto('/index.php/apps/learniq/staff')
			await page
				.getByRole('button', { name: 'Personeel toevoegen' })
				.click({ timeout: 30_000 })
			const dialog = page.getByRole('dialog')
			await expect(dialog).toContainText('Rollen', { timeout: 30_000 })
			// The second picker of the form is Rollen (after Nextcloud-account).
			await dialog.getByRole('combobox').nth(1).click()
			const options = page.getByRole('option')
			await expect(
				options.filter({ hasText: /^Examensecretaris$/ }),
			).toHaveCount(1, {
				timeout: 30_000,
			})
			await expect(
				options.filter({ hasText: /^Vertrouwenspersoon$/ }),
			).toHaveCount(1)
			await expect(
				options.filter({ hasText: /^exam-secretary$/ }),
			).toHaveCount(0)
			await expect(
				options.filter({ hasText: /^confidential-counsellor$/ }),
			).toHaveCount(0)
		} finally {
			await setLanguage(page, 'en')
		}
	})
})
