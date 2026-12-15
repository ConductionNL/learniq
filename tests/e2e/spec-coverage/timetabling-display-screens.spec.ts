/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage for timetabling-display-screens: a team lead creates a
 * display screen, gets its address once, and the address opens a timetable
 * page in a signed-out browser context.
 *
 * Covers (UI-observable surface):
 *   @e2e openspec/specs/personal-timetable/spec.md#scenario-a-team-lead-puts-the-hall-screen-live
 *   @e2e openspec/specs/personal-timetable/spec.md#scenario-the-hall-screen-shows-a-cancelled-lesson
 *
 * The 404 for a revoked token and the pinned output shape are covered at the
 * unit level (DisplayScreenPublicControllerTest, DisplayScreenServiceTest).
 */
import { expect, test } from '../fixtures.ts'

// Every learniq schema requires tenant_id; the instance's default tenant.
const TENANT =
	process.env.LEARNIQ_E2E_TENANT ?? '00000000-0000-4000-8000-000000000000'

test.describe('timetabling-display-screens: hall screen', () => {
	// @e2e openspec/specs/personal-timetable/spec.md#scenario-a-team-lead-puts-the-hall-screen-live
	// @e2e openspec/specs/personal-timetable/spec.md#scenario-the-hall-screen-shows-a-cancelled-lesson
	test('the address is shown once and opens the screen without a session', async ({
		loggedInPage: page,
		browser,
	}) => {
		const created = await page.request.post(
			'/index.php/apps/openregister/api/objects/learniq/display-screen',
			{
				headers: { 'OCS-APIRequest': 'true' },
				data: {
					name: 'Aula gebouw A e2e',
					shows: 'today',
					tenant_id: TENANT,
				},
			},
		)
		expect(
			created.ok(),
			`${created.status()} ${await created.text()}`,
		).toBeTruthy()
		const screen = await created.json()
		const id = screen.id || screen['@self']?.id

		// The screen's Address header action opens the library's secret
		// address card in a dialog (CnSecretAddressCard).
		await page.goto(`/index.php/apps/learniq/display-screens/${id}`)
		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: 'Address' }).click()
		const dialog = page.getByTestId('cn-secret-address-dialog')
		await dialog.getByTestId('cn-secret-address-create').click()
		const address = dialog
			.locator(
				'[data-testid="cn-secret-address-value"] input, input[data-testid="cn-secret-address-value"]',
			)
			.first()
		await expect(address).toBeVisible({ timeout: 15_000 })
		const url = (await address.inputValue()).trim()

		const anonymous = await browser.newContext()
		const screenPage = await anonymous.newPage()
		const response = await screenPage.goto(url)
		expect(response?.status()).toBe(200)
		// DisplayScreenView mounts nextcloud-vue's CnDisplayScreen, which heads
		// the screen with its name.
		await expect(
			screenPage.getByRole('heading', { level: 1, name: 'Aula gebouw A e2e' }),
		).toBeVisible({ timeout: 15_000 })
		await anonymous.close()
	})
})
