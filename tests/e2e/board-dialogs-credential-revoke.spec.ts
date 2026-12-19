/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A transition stores the reason its board dialog sends (board-dialogs spec):
 * revoking an issued certificate asks for a reason and the credential keeps it.
 *
 * Covers:
 *   @e2e openspec/specs/board-dialogs/spec.md#scenario-a-certificate-is-revoked-with-a-reason
 */
import { randomUUID } from 'node:crypto'
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const REASON = 'Fraude vastgesteld: examen ongeldig'

test.describe('revoking a certificate', () => {
	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/board-dialogs/spec.md#scenario-a-certificate-is-revoked-with-a-reason
	test('the credential is revoked and stores the reason from the dialog', async ({
		page,
	}) => {
		test.setTimeout(300_000)
		await fx.ensureSigningKey()
		const courseId = await fx.object('course', {
			code: `BDREV${fx.run}`.toUpperCase().slice(0, 20),
			name: `board dialogs revoke ${fx.run}`,
			level: 'corporate',
			language: 'nl',
			lifecycle: 'published',
		})
		const id = await fx.object('credential', {
			courseId,
			learnerId: randomUUID(),
			kind: 'certificate',
			issuedAt: '2026-03-03T09:00:00+00:00',
			issuerDid: 'did:web:board-dialogs.invalid',
			signature: `board-dialogs-${fx.run}`,
			openbadges3Payload: { name: `board dialogs ${fx.run}` },
			lifecycle: 'issued',
		})

		let opened = false
		for (let attempt = 0; attempt < 4 && !opened; attempt++) {
			await page.goto(`/index.php/apps/learniq/credentials/${id}`)
			for (const name of ['Actions', 'More']) {
				const menu = page
					.getByRole('main')
					.getByRole('button', { name, exact: true })
				if ((await menu.count()) === 0) {
					continue
				}
				await menu.first().click()
				const item = page.getByRole('menuitem', { name: 'Revoke' })
				opened = await item
					.first()
					.waitFor({ state: 'visible', timeout: 10_000 })
					.then(() => true)
					.catch(() => false)
				if (opened) {
					await item.first().click()
					break
				}
				await page.keyboard.press('Escape')
			}
		}
		expect(opened, 'the Revoke action is offered').toBe(true)

		const dialog = page.locator(
			'[data-testid-modal="cn-transition-input-dialog"]',
		)
		await expect(dialog).toBeVisible()
		await dialog.getByRole('textbox').first().fill(REASON)
		await page.getByTestId('cn-transition-input-confirm').click()

		await expect
			.poll(async () => (await fx.read('credential', id)).lifecycle, {
				timeout: 60_000,
			})
			.toBe('revoked')
		expect((await fx.read('credential', id)).revocationReason).toBe(REASON)
	})
})
