/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Staff revoke an issued certificate from the certificates list: the dialog
 * asks a reason (the button stays off until one is chosen) and an optional
 * explanation, then the certificate is revoked and stores that reason.
 *
 * Credentials are append-only: teardown cannot delete the certificate and says so.
 *
 * Covers:
 *   @e2e board-dialogs::a-certificate-is-revoked-with-a-reason
 *
 * @spec openspec/specs/board-dialogs/spec.md
 */

import { randomUUID } from 'crypto'
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('board dialogs: a certificate is revoked with a reason', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('staff revoke an issued certificate with a reason and an explanation', async ({
		loggedInPage: page,
	}) => {
		const courseName = `Examen ${fx.run}`
		const courseId = await fx.object('course', {
			code: `REV${fx.run}`.toUpperCase().slice(0, 20),
			name: courseName,
			level: 'corporate',
			language: 'nl',
			lifecycle: 'published',
		})
		const credentialId = await fx.object('credential', {
			courseId,
			learnerId: randomUUID(),
			kind: 'certificate',
			issuedAt: '2026-12-01T10:00:00+00:00',
			issuerDid: 'did:web:revoke-reason.invalid',
			signature: `revoke-${fx.run}`,
			openbadges3Payload: { name: `Revoke ${fx.run}` },
			lifecycle: 'issued',
		})

		await page.goto(`${APP}/credentials`)
		const row = page.getByRole('row').filter({ hasText: courseName })
		await expect(row).toBeVisible({ timeout: 60_000 })
		await row.getByRole('button', { name: /^Actions/ }).click()
		await page.getByRole('menuitem', { name: 'Revoke certificate' }).click()

		const dialog = page.getByTestId('credential-revoke-dialog')
		await expect(dialog).toBeVisible()
		const confirm = dialog.getByRole('button', {
			name: 'Revoke certificate',
			exact: true,
		})
		// No reason yet: the dialog will not revoke.
		await expect(confirm).toBeDisabled()

		await page.getByTestId('credential-revoke-reason').click()
		await page.getByRole('option', { name: 'Fraud', exact: true }).click()
		await dialog.getByLabel('Explanation (optional)').fill('exam is invalid')
		await expect(confirm).toBeEnabled()
		await confirm.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		// The register holds the certificate as revoked, with the reason it was given.
		await expect
			.poll(
				async () => (await fx.read('credential', credentialId)).lifecycle,
				{
					timeout: 30_000,
				},
			)
			.toBe('revoked')
		const stored = await fx.read('credential', credentialId)
		expect(stored.revocationReason).toBe('Fraud: exam is invalid')
	})
})
